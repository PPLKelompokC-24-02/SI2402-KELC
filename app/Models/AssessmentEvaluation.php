<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentEvaluation extends Model
{
    protected $fillable = [
        'assessment_draft_id',
        'version',
        'assessor_id',
        'score',
        'evaluation_summary',
        'feedback',
        'recommendations',
    ];

    protected $attributes = [
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'score' => 'float',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(AssessmentDraft::class, 'assessment_draft_id');
    }

    public function assessmentDraft(): BelongsTo
    {
        return $this->belongsTo(AssessmentDraft::class, 'assessment_draft_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }

    public function hasEvaluationSummary(): bool
    {
        return trim((string) $this->evaluation_summary) !== '';
    }

    public function hasRecommendations(): bool
    {
        return trim((string) $this->recommendations) !== '';
    }

    public function isCompleteForPublication(): bool
    {
        return $this->hasEvaluationSummary() && $this->hasRecommendations();
    }
}
