<?php

namespace App\Services;

use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishAssessmentResult
{
    public function __construct(
        private readonly AssessmentPublicationValidator $validator,
    ) {}

    /**
     * Memublikasikan hasil analisis karier secara atomik untuk pengajuan versi aktif,
     * termasuk menyinkronkan published_at pada assessment_drafts dan assessment_evaluations.
     *
     * @throws AuthorizationException
     * @throws DomainException
     * @throws ValidationException
     */
    public function publish(AssessmentDraft $submission, User $assessor): AssessmentDraft
    {
        return DB::transaction(function () use ($submission, $assessor) {
            $locked = AssessmentDraft::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            if (! $assessor->hasRole(Role::ASSESSOR)
                || $locked->assessor_id === null
                || (int) $locked->assessor_id !== (int) $assessor->id) {
                throw new AuthorizationException('Anda tidak berwenang memublikasikan pengajuan ini.');
            }

            if ($locked->isPublished()) {
                throw new DomainException('Hasil analisis ini sudah dipublikasikan dan tidak dapat dipublikasikan ulang.');
            }

            if (! $locked->isUnderReview()) {
                throw new DomainException('Publikasi hanya dapat dilakukan untuk pengajuan yang berstatus UNDER_REVIEW.');
            }

            $validation = $this->validator->validate($locked, $assessor);

            if (! $validation['ready_to_publish']) {
                throw ValidationException::withMessages($validation['errors']);
            }

            $publishedAt = now();

            $locked->forceFill([
                'status' => AssessmentDraft::STATUS_PUBLISHED,
                'published_at' => $publishedAt,
                'published_by' => $assessor->id,
            ])->save();

            /** @var AssessmentEvaluation $evaluation */
            $evaluation = $validation['evaluation'];
            $evaluation->forceFill([
                'published_at' => $publishedAt,
            ])->save();

            return $locked->fresh([
                'user',
                'assessor',
                'publisher',
                'evaluations.recommendedCategory',
                'evaluations.recommendedProfession',
                'answerSnapshots',
                'academicSnapshots',
            ]);
        });
    }
}
