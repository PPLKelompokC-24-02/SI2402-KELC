<?php

namespace App\Services;

use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use App\Models\Role;
use App\Models\User;

class AssessmentPublicationValidator
{
    /**
     * Memeriksa kesiapan publikasi hasil analisis karier berdasarkan status pengajuan,
     * otorisasi Assessor penanggung jawab, dan kelengkapan evaluasi pada versi aktif
     * sesuai kontrak data US-07 (evaluation_notes, feedback, dan minimal satu rekomendasi karier).
     *
     * @return array<string, mixed>
     */
    public function validate(AssessmentDraft $submission, User $assessor): array
    {
        $isAssignedAssessor = $assessor->hasRole(Role::ASSESSOR)
            && $submission->assessor_id !== null
            && (int) $submission->assessor_id === (int) $assessor->id;

        $isUnderReview = $submission->isUnderReview();
        $isAlreadyPublished = $submission->isPublished();

        $evaluation = AssessmentEvaluation::query()
            ->with(['recommendedCategory', 'recommendedProfession'])
            ->where('assessment_draft_id', $submission->id)
            ->where('submission_version', (int) $submission->version)
            ->first();

        $hasCurrentEvaluation = $evaluation !== null;
        $hasEvaluationNotes = $evaluation !== null && $evaluation->hasEvaluationNotes();
        $hasFeedback = $evaluation !== null && $evaluation->hasFeedback();
        $hasCareerRecommendation = $evaluation !== null && $evaluation->hasCareerRecommendation();

        $errors = [];

        if (! $isAssignedAssessor) {
            $errors['assessor'] = 'Anda tidak ditugaskan sebagai peninjau pengajuan ini.';
        }

        if ($isAlreadyPublished) {
            $errors['status'] = 'Hasil analisis pengajuan ini sudah dipublikasikan sebelumnya.';
        } elseif (! $isUnderReview) {
            $errors['status'] = 'Publikasi hanya dapat dilakukan ketika status pengajuan adalah UNDER_REVIEW.';
        }

        if (! $hasCurrentEvaluation) {
            $errors['evaluation'] = 'Hasil evaluasi untuk versi pengajuan aktif (Versi '.$submission->version.') belum tersedia.';
        } else {
            if (! $hasEvaluationNotes) {
                $errors['evaluation_notes'] = 'Catatan evaluasi wajib diisi sebelum hasil analisis dipublikasikan.';
            }

            if (! $hasFeedback) {
                $errors['feedback'] = 'Feedback untuk mahasiswa wajib diisi sebelum hasil analisis dipublikasikan.';
            }

            if (! $hasCareerRecommendation) {
                $errors['career_recommendation'] = 'Minimal satu rekomendasi karier (bidang pekerjaan, profesi, atau catatan rekomendasi) wajib diisi sebelum publikasi.';
            }
        }

        if ($errors !== []) {
            $errors = [
                'publication' => 'Hasil analisis belum memenuhi syarat kelengkapan untuk dipublikasikan.',
                ...$errors,
            ];
        }

        $checklist = [
            [
                'key' => 'status',
                'label' => 'Status pengajuan UNDER_REVIEW (Versi '.$submission->version.')',
                'passed' => $isUnderReview,
                'message' => $isUnderReview
                    ? 'Pengajuan siap ditinjau dan dipublikasikan.'
                    : ($isAlreadyPublished
                        ? 'Pengajuan sudah berstatus PUBLISHED.'
                        : 'Status saat ini '.$submission->status.'; hanya UNDER_REVIEW yang dapat dipublikasikan.'),
            ],
            [
                'key' => 'evaluation_record',
                'label' => 'Evaluasi versi pengajuan aktif tersedia',
                'passed' => $hasCurrentEvaluation,
                'message' => $hasCurrentEvaluation
                    ? 'Data evaluasi untuk Versi '.$submission->version.' ditemukan.'
                    : 'Belum ada data evaluasi untuk Versi '.$submission->version.'.',
            ],
            [
                'key' => 'evaluation_notes',
                'label' => 'Catatan evaluasi terisi',
                'passed' => $hasEvaluationNotes,
                'message' => $hasEvaluationNotes
                    ? 'Catatan evaluasi telah dilengkapi.'
                    : 'Catatan evaluasi belum diisi.',
            ],
            [
                'key' => 'feedback',
                'label' => 'Feedback untuk mahasiswa terisi',
                'passed' => $hasFeedback,
                'message' => $hasFeedback
                    ? 'Feedback untuk mahasiswa telah dilengkapi.'
                    : 'Feedback untuk mahasiswa belum diisi.',
            ],
            [
                'key' => 'career_recommendation',
                'label' => 'Rekomendasi karier tersedia',
                'passed' => $hasCareerRecommendation,
                'message' => $hasCareerRecommendation
                    ? 'Rekomendasi bidang/profesi karier telah dilengkapi.'
                    : 'Belum ada bidang pekerjaan, profesi, atau catatan rekomendasi karier yang diisi.',
            ],
        ];

        return [
            'is_assigned_assessor' => $isAssignedAssessor,
            'is_under_review' => $isUnderReview,
            'is_already_published' => $isAlreadyPublished,
            'has_current_evaluation' => $hasCurrentEvaluation,
            'evaluation' => $evaluation,
            'evaluation_notes_complete' => $hasEvaluationNotes,
            'feedback_complete' => $hasFeedback,
            'career_recommendation_complete' => $hasCareerRecommendation,
            'ready_to_publish' => $isAssignedAssessor
                && $isUnderReview
                && $hasCurrentEvaluation
                && $hasEvaluationNotes
                && $hasFeedback
                && $hasCareerRecommendation,
            'checklist' => $checklist,
            'errors' => $errors,
        ];
    }
}
