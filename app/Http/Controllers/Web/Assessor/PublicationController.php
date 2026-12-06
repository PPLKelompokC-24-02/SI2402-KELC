<?php

namespace App\Http\Controllers\Web\Assessor;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssessorPublicationIndexRequest;
use App\Models\AssessmentDraft;
use App\Services\AssessmentPublicationValidator;
use App\Services\PublishAssessmentResult;
use App\Support\AppLayout;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PublicationController extends Controller
{
    public function index(AssessorPublicationIndexRequest $request, AssessmentPublicationValidator $validator): View
    {
        Gate::authorize('publishAny', AssessmentDraft::class);

        $assessor = $request->user('web');
        $statusFilter = $request->validated('status') ?? 'all';
        $keyword = trim((string) ($request->validated('keyword') ?? ''));

        $baseQuery = AssessmentDraft::query()
            ->where('assessor_id', $assessor->id)
            ->whereIn('status', [
                AssessmentDraft::STATUS_UNDER_REVIEW,
                AssessmentDraft::STATUS_PUBLISHED,
            ]);

        $underReviewCount = (clone $baseQuery)
            ->where('status', AssessmentDraft::STATUS_UNDER_REVIEW)
            ->count();

        $publishedCount = (clone $baseQuery)
            ->where('status', AssessmentDraft::STATUS_PUBLISHED)
            ->count();

        $submissions = $baseQuery
            ->with(['user', 'publisher', 'evaluations.recommendedCategory', 'evaluations.recommendedProfession'])
            ->when($statusFilter === 'under_review', fn ($q) => $q->where('status', AssessmentDraft::STATUS_UNDER_REVIEW))
            ->when($statusFilter === 'published', fn ($q) => $q->where('status', AssessmentDraft::STATUS_PUBLISHED))
            ->when($keyword !== '', function ($q) use ($keyword) {
                $pattern = '%'.$keyword.'%';
                $q->whereHas('user', function ($userQuery) use ($pattern) {
                    $userQuery->whereLike('name', $pattern)
                        ->orWhereLike('email', $pattern)
                        ->orWhereLike('nim', $pattern);
                });
            })
            ->orderByRaw("CASE WHEN status = 'UNDER_REVIEW' THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 10))
            ->withQueryString();

        $validations = [];
        foreach ($submissions as $submission) {
            $validations[$submission->id] = $validator->validate($submission, $assessor);
        }

        return view('assessor.publications.index', [
            ...AppLayout::data($assessor),
            'submissions' => $submissions,
            'validations' => $validations,
            'statusFilter' => $statusFilter,
            'keyword' => $keyword,
            'underReviewCount' => $underReviewCount,
            'publishedCount' => $publishedCount,
        ]);
    }

    public function show(
        Request $request,
        AssessmentDraft $draft,
        AssessmentPublicationValidator $validator,
    ): View|JsonResponse {
        Gate::authorize('view', $draft);

        $assessor = $request->user('web');

        $draft->load([
            'user',
            'assessor',
            'publisher',
            'evaluations.recommendedCategory',
            'evaluations.recommendedProfession',
            'answerSnapshots' => fn ($q) => $q
                ->where('version', $draft->version)
                ->orderBy('question_code')
                ->orderBy('id'),
            'academicSnapshots' => fn ($q) => $q
                ->where('version', $draft->version)
                ->orderBy('semester')
                ->orderBy('course_code')
                ->orderBy('course_name'),
        ]);

        $validation = $validator->validate($draft, $assessor);
        $evaluation = $validation['evaluation'];

        if ($request->wantsJson()) {
            return response()->json([
                'submission' => [
                    'id' => $draft->id,
                    'status' => $draft->status,
                    'version' => $draft->version,
                    'submitted_at' => $draft->submitted_at?->toISOString(),
                    'published_at' => $draft->published_at?->toISOString(),
                    'published_by' => $draft->publisher ? [
                        'id' => $draft->publisher->id,
                        'name' => $draft->publisher->name,
                    ] : null,
                    'student' => [
                        'id' => $draft->user->id,
                        'name' => $draft->user->name,
                        'nim' => $draft->user->nim,
                    ],
                ],
                'evaluation' => $evaluation,
                'ready_to_publish' => $validation['ready_to_publish'],
                'checklist' => $validation['checklist'],
            ]);
        }

        return view('assessor.publications.show', [
            ...AppLayout::data($assessor),
            'submission' => $draft,
            'evaluation' => $evaluation,
            'validation' => $validation,
            'answerSnapshots' => $draft->answerSnapshots,
            'academicSnapshots' => $draft->academicSnapshots,
            'submittedAtLabel' => $this->formatTimestamp($draft->submitted_at),
            'publishedAtLabel' => $this->formatTimestamp($draft->published_at),
        ]);
    }

    public function publish(
        Request $request,
        AssessmentDraft $draft,
        PublishAssessmentResult $publishService,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('publish', $draft);

        $assessor = $request->user('web');

        try {
            $published = $publishService->publish($draft, $assessor);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 403);
            }

            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hasil analisis belum memenuhi syarat kelengkapan untuk dipublikasikan.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()
                ->route('assessor.publications.show', $draft)
                ->with('error', 'Hasil analisis belum memenuhi syarat kelengkapan untuk dipublikasikan.')
                ->withErrors($e->errors());
        } catch (DomainException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return redirect()
                ->route('assessor.publications.show', $draft)
                ->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Publikasi hasil analisis gagal diproses. Silakan coba kembali.',
                ], 500);
            }

            return redirect()
                ->route('assessor.publications.show', $draft)
                ->with('error', 'Publikasi hasil analisis gagal diproses. Silakan coba kembali.');
        }

        $successMessage = 'Hasil analisis karier untuk '.$published->user->name.' berhasil dipublikasikan.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $successMessage,
                'status' => $published->status,
                'published_at' => $published->published_at?->toISOString(),
                'published_at_label' => $this->formatTimestamp($published->published_at),
                'published_by' => $published->published_by,
                'publisher_name' => $published->publisher?->name,
            ]);
        }

        return redirect()
            ->route('assessor.publications.show', $published)
            ->with('status', $successMessage);
    }

    private function formatTimestamp(?CarbonInterface $timestamp): ?string
    {
        if (! $timestamp) {
            return null;
        }

        return $timestamp->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
    }
}
