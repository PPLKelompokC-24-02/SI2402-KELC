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
}
