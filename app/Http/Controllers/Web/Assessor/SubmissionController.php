<?php

namespace App\Http\Controllers\Web\Assessor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessor\RequestRevisionRequest;
use App\Http\Requests\Assessor\StoreEvaluationRequest;
use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use App\Models\CareerCategory;
use App\Models\Profession;
use App\Support\AppLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderList(
            $request,
            'Pengajuan Assessment Mahasiswa',
            'Daftar pengajuan Career Assessment dan data akademik mahasiswa yang ditugaskan kepada Anda.'
        );
    }

    public function reviews(Request $request): View
    {
        return $this->renderList(
            $request,
            'Review Assessment & Data Akademik',
            'Tinjau snapshot jawaban Career Assessment dan data akademik/KHS mahasiswa berdasarkan versi pengajuan.',
            AssessmentDraft::STATUS_UNDER_REVIEW
        );
    }

    public function evaluations(Request $request): View
    {
        return $this->renderList(
            $request,
            'Evaluasi & Rekomendasi Karier',
            'Kelola catatan evaluasi, nilai penilaian, feedback, rekomendasi karier, serta permintaan revisi.'
        );
    }

    public function show(Request $request, AssessmentDraft $draft): View|JsonResponse
    {
        Gate::authorize('view', $draft);

        $draft->load([
            'user',
            'assessor',
            'answerSnapshots' => fn ($q) => $q
                ->where('version', $draft->version)
                ->orderBy('question_code')
                ->orderBy('id'),
            'academicSnapshots' => fn ($q) => $q
                ->where('version', $draft->version)
                ->orderBy('semester')
                ->orderBy('course_code')
                ->orderBy('course_name'),
            'evaluations.recommendedCategory',
            'evaluations.recommendedProfession',
        ]);

        $currentEvaluation = $draft->currentEvaluation();

        if ($request->wantsJson()) {
            return response()->json([
                'submission' => [
                    'id' => $draft->id,
                    'status' => $draft->status,
                    'status_label' => $draft->statusLabel(),
                    'version' => $draft->version,
                    'submitted_at' => $draft->submitted_at?->toISOString(),
                    'score_status' => $draft->scoreStatusLabel(),
                    'score' => $currentEvaluation?->score,
                    'student' => [
                        'id' => $draft->user->id,
                        'name' => $draft->user->name,
                        'nim' => $draft->user->nim,
                    ],
                    'answer_snapshots_count' => $draft->answerSnapshots->count(),
                    'academic_snapshots_count' => $draft->academicSnapshots->count(),
                ],
                'answers' => $draft->answerSnapshots,
                'academics' => $draft->academicSnapshots,
                'evaluation' => $currentEvaluation,
            ]);
        }

        $categories = CareerCategory::query()->orderBy('name')->get();
        $professions = Profession::query()
            ->where('is_active', true)
            ->where('publication_status', 'published')
            ->orderBy('name')
            ->get();

        return view('assessor.submissions.show', [
            ...AppLayout::data($request->user('web')),
            'submission' => $draft,
            'answerSnapshots' => $draft->answerSnapshots,
            'academicSnapshots' => $draft->academicSnapshots,
            'currentEvaluation' => $currentEvaluation,
            'scoreStatus' => $draft->scoreStatusLabel(),
            'savedScore' => $draft->formattedScore(),
            'categories' => $categories,
            'professions' => $professions,
        ]);
    }

    public function saveEvaluation(StoreEvaluationRequest $request, AssessmentDraft $draft): RedirectResponse
    {
        Gate::authorize('evaluate', $draft);

        $assessor = $request->user('web');
        $validated = $request->validated();

        DB::transaction(function () use ($assessor, $draft, $validated): void {
            $lockedDraft = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);

            AssessmentEvaluation::updateOrCreate(
                [
                    'assessment_draft_id' => $lockedDraft->id,
                    'submission_version' => (int) $lockedDraft->version,
                ],
                [
                    'assessor_id' => $assessor->id,
                    'score' => $validated['score'],
                    'evaluation_notes' => $validated['evaluation_notes'],
                    'feedback' => $validated['feedback'],
                    'recommended_career_category_id' => $validated['recommended_career_category_id'],
                    'recommended_profession_id' => $validated['recommended_profession_id'],
                    'career_recommendation' => $validated['career_recommendation'],
                    'evaluated_at' => now(),
                ]
            );
        });

        return redirect()
            ->route('assessor.submissions.show', $draft)
            ->with('status', 'Evaluasi, feedback, dan rekomendasi karier berhasil disimpan.');
    }

    public function requestRevision(RequestRevisionRequest $request, AssessmentDraft $draft): RedirectResponse
    {
        Gate::authorize('requestRevision', $draft);

        $revisionNotes = $request->validated('revision_notes');

        DB::transaction(function () use ($draft, $revisionNotes): void {
            $lockedDraft = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);

            $lockedDraft->forceFill([
                'status' => AssessmentDraft::STATUS_REVISION_REQUIRED,
                'revision_notes' => $revisionNotes,
            ])->save();

            $evaluation = $lockedDraft->evaluations()
                ->where('submission_version', (int) $lockedDraft->version)
                ->first();

            if ($evaluation) {
                $evaluation->update(['revision_notes' => $revisionNotes]);
            }
        });

        return redirect()
            ->route('assessor.submissions.show', $draft)
            ->with('status', 'Permintaan revisi berhasil dikirim dan status pengajuan berubah menjadi Revision Required.');
    }

    private function renderList(
        Request $request,
        string $pageTitle,
        string $pageSubtitle,
        ?string $defaultStatus = null
    ): View {
        Gate::authorize('viewAnyAssessor', AssessmentDraft::class);

        $assessor = $request->user('web');
        $statusFilter = $request->query('status', $defaultStatus ?? 'all');
        $gradeFilter = $request->query('grade', 'all');
        $searchQuery = trim((string) $request->query('q', ''));

        $baseQuery = $assessor->assignedSubmissions()
            ->where('status', '!=', AssessmentDraft::STATUS_DRAFT);

        $allAssigned = (clone $baseQuery)->with('evaluations')->get();
        $summary = [
            'total' => $allAssigned->count(),
            'under_review' => $allAssigned->where('status', AssessmentDraft::STATUS_UNDER_REVIEW)->count(),
            'revision_required' => $allAssigned->where('status', AssessmentDraft::STATUS_REVISION_REQUIRED)->count(),
            'ungraded' => $allAssigned->filter(
                fn (AssessmentDraft $item) => $item->scoreStatusLabel() === AssessmentEvaluation::STATUS_UNGRADED
            )->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['user', 'evaluations.recommendedCategory', 'evaluations.recommendedProfession'])
            ->latest('submitted_at')
            ->latest('id');

        $allowedStatuses = [
            AssessmentDraft::STATUS_UNDER_REVIEW,
            AssessmentDraft::STATUS_REVISION_REQUIRED,
            AssessmentDraft::STATUS_PUBLISHED,
        ];

        if ($statusFilter !== 'all' && in_array($statusFilter, $allowedStatuses, true)) {
            $query->where('status', $statusFilter);
        }

        if ($searchQuery !== '') {
            $query->whereHas('user', function ($userQuery) use ($searchQuery): void {
                $userQuery->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('email', 'like', "%{$searchQuery}%")
                    ->orWhere('nim', 'like', "%{$searchQuery}%");
            });
        }

        $submissions = $query->get();

        if ($gradeFilter === 'ungraded') {
            $submissions = $submissions->filter(
                fn (AssessmentDraft $item) => $item->scoreStatusLabel() === AssessmentEvaluation::STATUS_UNGRADED
            )->values();
        } elseif ($gradeFilter === 'graded') {
            $submissions = $submissions->filter(
                fn (AssessmentDraft $item) => $item->scoreStatusLabel() === AssessmentEvaluation::STATUS_GRADED
            )->values();
        }

        return view('assessor.submissions.index', [
            ...AppLayout::data($assessor),
            'pageTitle' => $pageTitle,
            'pageSubtitle' => $pageSubtitle,
            'submissions' => $submissions,
            'summary' => $summary,
            'currentStatus' => $statusFilter,
            'currentGrade' => $gradeFilter,
            'searchQuery' => $searchQuery,
        ]);
    }
}
