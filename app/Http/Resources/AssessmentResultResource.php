<?php

namespace App\Http\Resources;

use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssessmentResultResource extends JsonResource
{
    public function __construct(
        ?AssessmentDraft $submission,
        private readonly ?AssessmentEvaluation $evaluation,
    ) {
        parent::__construct($submission);
    }

    public function toArray(Request $request): array
    {
        $submission = $this->resource;

        if (! $submission) {
            return ['submission' => null];
        }

        $status = [
            'id' => $submission->id,
            'status' => $submission->status,
            'version' => $submission->version,
            'submitted_at' => $submission->submitted_at?->toISOString(),
        ];

        if ($submission->isRevisionRequired()) {
            $status['revision_notes'] = $submission->revision_notes;
        }

        $evaluation = $this->evaluation;

        if (! $evaluation) {
            return ['submission' => $status];
        }

        return [
            'submission' => [
                ...$status,
                'published_at' => $submission->published_at?->toISOString(),
                'published_by' => $submission->publisher?->name,
            ],
            'evaluation' => [
                'score' => $evaluation->score,
                'evaluation_notes' => $evaluation->evaluation_notes,
                'feedback' => $evaluation->feedback,
                'career_recommendation' => $evaluation->career_recommendation,
                'recommended_category' => $evaluation->recommendedCategory?->only(['id', 'name']),
                'recommended_profession' => $evaluation->recommendedProfession?->only(['id', 'name']),
            ],
            'answer_snapshots_count' => $submission->answerSnapshots->count(),
            'academic_snapshots_count' => $submission->academicSnapshots->count(),
        ];
    }
}
