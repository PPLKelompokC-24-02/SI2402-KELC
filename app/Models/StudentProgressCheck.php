<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Status centang checklist per mahasiswa (US-22, AC-04, AC-08).
 *
 * Setiap baris mewakili 1 mahasiswa × 1 ProgressChecklistItem.
 * Constraint unique(user_id, checklist_item_id) mencegah duplikasi.
 */
class StudentProgressCheck extends Model
{
    protected $fillable = [
        'user_id',
        'checklist_item_id',
        'is_completed',
        'completed_at',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

    // ---- Relasi ----

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checklistItem(): BelongsTo
    {
        return $this->belongsTo(ProgressChecklistItem::class, 'checklist_item_id');
    }

    // ---- Helpers ----

    /**
     * Tandai sebagai selesai dan catat waktu selesai.
     */
    public function markCompleted(): void
    {
        $this->update([
            'is_completed' => true,
            'completed_at' => Carbon::now(),
        ]);
    }

    /**
     * Batalkan tanda centang.
     */
    public function markUncompleted(): void
    {
        $this->update([
            'is_completed' => false,
            'completed_at' => null,
        ]);
    }
}
