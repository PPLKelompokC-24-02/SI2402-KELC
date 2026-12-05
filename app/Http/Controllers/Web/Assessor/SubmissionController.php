<?php

namespace App\Http\Controllers\Web\Assessor;

use App\Http\Controllers\Controller;
use App\Models\AssessmentDraft;
use App\Support\AppLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SubmissionController extends Controller
{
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
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'submission' => [
                    'id' => $draft->id,
                    'status' => $draft->status,
                    'version' => $draft->version,
                    'submitted_at' => $draft->submitted_at?->toISOString(),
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
            ]);
        }

        return view('assessor.submissions.show', [
            ...AppLayout::data($request->user('web')),
            'submission' => $draft,
            'answerSnapshots' => $draft->answerSnapshots,
            'academicSnapshots' => $draft->academicSnapshots,
        ]);
    }
}
