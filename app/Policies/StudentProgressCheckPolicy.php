<?php

namespace App\Policies;

use App\Models\StudentProgressCheck;
use App\Models\User;

/**
 * Policy untuk StudentProgressCheck (AC-08).
 * Mahasiswa hanya boleh melihat / mengubah progress milik dirinya sendiri.
 * Validasi dilakukan di sisi backend, bukan hanya menyembunyikan data di frontend.
 */
class StudentProgressCheckPolicy
{
    /**
     * Mahasiswa dapat mengubah/toggle checklist hanya miliknya sendiri.
     */
    public function toggle(User $user, StudentProgressCheck $check): bool
    {
        return $user->id === $check->user_id;
    }
}
