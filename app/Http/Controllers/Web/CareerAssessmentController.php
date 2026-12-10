<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAssessmentAnswerRequest;
use App\Http\Resources\AssessmentResultResource;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentOption;
use App\Models\AssessmentQuestion;
use App\Models\User;
use App\Services\AssessmentSubmissionValidator;
use App\Services\SubmitAssessmentSubmission;
use App\Support\AppLayout;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CareerAssessmentController extends Controller
{
    public function index(Request $request, AssessmentSubmissionValidator $validator): View
    {
        Gate::authorize('viewAny', AssessmentDraft::class);

        $user = $request->user('web');
        $submission = $this->findLatestSubmission($user);
        $submission?->loadMissing(['assessor', 'publisher']);
        $validation = $validator->validate($user, $submission);
        $publishedEvaluation = $submission?->publishedEvaluation();
        if ($publishedEvaluation) {
            $publishedEvaluation->loadMissing(['recommendedCategory', 'recommendedProfession', 'assessor']);
        }

        return view('assessment.index', [
            ...AppLayout::data($user),
            'draft' => $submission,
            'publishedEvaluation' => $publishedEvaluation,
            'validation' => $validation,
            'isLocked' => $validation['is_locked'],
            'totalQuestions' => $validation['total_questions'],
            'categoryCount' => $validation['category_count'],
            'answeredCount' => $validation['valid_answer_count'],
            'progressPercent' => $validation['progress_percent'],
            'lastSavedLabel' => $this->formatLastSaved($submission?->last_saved_at),
            'submittedAtLabel' => $this->formatLastSaved($submission?->submitted_at),
            'publishedAtLabel' => $this->formatLastSaved($submission?->published_at),
            'academicCourseCount' => $validation['academic_course_count'],
            'academicSemesterCount' => $validation['academic_semester_count'],
            'academicTotalSks' => $validation['academic_total_sks'],
            'academicLastSavedLabel' => $validation['academic_last_updated_at']
                ? $this->formatLastSaved(Carbon::parse($validation['academic_last_updated_at']))
                : null,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        Gate::authorize('create', AssessmentDraft::class);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('assessment.index')
                ->with('error', 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');
        }

        $activeQuestions = $this->activeQuestions();
        if ($activeQuestions->isEmpty()) {
            return redirect()->route('assessment.index')
                ->with('error', 'Belum ada pertanyaan asesmen yang aktif saat ini.');
        }

        $this->findOrCreateActiveDraft($user);

        return redirect()->route('assessment.fill');
    }

    public function fill(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', AssessmentDraft::class);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('assessment.index')
                ->with('error', 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');
        }

        $questions = $this->activeQuestions();

        if ($questions->isEmpty()) {
            return view('assessment.fill', [
                ...AppLayout::data($user),
                'draft' => null,
                'questions' => collect(),
                'currentIndex' => 0,
                'currentQuestion' => null,
                'answersMap' => [],
                'answeredCount' => 0,
                'totalQuestions' => 0,
                'progressPercent' => 0,
                'questionsPayload' => [],
            ]);
        }

        $draft = $this->findOrCreateActiveDraft($user);

        return $this->renderFillView($request, $user, $draft, $questions);
    }

    public function showDraft(Request $request, AssessmentDraft $draft): View|JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $draft);

        $questions = $this->activeQuestions();
        $answersMap = $this->answersMapForActiveQuestions($draft, $questions);

        if ($request->wantsJson()) {
            $total = $questions->count();
            $answered = count($answersMap);

            return response()->json([
                'draft' => [
                    'id' => $draft->id,
                    'status' => $draft->status,
                    'last_question_id' => $draft->last_question_id,
                    'last_saved_at' => $draft->last_saved_at?->toISOString(),
                    'submitted_at' => $draft->submitted_at?->toISOString(),
                ],
                'answered_count' => $answered,
                'total_questions' => $total,
                'progress_percent' => $total > 0 ? (int) round(($answered / $total) * 100) : 0,
                'answers' => $answersMap,
            ]);
        }

        if ($draft->isLocked()) {
            return redirect()->route('assessment.index')
                ->with('error', 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');
        }

        return $this->renderFillView($request, $request->user('web'), $draft, $questions);
    }

    public function submit(Request $request, SubmitAssessmentSubmission $submitService): JsonResponse|RedirectResponse
    {
        Gate::authorize('viewAny', AssessmentDraft::class);

        $user = $request->user('web');

        try {
            $submission = $submitService->submit($user);
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()->route('assessment.index')
                ->with('error', 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.')
                ->withErrors($e->errors());
        } catch (DomainException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return redirect()->route('assessment.index')
                ->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan gagal dikirim. Silakan coba kembali.',
                ], 500);
            }

            return redirect()->route('assessment.index')
                ->with('error', 'Pengajuan gagal dikirim. Silakan coba kembali.');
        }

        $successMessage = 'Pengajuan berhasil dikirim. Career Assessment dan data akademik Anda sekarang sedang menunggu peninjauan Assessor.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $successMessage,
                'status' => $submission->status,
                'submitted_at' => $submission->submitted_at?->toISOString(),
                'submitted_at_label' => $this->formatLastSaved($submission->submitted_at),
            ]);
        }

        return redirect()->route('assessment.index')
            ->with('status', $successMessage);
    }

    public function result(Request $request, ?AssessmentDraft $draft = null): Response
    {
        Gate::authorize('viewAny', AssessmentDraft::class);

        if ($draft) {
            Gate::authorize('viewPublishedResult', $draft);
        }

        $user = $request->user();
        $isApi = $request->routeIs('api.student.assessment.result');
        $headers = ['Cache-Control' => 'no-store, private'];

        try {
            $submission = $draft ?? $user->assessmentDrafts()
                ->where('status', '!=', AssessmentDraft::STATUS_DRAFT)
                ->latest('id')
                ->first();
            $evaluation = $submission?->publishedEvaluation();

            if ($evaluation) {
                $evaluation->load(['recommendedCategory', 'recommendedProfession']);
                $submission->load([
                    'publisher',
                    'answerSnapshots' => fn ($query) => $query->where('version', $submission->version),
                    'academicSnapshots' => fn ($query) => $query
                        ->where('version', $submission->version)
                        ->orderBy('semester')
                        ->orderBy('course_code')
                        ->orderBy('course_name'),
                ]);
            }
        } catch (QueryException $exception) {
            report($exception);

            if ($isApi || $request->wantsJson()) {
                return response()->json(['message' => 'Status dan hasil analisis tidak dapat dimuat.'], 503, $headers);
            }

            return response()->view('assessment.result', [
                ...AppLayout::data($user),
                'loadFailed' => true,
            ], 503, $headers);
        }

        if ($isApi) {
            return (new AssessmentResultResource($submission, $evaluation))->response()->withHeaders($headers);
        }

        if ($request->wantsJson()) {
            return response()->json(
                (new AssessmentResultResource($submission, $evaluation))->resolve($request),
                headers: $headers,
            );
        }

        return response()->view('assessment.result', [
            ...AppLayout::data($user),
            'submission' => $submission,
            'evaluation' => $evaluation,
            'submittedAtLabel' => $this->formatLastSaved($submission?->submitted_at),
            'publishedAtLabel' => $evaluation ? $this->formatLastSaved($submission->published_at) : null,
            'publisherName' => $evaluation ? $submission->publisher?->name : null,
        ], 200, $headers);
    }

    public function upsertAnswer(SaveAssessmentAnswerRequest $request, AssessmentDraft $draft): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $draft);

        $validated = $request->validated();
        $questionId = (int) $validated['assessment_question_id'];
        $optionId = (int) $validated['assessment_option_id'];

        $this->saveValidatedAnswer($draft, $questionId, $optionId);

        $activeQuestions = $this->activeQuestions();
        $totalQuestions = $activeQuestions->count();
        $answeredCount = count($this->answersMapForActiveQuestions($draft, $activeQuestions));
        $progressPercent = $totalQuestions > 0 ? (int) round(($answeredCount / $totalQuestions) * 100) : 0;
        $draft->refresh();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Draft tersimpan',
                'status' => $draft->status,
                'last_saved_at' => $draft->last_saved_at?->toISOString(),
                'last_saved_label' => $this->formatLastSaved($draft->last_saved_at),
                'answered_count' => $answeredCount,
                'total_questions' => $totalQuestions,
                'progress_percent' => $progressPercent,
                'answer' => [
                    'assessment_question_id' => $questionId,
                    'assessment_option_id' => $optionId,
                ],
            ]);
        }

        return back()->with('status', 'Draft tersimpan');
    }

    public function saveDraft(Request $request, AssessmentDraft $draft): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $draft);

        $questions = $this->activeQuestions();
        $totalQuestions = $questions->count();
        $currentPosition = max(1, min($totalQuestions, (int) $request->input('question', 1)));
        $intent = (string) $request->input('intent', 'save');

        $batchAnswers = $request->input('answers');
        if (is_array($batchAnswers) && $batchAnswers !== []) {
            foreach ($batchAnswers as $entry) {
                if (is_array($entry) && isset($entry['assessment_question_id'], $entry['assessment_option_id'])) {
                    $this->saveValidatedAnswer(
                        $draft,
                        (int) $entry['assessment_question_id'],
                        (int) $entry['assessment_option_id']
                    );
                }
            }
        }

        if ($request->filled('assessment_question_id') && $request->filled('assessment_option_id')) {
            $questionId = (int) $request->input('assessment_question_id');
            $optionId = (int) $request->input('assessment_option_id');
            $this->saveValidatedAnswer($draft, $questionId, $optionId);
        } elseif (! is_array($batchAnswers) || $batchAnswers === []) {
            DB::transaction(function () use ($draft, $questions, $currentPosition, $intent) {
                $locked = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);
                abort_unless($locked->isEditableByStudent(), 403, 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');

                $targetPos = match ($intent) {
                    'prev' => max(1, $currentPosition - 1),
                    'next' => min(max(1, $questions->count()), $currentPosition + 1),
                    default => $currentPosition,
                };

                $targetQuestion = $questions->get($targetPos - 1);
                $locked->last_question_id = $targetQuestion?->id ?? $locked->last_question_id;
                $locked->last_saved_at = now();
                $locked->save();
            });
        }

        $draft->refresh();
        $answeredCount = count($this->answersMapForActiveQuestions($draft, $questions));
        $progressPercent = $totalQuestions > 0 ? (int) round(($answeredCount / $totalQuestions) * 100) : 0;

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.',
                'status' => $draft->status,
                'last_saved_at' => $draft->last_saved_at?->toISOString(),
                'last_saved_label' => $this->formatLastSaved($draft->last_saved_at),
                'answered_count' => $answeredCount,
                'total_questions' => $totalQuestions,
                'progress_percent' => $progressPercent,
            ]);
        }

        if ($intent === 'prev' && $totalQuestions > 0) {
            return redirect()->route('assessment.fill', ['question' => max(1, $currentPosition - 1)]);
        }

        if ($intent === 'next' && $totalQuestions > 0) {
            return redirect()->route('assessment.fill', ['question' => min($totalQuestions, $currentPosition + 1)]);
        }

        return redirect()->route('assessment.fill', ['question' => $currentPosition])
            ->with('status', 'Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.');
    }

    private function renderFillView(Request $request, User $user, AssessmentDraft $draft, Collection $questions): View
    {
        $totalQuestions = $questions->count();
        $answersMap = $this->answersMapForActiveQuestions($draft, $questions);
        $answeredCount = count($answersMap);
        $progressPercent = $totalQuestions > 0 ? (int) round(($answeredCount / $totalQuestions) * 100) : 0;

        $currentIndex = $this->resolveCurrentIndex($request, $draft, $questions);
        $currentQuestion = $questions->get($currentIndex);

        $questionsPayload = $questions->values()->map(fn (AssessmentQuestion $question, int $idx) => [
            'index' => $idx,
            'number' => $idx + 1,
            'id' => $question->id,
            'code' => $question->code,
            'statement' => $question->statement,
            'category' => $question->category?->name ?? 'Umum',
            'options' => $question->options->values()->map(fn (AssessmentOption $option) => [
                'id' => $option->id,
                'label' => $option->label,
                'value' => $option->value,
            ])->all(),
        ])->all();

        return view('assessment.fill', [
            ...AppLayout::data($user),
            'draft' => $draft,
            'questions' => $questions->values(),
            'currentIndex' => $currentIndex,
            'currentQuestion' => $currentQuestion,
            'answersMap' => $answersMap,
            'answeredCount' => $answeredCount,
            'totalQuestions' => $totalQuestions,
            'progressPercent' => $progressPercent,
            'lastSavedLabel' => $this->formatLastSaved($draft->last_saved_at),
            'questionsPayload' => $questionsPayload,
        ]);
    }

    private function formatLastSaved(?CarbonInterface $timestamp): ?string
    {
        if (! $timestamp) {
            return null;
        }

        return $timestamp->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
    }

    private function resolveCurrentIndex(Request $request, AssessmentDraft $draft, Collection $questions): int
    {
        $total = $questions->count();
        if ($total === 0) {
            return 0;
        }

        if ($request->filled('question') && is_numeric($request->query('question'))) {
            $requested = (int) $request->query('question');

            return max(0, min($total - 1, $requested - 1));
        }

        if ($draft->last_question_id) {
            $foundIndex = $questions->values()->search(fn (AssessmentQuestion $q) => $q->id === $draft->last_question_id);
            if ($foundIndex !== false) {
                return (int) $foundIndex;
            }
        }

        return 0;
    }

    private function activeQuestions(): Collection
    {
        return AssessmentQuestion::with(['category', 'options'])
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();
    }

    private function findLatestSubmission(User $user): ?AssessmentDraft
    {
        return AssessmentDraft::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();
    }

    private function hasLockedSubmission(User $user): bool
    {
        return AssessmentDraft::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [AssessmentDraft::STATUS_UNDER_REVIEW, AssessmentDraft::STATUS_PUBLISHED])
            ->exists();
    }

    private function findOrCreateActiveDraft(User $user): AssessmentDraft
    {
        return DB::transaction(function () use ($user) {
            $existing = AssessmentDraft::where('user_id', $user->id)
                ->whereIn('status', [AssessmentDraft::STATUS_DRAFT, AssessmentDraft::STATUS_REVISION_REQUIRED])
                ->orderByDesc('id')
                ->first();

            if ($existing) {
                return $existing;
            }

            return AssessmentDraft::create([
                'user_id' => $user->id,
                'status' => AssessmentDraft::STATUS_DRAFT,
            ]);
        });
    }

    /**
     * @return array<int, int> Map of assessment_question_id => assessment_option_id
     */
    private function answersMapForActiveQuestions(AssessmentDraft $draft, Collection $activeQuestions): array
    {
        if ($activeQuestions->isEmpty()) {
            return [];
        }

        $activeIds = $activeQuestions->pluck('id')->all();

        return $draft->answers()
            ->whereIn('assessment_question_id', $activeIds)
            ->pluck('assessment_option_id', 'assessment_question_id')
            ->map(fn ($optionId) => (int) $optionId)
            ->all();
    }

    private function saveValidatedAnswer(AssessmentDraft $draft, int $questionId, int $optionId): AssessmentAnswer
    {
        $question = AssessmentQuestion::whereKey($questionId)
            ->where('is_active', true)
            ->first();

        if (! $question) {
            throw ValidationException::withMessages([
                'assessment_question_id' => 'Pertanyaan asesmen tidak ditemukan atau sudah tidak aktif.',
            ]);
        }

        $option = AssessmentOption::whereKey($optionId)
            ->where('assessment_question_id', $question->id)
            ->first();

        if (! $option) {
            throw ValidationException::withMessages([
                'assessment_option_id' => 'Pilihan jawaban tidak valid untuk pertanyaan yang dipilih.',
            ]);
        }

        return DB::transaction(function () use ($draft, $question, $option) {
            $lockedDraft = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            abort_unless($lockedDraft->isEditableByStudent(), 403, 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');

            $answer = AssessmentAnswer::updateOrCreate(
                [
                    'assessment_draft_id' => $lockedDraft->id,
                    'assessment_question_id' => $question->id,
                ],
                [
                    'assessment_option_id' => $option->id,
                ]
            );

            $lockedDraft->last_question_id = $question->id;
            $lockedDraft->last_saved_at = now();
            $lockedDraft->save();

            return $answer;
        });
    }
}
