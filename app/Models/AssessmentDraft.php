<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentDraft extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_UNDER_REVIEW = 'UNDER_REVIEW';

    public const STATUS_REVISION_REQUIRED = 'REVISION_REQUIRED';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    protected $fillable = [
        'user_id',
        'assessor_id',
        'status',
        'version',
        'last_question_id',
        'last_saved_at',
        'submitted_at',
        'revision_notes',
        'published_at',
        'published_by',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'last_saved_at' => 'datetime',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function lastQuestion(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'last_question_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AssessmentAnswer::class);
    }

    public function answerSnapshots(): HasMany
    {
        return $this->hasMany(SubmissionAnswerSnapshot::class);
    }

    public function academicSnapshots(): HasMany
    {
        return $this->hasMany(SubmissionAcademicSnapshot::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(AssessmentEvaluation::class, 'assessment_draft_id')
            ->orderByDesc('submission_version');
    }

    public function currentEvaluation(): ?AssessmentEvaluation
    {
        $version = (int) $this->version;

        if ($this->relationLoaded('evaluations')) {
            return $this->evaluations->firstWhere('submission_version', $version);
        }

        return $this->evaluations()
            ->where('submission_version', $version)
            ->first();
    }

    public function scopePublishedWithEvaluation(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->whereHas('evaluations', function (Builder $evaluationQuery): void {
                $evaluationQuery
                    ->whereColumn('assessment_evaluations.submission_version', 'assessment_drafts.version')
                    ->whereNotNull('assessment_evaluations.published_at');
            });
    }

    public function publishedEvaluation(): ?AssessmentEvaluation
    {
        if (! $this->isPublished()) {
            return null;
        }

        $evaluation = $this->currentEvaluation();
        if (! $evaluation || ! $evaluation->isPublished()) {
            return null;
        }

        return $evaluation;
    }

    public function scoreStatusLabel(): string
    {
        return $this->currentEvaluation()?->scoreStatusLabel() ?? AssessmentEvaluation::STATUS_UNGRADED;
    }

    public function formattedScore(): ?string
    {
        return $this->currentEvaluation()?->formattedScore();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_REVISION_REQUIRED => 'Revision Required',
            default => $this->status,
        };
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isUnderReview(): bool
    {
        return $this->status === self::STATUS_UNDER_REVIEW;
    }

    public function isRevisionRequired(): bool
    {
        return $this->status === self::STATUS_REVISION_REQUIRED;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isEditableByStudent(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISION_REQUIRED], true);
    }

    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_UNDER_REVIEW, self::STATUS_PUBLISHED], true);
    }
}
