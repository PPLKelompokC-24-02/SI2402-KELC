<?php

namespace App\Policies;

use App\Models\AssessmentEvaluation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AssessmentEvaluationPolicy
{
    public function view(User $user, AssessmentEvaluation $evaluation): Response|bool
    {
        $submission = $evaluation->submission;
        if (! $submission) {
            return false;
        }

        if ($user->hasRole(Role::ASSESSOR)) {
            return $submission->assessor_id !== null
                && (int) $user->id === (int) $submission->assessor_id
                && ! $submission->isDraft();
        }

        if ($user->hasRole(Role::MAHASISWA)) {
            if ((int) $user->id !== (int) $submission->user_id) {
                return false;
            }

            if (! $submission->isPublished()) {
                return Response::deny('Hasil evaluasi belum dipublikasikan oleh Assessor.');
            }

            return true;
        }

        if ($user->hasRole(Role::ADMIN)) {
            return $submission->isPublished() && $evaluation->isPublished();
        }

        return false;
    }
}
