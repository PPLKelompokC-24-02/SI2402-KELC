<?php

namespace App\Policies;

use App\Models\AssessmentDraft;
use App\Models\Role;
use App\Models\User;

class AssessmentDraftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function view(User $user, AssessmentDraft $draft): bool
    {
        return $user->hasRole(Role::MAHASISWA) && $user->id === $draft->user_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function update(User $user, AssessmentDraft $draft): bool
    {
        return $user->hasRole(Role::MAHASISWA)
            && $user->id === $draft->user_id
            && $draft->isDraft();
    }
}
