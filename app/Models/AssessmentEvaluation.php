<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentEvaluation extends Model
{
    public const STATUS_UNGRADED = 'Belum Dinilai';

    public const STATUS_GRADED = 'Sudah Dinilai';

    protected $fillable = [
        'assessment_draft_id',
        'submission_version',
        'assessor_id',
        'score',
        'evaluation_notes',
        'feedback',
        'recommended_career_category_id',
        'recommended_profession_id',
        'career_recommendation',
        'revision_notes',
        'evaluated_at',
        'published_at',
    ];

    protected $attributes = [
        'submission_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'submission_version' => 'integer',
            'score' => 'float',
            'evaluated_at' => 'datetime',
            'published_at' => 'datetime',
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

    public function recommendedCategory(): BelongsTo
    {
        return $this->belongsTo(CareerCategory::class, 'recommended_career_category_id');
    }

    public function recommendedProfession(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'recommended_profession_id');
    }

    public function hasScore(): bool
    {
        return $this->score !== null;
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function hasEvaluationNotes(): bool
    {
        return trim((string) $this->evaluation_notes) !== '';
    }

    public function hasFeedback(): bool
    {
        return trim((string) $this->feedback) !== '';
    }

    public function hasCareerRecommendation(): bool
    {
        return $this->recommended_career_category_id !== null
            || $this->recommended_profession_id !== null
            || trim((string) $this->career_recommendation) !== '';
    }

    public function isCompleteForPublication(): bool
    {
        return $this->hasEvaluationNotes()
            && $this->hasFeedback()
            && $this->hasCareerRecommendation();
    }

    public function scoreStatusLabel(): string
    {
        return $this->hasScore() ? self::STATUS_GRADED : self::STATUS_UNGRADED;
    }

    public function formattedScore(): ?string
    {
        if (! $this->hasScore()) {
            return null;
        }

        return fmod($this->score, 1.0) === 0.0
            ? (string) (int) $this->score
            : rtrim(rtrim(number_format($this->score, 2, '.', ''), '0'), '.');
    }

    public function recommendationSummary(): ?string
    {
        $parts = array_filter([
            $this->recommendedProfession?->name,
            $this->recommendedCategory?->name,
            trim((string) $this->career_recommendation) !== '' ? trim((string) $this->career_recommendation) : null,
        ]);

        return $parts !== [] ? implode(' — ', $parts) : null;
    }
}
