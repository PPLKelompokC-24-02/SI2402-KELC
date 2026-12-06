<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveStudentAcademicRecordRequest;
use App\Models\AssessmentDraft;
use App\Models\Course;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use App\Support\AppLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AcademicRecordController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', StudentAcademicRecord::class);

        $user = $request->user('web');
        $selectedSemester = $request->filled('semester') ? (int) $request->input('semester') : null;

        $allRecords = StudentAcademicRecord::query()
            ->with('course')
            ->where('user_id', $user->id)
            ->orderBy('semester')
            ->orderBy('course_code')
            ->orderBy('course_name')
            ->get();

        $availableSemesters = $allRecords->pluck('semester')->unique()->sort()->values();

        $filteredRecords = $selectedSemester
            ? $allRecords->where('semester', $selectedSemester)->values()
            : $allRecords;

        $recordsBySemester = $filteredRecords->groupBy('semester');

        $catalogCourses = Course::query()
            ->where('is_active', true)
            ->orderBy('semester')
            ->orderBy('code')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'sks', 'semester']);

        $isLocked = $this->hasLockedSubmission($user);
        $revisionDraft = AssessmentDraft::query()
            ->where('user_id', $user->id)
            ->where('status', AssessmentDraft::STATUS_REVISION_REQUIRED)
            ->latest('id')
            ->first();

        return view('academic.index', [
            ...AppLayout::data($user),
            'recordsBySemester' => $recordsBySemester,
            'availableSemesters' => $availableSemesters,
            'selectedSemester' => $selectedSemester,
            'totalCourses' => $allRecords->count(),
            'totalSemesters' => $availableSemesters->count(),
            'totalSks' => $allRecords->sum('sks'),
            'catalogCourses' => $catalogCourses,
            'gradeOptions' => StudentAcademicRecord::GRADE_OPTIONS,
            'isLocked' => $isLocked,
            'revisionDraft' => $revisionDraft,
        ]);
    }

    public function store(SaveStudentAcademicRecordRequest $request): RedirectResponse
    {
        Gate::authorize('create', StudentAcademicRecord::class);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('academic.index')
                ->with('error', 'Data akademik sedang dikunci karena pengajuan analisis karier sedang ditinjau atau sudah dipublikasi.');
        }

        $record = $user->academicRecords()->create($request->payload());

        return redirect()
            ->route('academic.index')
            ->with('status', 'Data akademik mata kuliah "'.$record->course_name.'" (Semester '.$record->semester.') berhasil disimpan.');
    }

    public function edit(Request $request, StudentAcademicRecord $academicRecord): View|RedirectResponse
    {
        Gate::authorize('update', $academicRecord);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('academic.index')
                ->with('error', 'Data akademik sedang dikunci karena pengajuan analisis karier sedang ditinjau atau sudah dipublikasi.');
        }

        $catalogCourses = Course::query()
            ->where(function ($query) use ($academicRecord) {
                $query->where('is_active', true);
                if ($academicRecord->course_id) {
                    $query->orWhere('id', $academicRecord->course_id);
                }
            })
            ->orderBy('semester')
            ->orderBy('code')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'sks', 'semester']);

        return view('academic.edit', [
            ...AppLayout::data($user),
            'record' => $academicRecord,
            'catalogCourses' => $catalogCourses,
            'gradeOptions' => StudentAcademicRecord::GRADE_OPTIONS,
        ]);
    }

    public function update(SaveStudentAcademicRecordRequest $request, StudentAcademicRecord $academicRecord): RedirectResponse
    {
        Gate::authorize('update', $academicRecord);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('academic.index')
                ->with('error', 'Data akademik sedang dikunci karena pengajuan analisis karier sedang ditinjau atau sudah dipublikasi.');
        }

        $academicRecord->update($request->payload());

        return redirect()
            ->route('academic.index')
            ->with('status', 'Data akademik mata kuliah "'.$academicRecord->course_name.'" (Semester '.$academicRecord->semester.') berhasil diperbarui.');
    }

    public function destroy(Request $request, StudentAcademicRecord $academicRecord): RedirectResponse
    {
        Gate::authorize('delete', $academicRecord);

        $user = $request->user('web');
        if ($this->hasLockedSubmission($user)) {
            return redirect()->route('academic.index')
                ->with('error', 'Data akademik sedang dikunci karena pengajuan analisis karier sedang ditinjau atau sudah dipublikasi.');
        }

        $courseName = $academicRecord->course_name;
        $semester = $academicRecord->semester;
        $academicRecord->delete();

        return redirect()
            ->route('academic.index')
            ->with('status', 'Data akademik mata kuliah "'.$courseName.'" (Semester '.$semester.') berhasil dihapus.');
    }

    private function hasLockedSubmission(User $user): bool
    {
        return AssessmentDraft::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['UNDER_REVIEW', 'PUBLISHED'])
            ->exists();
    }
}
