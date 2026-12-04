<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;

class StudentAcademicRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function view(User $user, StudentAcademicRecord $record): bool
    {
        return $user->hasRole(Role::MAHASISWA) && $user->id === $record->user_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::MAHASISWA);
    }

    public function update(User $user, StudentAcademicRecord $record): bool
    {
        return $user->hasRole(Role::MAHASISWA) && $user->id === $record->user_id;
    }

    public function delete(User $user, StudentAcademicRecord $record): bool
    {
        return $user->hasRole(Role::MAHASISWA) && $user->id === $record->user_id;
    }
}
