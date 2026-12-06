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
     * otorisasi Assessor penanggung jawab, dan kelengkapan evaluasi pada versi aktif.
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
            ->where('assessment_draft_id', $submission->id)
            ->where('version', (int) $submission->version)
            ->first();

        $hasCurrentEvaluation = $evaluation !== null;
        $hasSummary = $evaluation !== null && $evaluation->hasEvaluationSummary();
        $hasRecommendations = $evaluation !== null && $evaluation->hasRecommendations();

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
            if (! $hasSummary) {
                $errors['evaluation_summary'] = 'Ringkasan evaluasi wajib diisi sebelum hasil analisis dipublikasikan.';
            }

            if (! $hasRecommendations) {
                $errors['recommendations'] = 'Rekomendasi karier wajib diisi sebelum hasil analisis dipublikasikan.';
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
                'key' => 'evaluation_summary',
                'label' => 'Ringkasan evaluasi terisi',
                'passed' => $hasSummary,
                'message' => $hasSummary
                    ? 'Ringkasan evaluasi telah dilengkapi.'
                    : 'Ringkasan evaluasi belum diisi.',
            ],
            [
                'key' => 'recommendations',
                'label' => 'Rekomendasi karier terisi',
                'passed' => $hasRecommendations,
                'message' => $hasRecommendations
                    ? 'Rekomendasi karier telah dilengkapi.'
                    : 'Rekomendasi karier belum diisi.',
            ],
        ];

        return [
            'is_assigned_assessor' => $isAssignedAssessor,
            'is_under_review' => $isUnderReview,
            'is_already_published' => $isAlreadyPublished,
            'has_current_evaluation' => $hasCurrentEvaluation,
            'evaluation' => $evaluation,
            'evaluation_summary_complete' => $hasSummary,
            'recommendations_complete' => $hasRecommendations,
            'ready_to_publish' => $isAssignedAssessor
                && $isUnderReview
                && $hasCurrentEvaluation
                && $hasSummary
                && $hasRecommendations,
            'checklist' => $checklist,
            'errors' => $errors,
        ];
    }
}
