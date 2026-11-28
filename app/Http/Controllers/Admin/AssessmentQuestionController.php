<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminAssessmentQuestionIndexRequest;
use App\Http\Requests\AdminAssessmentQuestionRequest;
use App\Http\Resources\AssessmentQuestionResource;
use App\Models\AssessmentCategory;
use App\Models\AssessmentQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssessmentQuestionController extends Controller
{
    public function index(AdminAssessmentQuestionIndexRequest $request): AnonymousResourceCollection
    {
        $questions = AssessmentQuestion::with('category')->withCount('options')
            ->when($request->filled('keyword'), function (Builder $query) use ($request) {
                $keyword = '%'.$request->validated('keyword').'%';

                $query->where(fn (Builder $match) => $match->whereLike('code', $keyword)->orWhereLike('statement', $keyword));
            })
            ->when($request->filled('assessment_category_id'), fn (Builder $query) => $query->where('assessment_category_id', $request->validated('assessment_category_id')))
            ->when($request->validated('status') === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($request->validated('status') === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($request->validated('sort') === 'recent', fn (Builder $query) => $query->orderByDesc('updated_at')->orderByDesc('id'))
            ->orderBy('code')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        return AssessmentQuestionResource::collection($questions)->additional([
            'message' => $questions->total() ? 'Daftar soal assessment.' : 'Tidak ada soal assessment yang ditemukan.',
        ]);
    }

    public function store(AdminAssessmentQuestionRequest $request): JsonResponse
    {
        $question = DB::transaction(fn () => $this->saveQuestion(new AssessmentQuestion, $request));

        return response()->json([
            'message' => 'Soal assessment berhasil ditambahkan.',
            'data' => new AssessmentQuestionResource($question),
        ], 201);
    }

    public function show(string $question): AssessmentQuestionResource
    {
        $model = AssessmentQuestion::with(['category', 'options'])->findOrFail($question);

        return (new AssessmentQuestionResource($model))->additional(['message' => 'Detail soal assessment.']);
    }

    public function update(AdminAssessmentQuestionRequest $request, string $question): AssessmentQuestionResource
    {
        $model = DB::transaction(function () use ($request, $question) {
            $model = AssessmentQuestion::query()->lockForUpdate()->findOrFail($question);

            return $this->saveQuestion($model, $request);
        });

        return (new AssessmentQuestionResource($model))->additional(['message' => 'Soal assessment berhasil diperbarui.']);
    }

    public function destroy(string $question): AssessmentQuestionResource
    {
        $model = AssessmentQuestion::findOrFail($question);
        $model->update(['is_active' => false]);

        return (new AssessmentQuestionResource($model->load(['category', 'options'])))->additional([
            'message' => 'Soal assessment berhasil dinonaktifkan.',
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'message' => 'Daftar kategori assessment.',
            'data' => AssessmentCategory::orderBy('code')->get(['id', 'code', 'name', 'description']),
        ]);
    }

    private function saveQuestion(AssessmentQuestion $question, AdminAssessmentQuestionRequest $request): AssessmentQuestion
    {
        try {
            $question->fill($request->safe()->except('options'))->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Kode soal sudah digunakan.']);
        }

        // Keep the identity of each Likert option stable when its label changes.
        $optionsChanged = false;
        foreach ($request->validated('options', []) as $option) {
            $savedOption = $question->options()->updateOrCreate(['value' => $option['value']], ['label' => $option['label']]);
            $optionsChanged = $optionsChanged || $savedOption->wasChanged('label');
        }
        if ($optionsChanged && ! $question->wasChanged()) {
            $question->touch();
        }

        return $question->load(['category', 'options']);
    }
}
