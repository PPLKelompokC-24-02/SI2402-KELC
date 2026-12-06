<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionAcademicSnapshot extends Model
{
    protected $fillable = [
        'assessment_draft_id',
        'version',
        'student_academic_record_id',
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
            'version' => 'integer',
            'semester' => 'integer',
            'sks' => 'integer',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssessmentDraft::class, 'assessment_draft_id');
    }

    public function academicRecord(): BelongsTo
    {
        return $this->belongsTo(StudentAcademicRecord::class, 'student_academic_record_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
