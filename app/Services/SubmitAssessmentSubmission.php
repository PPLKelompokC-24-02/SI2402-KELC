<?php

namespace App\Services;

use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\SubmissionAcademicSnapshot;
use App\Models\SubmissionAnswerSnapshot;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitAssessmentSubmission
{
    public function __construct(
        private readonly AssessmentSubmissionValidator $validator,
    ) {}

    public function submit(User $user): AssessmentDraft
    {
        return DB::transaction(function () use ($user) {
            $drafts = AssessmentDraft::query()
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $underReview = $drafts->first(fn (AssessmentDraft $item) => $item->isUnderReview());
            if ($underReview) {
                throw new DomainException('Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');
            }

            $published = $drafts->first(fn (AssessmentDraft $item) => $item->isPublished());
            if ($published) {
                throw new DomainException('Pengajuan analisis karier Anda sudah dipublikasikan dan tidak dapat dikirim ulang.');
            }

            $draft = $drafts->first(fn (AssessmentDraft $item) => $item->isEditableByStudent());

            $validation = $this->validator->validate($user, $draft);
            if (! $validation['assessment_complete'] || ! $validation['academic_complete'] || ! $draft) {
                $errors = [
                    'submission' => 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.',
                ];

                if (! $validation['assessment_complete']) {
                    $errors['assessment'] = $validation['assessment_message'];
                }

                if (! $validation['academic_complete']) {
                    $errors['academic'] = $validation['academic_message'];
                }

                throw ValidationException::withMessages($errors);
            }

            $nextVersion = $draft->isRevisionRequired()
                ? ((int) $draft->version + 1)
                : max(1, (int) $draft->version);

            $assessorId = $this->resolveAssignedAssessorId($draft);
            $submittedAt = now();

            $this->createAnswerSnapshots($draft, $nextVersion);
            $this->createAcademicSnapshots($user, $draft, $nextVersion);

            $draft->forceFill([
                'status' => AssessmentDraft::STATUS_UNDER_REVIEW,
                'version' => $nextVersion,
                'assessor_id' => $assessorId,
                'submitted_at' => $submittedAt,
            ])->save();

            return $draft->fresh(['assessor', 'answerSnapshots', 'academicSnapshots']);
        });
    }

    private function createAnswerSnapshots(AssessmentDraft $draft, int $version): void
    {
        $activeQuestions = AssessmentQuestion::query()
            ->with('category')
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $answers = $draft->answers()
            ->with('option')
            ->whereIn('assessment_question_id', $activeQuestions->keys())
            ->get();

        // Guard against any partial rows before inserting fresh versioned snapshots.
        SubmissionAnswerSnapshot::query()
            ->where('assessment_draft_id', $draft->id)
            ->where('version', $version)
            ->delete();

        $rows = [];
        $now = now();

        foreach ($answers as $answer) {
            $question = $activeQuestions->get($answer->assessment_question_id);
            $option = $answer->option;
            if (! $question || ! $option) {
                continue;
            }

            $rows[] = [
                'assessment_draft_id' => $draft->id,
                'version' => $version,
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $option->id,
                'question_code' => $question->code,
                'category_name' => $question->category?->name ?? 'Umum',
                'question_statement' => $question->statement,
                'option_label' => $option->label,
                'option_value' => $option->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            SubmissionAnswerSnapshot::insert($rows);
        }
    }

    private function createAcademicSnapshots(User $user, AssessmentDraft $draft, int $version): void
    {
        $records = StudentAcademicRecord::query()
            ->where('user_id', $user->id)
            ->orderBy('semester')
            ->orderBy('course_code')
            ->orderBy('course_name')
            ->get();

        SubmissionAcademicSnapshot::query()
            ->where('assessment_draft_id', $draft->id)
            ->where('version', $version)
            ->delete();

        $rows = [];
        $now = now();

        foreach ($records as $record) {
            $rows[] = [
                'assessment_draft_id' => $draft->id,
                'version' => $version,
                'student_academic_record_id' => $record->id,
                'course_id' => $record->course_id,
                'semester' => $record->semester,
                'academic_term' => $record->academic_term,
                'course_code' => $record->course_code,
                'course_name' => $record->course_name,
                'sks' => $record->sks,
                'grade' => $record->grade,
                'notes' => $record->notes,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            SubmissionAcademicSnapshot::insert($rows);
        }
    }

    private function resolveAssignedAssessorId(AssessmentDraft $draft): ?int
    {
        if ($draft->assessor_id) {
            $stillAssessor = User::query()
                ->whereKey($draft->assessor_id)
                ->whereHas('role', fn ($q) => $q->where('name', Role::ASSESSOR))
                ->exists();

            if ($stillAssessor) {
                return (int) $draft->assessor_id;
            }
        }

        $assessor = User::query()
            ->whereHas('role', fn ($q) => $q->where('name', Role::ASSESSOR))
            ->withCount([
                'assignedSubmissions' => fn ($q) => $q->where('status', AssessmentDraft::STATUS_UNDER_REVIEW),
            ])
            ->orderBy('assigned_submissions_count')
            ->orderBy('id')
            ->first();

        return $assessor?->id;
    }
}
