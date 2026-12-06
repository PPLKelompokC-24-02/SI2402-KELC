<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionAnswerSnapshot extends Model
{
    protected $fillable = [
        'assessment_draft_id',
        'version',
        'assessment_question_id',
        'assessment_option_id',
        'question_code',
        'category_name',
        'question_statement',
        'option_label',
        'option_value',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'option_value' => 'integer',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssessmentDraft::class, 'assessment_draft_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'assessment_question_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(AssessmentOption::class, 'assessment_option_id');
    }
}
