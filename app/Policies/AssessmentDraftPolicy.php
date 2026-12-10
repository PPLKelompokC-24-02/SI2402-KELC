<?php

namespace App\Policies;

use App\Models\AssessmentDraft;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AssessmentDraftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function viewAnyAssessor(User $user): bool
    {
        return $user->hasRole(Role::ASSESSOR);
    }

    public function viewAnyAdmin(User $user): bool
    {
        return $user->hasRole(Role::ADMIN);
    }

    public function viewPublishedAdmin(User $user, AssessmentDraft $draft): bool
    {
        return $user->hasRole(Role::ADMIN) && $draft->publishedEvaluation() !== null;
    }

    public function view(User $user, AssessmentDraft $draft): bool
    {
        if ($user->hasRole(Role::MAHASISWA)) {
            return $user->id === $draft->user_id;
        }

        if ($user->hasRole(Role::ASSESSOR)) {
            return $draft->assessor_id !== null
                && $user->id === $draft->assessor_id
                && ! $draft->isDraft();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function update(User $user, AssessmentDraft $draft): Response|bool
    {
        if (! $user->hasRole(Role::MAHASISWA) || $user->id !== $draft->user_id) {
            return false;
        }

        if ($draft->isLocked()) {
            return Response::deny('Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');
        }

        return $draft->isEditableByStudent();
    }

    public function submit(User $user, AssessmentDraft $draft): Response|bool
    {
        return $this->update($user, $draft);
    }

    public function evaluate(User $user, AssessmentDraft $draft): Response|bool
    {
        if (! $user->hasRole(Role::ASSESSOR) || $draft->assessor_id === null || $user->id !== $draft->assessor_id || $draft->isDraft()) {
            return false;
        }

        if ($draft->isPublished()) {
            return Response::deny('Evaluasi pengajuan yang sudah dipublikasikan tidak dapat diubah.');
        }

        return true;
    }

    public function requestRevision(User $user, AssessmentDraft $draft): Response|bool
    {
        return $this->evaluate($user, $draft);
    }

    public function publishAny(User $user): bool
    {
        return $user->hasRole(Role::ASSESSOR);
    }

    public function publish(User $user, AssessmentDraft $draft): bool
    {
        return $user->hasRole(Role::ASSESSOR)
            && $draft->assessor_id !== null
            && (int) $user->id === (int) $draft->assessor_id
            && ! $draft->isDraft();
    }

    public function viewPublishedResult(User $user, AssessmentDraft $draft): Response|bool
    {
        if (! $user->hasRole(Role::MAHASISWA) || (int) $user->id !== (int) $draft->user_id) {
            return false;
        }

        if (! $draft->isPublished()) {
            return Response::deny('Hasil analisis karier belum dipublikasikan oleh Assessor.');
        }

        return true;
    }
}
