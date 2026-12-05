<?php

namespace App\Services;

use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Support\Collection;

class AssessmentSubmissionValidator
{
    /**
     * Validate completeness and integrity of Career Assessment (US-01/US-03)
     * and Academic Profile & KHS (US-04) from actual database records.
     *
     * @return array<string, mixed>
     */
    public function validate(User $user, ?AssessmentDraft $draft = null): array
    {
        $draft ??= AssessmentDraft::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();

        $activeQuestions = AssessmentQuestion::query()
            ->with(['category', 'options'])
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();

        $assessment = $this->validateAssessment($activeQuestions, $draft);
        $academic = $this->validateAcademic($user, $draft);

        $isLocked = $draft?->isLocked() ?? false;
        $missingSections = [];

        if (! $assessment['complete']) {
            $missingSections[] = [
                'key' => 'assessment',
                'title' => 'Career Assessment',
                'message' => $assessment['message'],
                'details' => $assessment['details'],
                'action_url' => route('assessment.fill'),
                'action_label' => $draft ? 'Lanjutkan Assessment' : 'Mulai Career Assessment',
            ];
        }

        if (! $academic['complete']) {
            $missingSections[] = [
                'key' => 'academic',
                'title' => 'Academic Profile & KHS',
                'message' => $academic['message'],
                'details' => $academic['details'],
                'action_url' => route('academic.index'),
                'action_label' => $academic['course_count'] > 0 ? 'Perbaiki Data Akademik' : 'Isi Data Akademik & KHS',
            ];
        }

        return [
            'draft' => $draft,
            'is_locked' => $isLocked,
            'assessment_complete' => $assessment['complete'],
            'academic_complete' => $academic['complete'],
            'ready_to_submit' => ! $isLocked && $assessment['complete'] && $academic['complete'],
            'total_questions' => $assessment['total_questions'],
            'category_count' => $assessment['category_count'],
            'valid_answer_count' => $assessment['valid_answer_count'],
            'invalid_answer_count' => $assessment['invalid_answer_count'],
            'unanswered_count' => $assessment['unanswered_count'],
            'progress_percent' => $assessment['progress_percent'],
            'assessment_message' => $assessment['message'],
            'academic_semester_count' => $academic['semester_count'],
            'academic_course_count' => $academic['course_count'],
            'academic_total_sks' => $academic['total_sks'],
            'academic_message' => $academic['message'],
            'academic_last_updated_at' => $academic['last_updated_at'],
            'missing_sections' => $missingSections,
        ];
    }

