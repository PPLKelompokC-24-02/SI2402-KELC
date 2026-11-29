<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master daftar aktivitas checklist Career Progress Tracking (US-22).
 *
 * Aktivitas dikategorikan ke dalam kelompok fitur (group_key / group_label).
 * Data ini adalah referensi global yang dibaca semua mahasiswa;
 * status centang per-mahasiswa disimpan di StudentProgressCheck.
 */
class ProgressChecklistItem extends Model
{
    // ---- Kelompok Aktivitas (sesuai 6 fitur Career Compass dari referensi desain) ----

    public const GROUP_ASSESSMENT  = 'career_assessment';
    public const GROUP_EXPLORATION = 'career_exploration';
    public const GROUP_ACTION_PLAN = 'career_action_plan';
    public const GROUP_EVENT       = 'event_management';
    public const GROUP_CV          = 'portfolio_cv';
    public const GROUP_PROGRESS    = 'career_progress';

    /**
     * Semua kelompok berikut label dan deskripsinya, terurut sesuai tampilan referensi.
     */
    public const GROUPS = [
        self::GROUP_ASSESSMENT => [
            'label'       => 'Career Assessment & Academic Analysis',
            'description' => 'Lengkapi asesmen dan data akademik untuk mendapatkan analisis karier dari assessor.',
            'order'       => 1,
        ],
        self::GROUP_EXPLORATION => [
            'label'       => 'Career Exploration & Career Path',
            'description' => 'Jelajahi berbagai profesi, kompetensi, dan jalur karier yang sesuai.',
            'order'       => 2,
        ],
        self::GROUP_ACTION_PLAN => [
            'label'       => 'Career Action Plan',
            'description' => 'Buat dan kelola rencana pengembangan diri untuk mencapai tujuan kariermu.',
            'order'       => 3,
        ],
        self::GROUP_EVENT => [
            'label'       => 'Event Management',
            'description' => 'Temukan dan ikuti seminar, workshop, pelatihan, dan kegiatan karier lainnya.',
            'order'       => 4,
        ],
        self::GROUP_CV => [
            'label'       => 'Portfolio & CV Builder',
            'description' => 'Kelola portofolio, sertifikat, skill, dan buat CV untuk mendukung kariermu.',
            'order'       => 5,
        ],
        self::GROUP_PROGRESS => [
            'label'       => 'Career Progress Tracking',
            'description' => 'Pantau perkembangan dan tandai aktivitas yang sudah kamu kerjakan.',
            'order'       => 6,
        ],
    ];

    protected $fillable = [
        'group_key',
        'group_label',
        'group_description',
        'group_order',
        'title',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'sort_order'  => 'integer',
        'group_order' => 'integer',
    ];

    // ---- Scopes ----

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('group_order')->orderBy('sort_order');
    }

    // ---- Relasi ----

    public function progressChecks(): HasMany
    {
        return $this->hasMany(StudentProgressCheck::class, 'checklist_item_id');
    }
}
