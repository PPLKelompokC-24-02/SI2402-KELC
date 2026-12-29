<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssessmentDraft;
use App\Support\AppLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Web Controller read-only untuk halaman Monitoring Hasil Career Assessment Admin (US-10).
 */
class AssessmentResultController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAnyAdmin', AssessmentDraft::class);

        return view('admin.assessment.results.index', [
            ...AppLayout::data($request->user('web')),
        ]);
    }

    public function show(Request $request, string $result): View
    {
        Gate::authorize('viewAnyAdmin', AssessmentDraft::class);

        $submission = AssessmentDraft::query()
            ->publishedWithEvaluation()
            ->findOrFail($result);

        Gate::authorize('viewPublishedAdmin', $submission);

        return view('admin.assessment.results.show', [
            ...AppLayout::data($request->user('web')),
            'resultId' => (string) $submission->id,
        ]);
    }
}