    /**
     * @param  Collection<int, AssessmentQuestion>  $activeQuestions
     * @return array<string, mixed>
     */
    private function validateAssessment(Collection $activeQuestions, ?AssessmentDraft $draft): array
    {
        $totalQuestions = $activeQuestions->count();
        $categoryCount = $activeQuestions->pluck('assessment_category_id')->unique()->count();

        if ($totalQuestions === 0) {
            return [
                'complete' => false,
                'total_questions' => 0,
                'category_count' => 0,
                'valid_answer_count' => 0,
                'invalid_answer_count' => 0,
                'unanswered_count' => 0,
                'progress_percent' => 0,
                'message' => 'Bank soal asesmen belum memiliki pertanyaan aktif.',
                'details' => ['Belum ada pertanyaan aktif pada bank soal US-01.'],
            ];
        }

        if ($draft && $draft->isLocked()) {
            $snapshotCount = $draft->answerSnapshots()
                ->where('version', $draft->version)
                ->count();

            $answeredCount = $snapshotCount > 0
                ? $snapshotCount
                : $draft->answers()->whereIn('assessment_question_id', $activeQuestions->pluck('id'))->count();

            $percent = (int) round(($answeredCount / $totalQuestions) * 100);

            return [
                'complete' => true,
                'total_questions' => $totalQuestions,
                'category_count' => $categoryCount,
                'valid_answer_count' => $answeredCount,
                'invalid_answer_count' => 0,
                'unanswered_count' => max(0, $totalQuestions - $answeredCount),
                'progress_percent' => min(100, $percent),
                'message' => 'Career Assessment lengkap dan terkunci dalam pengajuan.',
                'details' => [],
            ];
        }

        if (! $draft) {
            return [
                'complete' => false,
                'total_questions' => $totalQuestions,
                'category_count' => $categoryCount,
                'valid_answer_count' => 0,
                'invalid_answer_count' => 0,
                'unanswered_count' => $totalQuestions,
                'progress_percent' => 0,
                'message' => "Anda belum memulai pengisian Career Assessment (0 dari {$totalQuestions} pertanyaan terjawab).",
                'details' => ["{$totalQuestions} pertanyaan Career Assessment belum dijawab."],
            ];
        }

        $answersByQuestion = $draft->answers()
            ->with('option')
            ->whereIn('assessment_question_id', $activeQuestions->pluck('id'))
            ->get()
            ->keyBy('assessment_question_id');

        $validAnswerCount = 0;
        $invalidAnswerCount = 0;
        $missingNumbers = [];
        $invalidNumbers = [];

        foreach ($activeQuestions->values() as $index => $question) {
            $number = $index + 1;
            $answer = $answersByQuestion->get($question->id);

            if (! $answer) {
                $missingNumbers[] = $number;

                continue;
            }

            $validOptionIds = $question->options->pluck('id')->all();
            if (! $answer->option || (int) $answer->option->assessment_question_id !== (int) $question->id || ! in_array((int) $answer->assessment_option_id, $validOptionIds, true)) {
                $invalidAnswerCount++;
                $invalidNumbers[] = $number;

                continue;
            }

            $validAnswerCount++;
        }

        $unansweredCount = count($missingNumbers);
        $percent = (int) round(($validAnswerCount / $totalQuestions) * 100);
        $complete = $validAnswerCount === $totalQuestions && $invalidAnswerCount === 0 && $unansweredCount === 0;

        $details = [];
        if ($unansweredCount > 0) {
            $preview = implode(', ', array_slice($missingNumbers, 0, 5));
            $suffix = $unansweredCount > 5 ? ', ...' : '';
            $details[] = "{$unansweredCount} pertanyaan belum dijawab (Nomor {$preview}{$suffix}).";
        }
        if ($invalidAnswerCount > 0) {
            $previewInvalid = implode(', ', array_slice($invalidNumbers, 0, 5));
            $details[] = "{$invalidAnswerCount} jawaban tidak valid atau tidak sesuai opsi pertanyaan (Nomor {$previewInvalid}).";
        }

        $message = $complete
            ? 'Seluruh pertanyaan Career Assessment telah dijawab dengan valid.'
            : implode(' ', $details);

        return [
            'complete' => $complete,
            'total_questions' => $totalQuestions,
            'category_count' => $categoryCount,
            'valid_answer_count' => $validAnswerCount,
            'invalid_answer_count' => $invalidAnswerCount,
            'unanswered_count' => $unansweredCount,
            'progress_percent' => $percent,
            'message' => $message,
            'details' => $details,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAcademic(User $user, ?AssessmentDraft $draft): array
    {
        if ($draft && $draft->isLocked()) {
            $snapshots = $draft->academicSnapshots()
                ->where('version', $draft->version)
                ->get();

            if ($snapshots->isNotEmpty()) {
                return [
                    'complete' => true,
                    'semester_count' => $snapshots->pluck('semester')->unique()->count(),
                    'course_count' => $snapshots->count(),
                    'total_sks' => (int) $snapshots->sum('sks'),
                    'last_updated_at' => $draft->submitted_at,
                    'message' => 'Academic Profile & KHS lengkap dan terkunci dalam pengajuan.',
                    'details' => [],
                ];
            }
        }

        $records = StudentAcademicRecord::query()
            ->with('course')
            ->where('user_id', $user->id)
            ->orderBy('semester')
            ->orderBy('course_name')
            ->get();

        $courseCount = $records->count();
        $semesterCount = $records->pluck('semester')->unique()->count();
        $totalSks = (int) $records->sum('sks');
        $lastUpdated = $records->max('updated_at');

        if ($courseCount === 0) {
            return [
                'complete' => false,
                'semester_count' => 0,
                'course_count' => 0,
                'total_sks' => 0,
                'last_updated_at' => null,
                'message' => 'Belum ada data mata kuliah dan nilai KHS yang dimasukkan.',
                'details' => ['Tambahkan minimal data mata kuliah dan nilai KHS pada halaman Academic Profile & KHS.'],
            ];
        }

        $details = [];

        foreach ($records as $record) {
            $label = trim((string) $record->course_name) !== '' ? $record->course_name : 'Mata kuliah #'.$record->id;

            if (! is_int($record->semester) || $record->semester < 1 || $record->semester > 14) {
                $details[] = "Semester pada mata kuliah \"{$label}\" harus bernilai antara 1 sampai 14.";
            }

            $courseName = trim((string) $record->course_name);
            if ($courseName === '' || mb_strlen($courseName) > 150) {
                $details[] = "Nama mata kuliah pada catatan akademik #{$record->id} wajib diisi (maksimal 150 karakter).";
            }

            if (! is_int($record->sks) || $record->sks < 1 || $record->sks > 6) {
                $details[] = "Jumlah SKS pada mata kuliah \"{$label}\" harus bernilai antara 1 sampai 6.";
            }

            $grade = strtoupper(trim((string) $record->grade));
            if (! in_array($grade, StudentAcademicRecord::ALLOWED_GRADES, true)) {
                $details[] = "Nilai KHS pada mata kuliah \"{$label}\" tidak valid (gunakan A, AB, B, BC, C, D, atau E).";
            }

            if ($record->course_id !== null && ! $record->course) {
                $details[] = "Referensi mata kuliah katalog pada \"{$label}\" sudah tidak valid.";
            }
        }

        $complete = $details === [];

        return [
            'complete' => $complete,
            'semester_count' => $semesterCount,
            'course_count' => $courseCount,
            'total_sks' => $totalSks,
            'last_updated_at' => $lastUpdated,
            'message' => $complete
                ? "Academic Profile & KHS lengkap ({$semesterCount} semester, {$courseCount} mata kuliah, {$totalSks} SKS)."
                : $details[0],
            'details' => $details,
        ];
    }
}
