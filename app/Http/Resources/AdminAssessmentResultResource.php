<?php

namespace App\Http\Resources;

use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource read-only untuk hasil evaluasi Career Assessment berstatus Published (US-10).
 *
 * @property-read AssessmentDraft $resource
 */
class AdminAssessmentResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var AssessmentDraft $submission */
        $submission = $this->resource;
        $evaluation = $submission->publishedEvaluation();
        $assessor = $evaluation?->assessor ?? $submission->publisher ?? $submission->assessor;
        $publishedAt = $submission->published_at ?? $evaluation?->published_at;
        $isDetail = $submission->relationLoaded('answerSnapshots');

        $payload = [
            'id' => $submission->id,
            'status' => $submission->status,
            'status_label' => 'Telah Dipublikasikan',
            'version' => $submission->version,
            'submitted_at' => $submission->submitted_at?->toISOString(),
            'submitted_at_label' => $this->formatTimestamp($submission->submitted_at),
            'published_at' => $publishedAt?->toISOString(),
            'published_at_label' => $this->formatTimestamp($publishedAt),
            'student' => $this->whenLoaded('user', fn () => [
                'id' => $submission->user->id,
                'name' => $submission->user->name,
                'email' => $submission->user->email,
            ]),
            'assessor' => $assessor ? [
                'id' => $assessor->id,
                'name' => $assessor->name,
                'published_at' => $publishedAt?->toISOString(),
                'published_at_label' => $this->formatTimestamp($publishedAt),
            ] : null,
        ];

        if ($isDetail && $evaluation) {
            $relatedCategories = $submission->answerSnapshots
                ->pluck('category_name')
                ->filter(fn ($name) => is_string($name) && trim($name) !== '')
                ->unique()
                ->values()
                ->all();

            $payload['assessment'] = [
                'score' => $evaluation->score,
                'formatted_score' => $evaluation->formattedScore(),
                'score_status' => $evaluation->scoreStatusLabel(),
                'related_categories' => $relatedCategories,
                'answer_snapshots_count' => $submission->answerSnapshots->count(),
                'academic_snapshots_count' => $submission->relationLoaded('academicSnapshots')
                    ? $submission->academicSnapshots->count()
                    : 0,
            ];

            $payload['evaluation'] = [
                'score' => $evaluation->score,
                'formatted_score' => $evaluation->formattedScore(),
                'score_status' => $evaluation->scoreStatusLabel(),
                'evaluation_notes' => $evaluation->evaluation_notes,
                'feedback' => $evaluation->feedback,
                'recommended_category' => $evaluation->recommendedCategory?->only(['id', 'name']),
                'recommended_profession' => $evaluation->recommendedProfession?->only(['id', 'name']),
                'career_recommendation' => $evaluation->career_recommendation,
                'recommendation_summary' => $evaluation->recommendationSummary(),
                'evaluated_at' => $evaluation->evaluated_at?->toISOString(),
                'evaluated_at_label' => $this->formatTimestamp($evaluation->evaluated_at),
            ];
        } elseif ($isDetail) {
            $payload['assessment'] = [
                'score' => null,
                'formatted_score' => null,
                'score_status' => AssessmentEvaluation::STATUS_UNGRADED,
                'related_categories' => [],
                'answer_snapshots_count' => 0,
                'academic_snapshots_count' => 0,
            ];
            $payload['evaluation'] = null;
        }

        return $payload;
    }

    private function formatTimestamp(?CarbonInterface $timestamp): ?string
    {
        if (! $timestamp) {
            return null;
        }

        return $timestamp->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
    }
}
