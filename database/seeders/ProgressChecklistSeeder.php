<?php

namespace Database\Seeders;

use App\Models\ProgressChecklistItem;
use Illuminate\Database\Seeder;

/**
 * Seed master daftar aktivitas checklist Career Progress Tracking.
 * Data ini sesuai dengan referensi desain US-22 yang diberikan.
 * AC-09: Tidak ada verifikasi otomatis, hanya daftar aktivitas yang dikelola mahasiswa secara mandiri.
 */
class ProgressChecklistSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            // [1] Career Assessment & Academic Analysis
            [
                'group_key'         => ProgressChecklistItem::GROUP_ASSESSMENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['description'],
                'group_order'       => 1,
                'title'             => 'Mengisi dan mengirim Career Assessment',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_ASSESSMENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['description'],
                'group_order'       => 1,
                'title'             => 'Mengajukan analisis kepada assessor',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_ASSESSMENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ASSESSMENT]['description'],
                'group_order'       => 1,
                'title'             => 'Menggunakan analisis kepada assessor dan melihat hasilnya',
                'sort_order'        => 3,
            ],

            // [2] Career Exploration & Career Path
            [
                'group_key'         => ProgressChecklistItem::GROUP_EXPLORATION,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['description'],
                'group_order'       => 2,
                'title'             => 'Melihat daftar profesi',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_EXPLORATION,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['description'],
                'group_order'       => 2,
                'title'             => 'Membaca detail profesi dan kompetensi',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_EXPLORATION,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EXPLORATION]['description'],
                'group_order'       => 2,
                'title'             => 'Melihat jalur karier dan mata kuliah yang relevan',
                'sort_order'        => 3,
            ],

            // [3] Career Action Plan
            [
                'group_key'         => ProgressChecklistItem::GROUP_ACTION_PLAN,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['description'],
                'group_order'       => 3,
                'title'             => 'Membuat rencana pengembangan diri',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_ACTION_PLAN,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['description'],
                'group_order'       => 3,
                'title'             => 'Menentukan target dan tenggat waktu',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_ACTION_PLAN,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_ACTION_PLAN]['description'],
                'group_order'       => 3,
                'title'             => 'Memperbarui status rencana',
                'sort_order'        => 3,
            ],

            // [4] Event Management
            [
                'group_key'         => ProgressChecklistItem::GROUP_EVENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['description'],
                'group_order'       => 4,
                'title'             => 'Menjelajahi daftar event',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_EVENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['description'],
                'group_order'       => 4,
                'title'             => 'Melihat detail event',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_EVENT,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_EVENT]['description'],
                'group_order'       => 4,
                'title'             => 'Mendaftar event yang dipilih',
                'sort_order'        => 3,
            ],

            // [5] Portfolio & CV Builder
            [
                'group_key'         => ProgressChecklistItem::GROUP_CV,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['description'],
                'group_order'       => 5,
                'title'             => 'Melengkapi data profil, skill, dan pengalaman',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_CV,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['description'],
                'group_order'       => 5,
                'title'             => 'Menambahkan sertifikat atau proyek',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_CV,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_CV]['description'],
                'group_order'       => 5,
                'title'             => 'Membuat dan mengunduh CV',
                'sort_order'        => 3,
            ],

            // [6] Career Progress Tracking
            [
                'group_key'         => ProgressChecklistItem::GROUP_PROGRESS,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['description'],
                'group_order'       => 6,
                'title'             => 'Memeriksa checklist progres fitur',
                'sort_order'        => 1,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_PROGRESS,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['description'],
                'group_order'       => 6,
                'title'             => 'Memperbarui aktivitas yang sudah dikerjakan',
                'sort_order'        => 2,
            ],
            [
                'group_key'         => ProgressChecklistItem::GROUP_PROGRESS,
                'group_label'       => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['label'],
                'group_description' => ProgressChecklistItem::GROUPS[ProgressChecklistItem::GROUP_PROGRESS]['description'],
                'group_order'       => 6,
                'title'             => 'Menetapkan target pribadi',
                'sort_order'        => 3,
            ],
        ];

        foreach ($items as $item) {
            ProgressChecklistItem::firstOrCreate(
                ['group_key' => $item['group_key'], 'title' => $item['title']],
                $item
            );
        }
    }
}
