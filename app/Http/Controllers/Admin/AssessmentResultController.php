<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminAssessmentResultIndexRequest;
use App\Http\Resources\AdminAssessmentResultResource;
use App\Models\AssessmentDraft;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * API Controller read-only untuk Admin memantau hasil evaluasi Career Assessment
 * yang telah dipublikasikan oleh Assessor (US-10).
 */
class AssessmentResultController extends Controller
{
    public function index(AdminAssessmentResultIndexRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAnyAdmin', AssessmentDraft::class);

        $keyword = trim((string) ($request->validated('keyword') ?? ''));
        $sort = $request->validated('sort') ?? 'newest';

        $query = AssessmentDraft::query()
            ->publishedWithEvaluation()
            ->with([
                'user:id,name,email',
                'assessor:id,name',
                'publisher:id,name',
                'evaluations' => fn ($q) => $q
                    ->whereNotNull('published_at')
                    ->with(['assessor:id,name', 'recommendedCategory:id,name', 'recommendedProfession:id,name'])
                    ->orderByDesc('submission_version'),
            ])
            ->when($keyword !== '', function (Builder $builder) use ($keyword): void {
                $pattern = '%'.$keyword.'%';
                $builder->whereHas('user', function (Builder $userQuery) use ($pattern): void {
                    $userQuery->where(function (Builder $match) use ($pattern): void {
                        $match->whereLike('name', $pattern)
                            ->orWhereLike('email', $pattern);
                    });
                });
            });

        if ($sort === 'oldest') {
            $query->orderBy('published_at')->orderBy('id');
        } else {
            $query->orderByDesc('published_at')->orderByDesc('id');
        }

        $results = $query
            ->paginate($request->integer('per_page', 10))
            ->withQueryString();

        return AdminAssessmentResultResource::collection($results)->additional([
            'message' => $results->total()
                ? 'Daftar hasil evaluasi Career Assessment yang telah dipublikasikan.'
                : 'Belum ada hasil evaluasi Career Assessment yang dipublikasikan.',
        ]);
    }

    public function show(string $result): AdminAssessmentResultResource
    {
        Gate::authorize('viewAnyAdmin', AssessmentDraft::class);

        $submission = AssessmentDraft::query()
            ->publishedWithEvaluation()
            ->with([
                'user:id,name,email',
                'assessor:id,name',
                'publisher:id,name',
                'evaluations' => fn ($q) => $q
                    ->whereNotNull('published_at')
                    ->with(['assessor:id,name', 'recommendedCategory:id,name', 'recommendedProfession:id,name'])
                    ->orderByDesc('submission_version'),
            ])
            ->findOrFail($result);

        Gate::authorize('viewPublishedAdmin', $submission);

        $submission->load([
            'answerSnapshots' => fn ($q) => $q
                ->where('version', $submission->version)
                ->orderBy('question_code')
                ->orderBy('id'),
            'academicSnapshots' => fn ($q) => $q
                ->where('version', $submission->version)
                ->orderBy('semester')
                ->orderBy('course_code')
                ->orderBy('course_name'),
        ]);

        return (new AdminAssessmentResultResource($submission))->additional([
            'message' => 'Detail hasil evaluasi Career Assessment.',
        ]);
    }
}
