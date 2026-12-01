<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Role;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::ADMIN, Role::MAHASISWA);
    }

    public function view(User $user, Course $course): bool
    {
        return $user->hasRole(Role::ADMIN) || ($user->hasRole(Role::MAHASISWA) && $course->is_active);
    }

    public function manage(User $user): bool
    {
        return $user->hasRole(Role::ADMIN);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::ADMIN);
    }

    public function update(User $user, Course $course): bool
    {
        return $user->hasRole(Role::ADMIN);
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->hasRole(Role::ADMIN);
    }
}
