<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAcademicRecord extends Model
{
    public const ALLOWED_GRADES = ['A', 'AB', 'B', 'BC', 'C', 'D', 'E'];

    public const GRADE_OPTIONS = [
        'A' => 'A — Sangat Baik',
        'AB' => 'AB — Baik Sekali',
        'B' => 'B — Baik',
        'BC' => 'BC — Cukup Baik',
        'C' => 'C — Cukup',
        'D' => 'D — Kurang',
        'E' => 'E — Tidak Lulus',
    ];

    protected $fillable = [
        'user_id',
        'course_id',
        'semester',
        'academic_term',
        'course_code',
        'course_name',
        'sks',
        'grade',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'sks' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
