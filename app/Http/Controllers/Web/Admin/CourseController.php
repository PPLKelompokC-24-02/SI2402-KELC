<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminCourseIndexRequest;
use App\Http\Requests\AdminCourseRequest;
use App\Models\CareerCategory;
use App\Models\Course;
use App\Models\Profession;
use App\Support\AppLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function index(AdminCourseIndexRequest $request): View
    {
        Gate::authorize('manage', Course::class);

        $courses = Course::query()
            ->with(['careerCategory', 'professions'])
            ->when($request->filled('keyword'), function ($query) use ($request) {
                $keyword = '%' . $request->validated('keyword') . '%';
                $query->where(function ($subQuery) use ($keyword) {
                    $subQuery->whereLike('name', $keyword)
                        ->orWhereLike('code', $keyword);
                });
            })
            ->when($request->input('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($request->filled('category'), fn ($query) => $query->where('career_category_id', $request->validated('category')))
            ->when($request->filled('profession'), fn ($query) => $query->whereHas('professions', fn ($q) => $q->where('professions.id', $request->validated('profession'))))
            ->orderBy('code')
            ->paginate($request->integer('per_page', 10))
            ->withQueryString();

        $categories = CareerCategory::orderBy('name')->get();
        $professions = Profession::where('is_active', true)
            ->orWhereHas('courses')
            ->orderBy('name')
            ->get();

        return $this->page($request, 'admin.courses.index', compact('courses', 'categories', 'professions'));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Course::class);

        return $this->editor($request, new Course(['is_active' => true]));
    }

    public function store(AdminCourseRequest $request): RedirectResponse
    {
        Gate::authorize('create', Course::class);

        $course = Course::create($request->safe()->except('profession_ids'));
        $course->professions()->sync($request->validated('profession_ids', []));

        return redirect()->route('admin.courses.index')
            ->with('status', 'Mata kuliah ' . $course->name . ' berhasil ditambahkan.');
    }

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('view', $course);

        $course->load(['careerCategory', 'professions']);

        return $this->page($request, 'admin.courses.show', compact('course'));
    }

    public function edit(Request $request, Course $course): View
    {
        Gate::authorize('update', $course);

        return $this->editor($request, $course);
    }

    public function update(AdminCourseRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $course->update($request->safe()->except('profession_ids'));
        $course->professions()->sync($request->validated('profession_ids', []));

        return redirect()->route('admin.courses.index')
            ->with('status', 'Mata kuliah ' . $course->name . ' berhasil diperbarui.');
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('delete', $course);

        // Jika aksi eksplisit adalah menonaktifkan
        if ($request->input('action') === 'deactivate') {
            $course->update(['is_active' => false]);

            return redirect()->route('admin.courses.index')
                ->with('status', 'Mata kuliah ' . $course->name . ' berhasil dinonaktifkan.');
        }

        // Perlindungan integritas: periksa apakah mata kuliah terikat pada data akademik
        if ($course->isReferencedInAcademics()) {
            return redirect()->route('admin.courses.index')
                ->with('error', 'Mata kuliah tidak dapat dihapus karena telah direferensikan dalam riwayat data akademik mahasiswa. Silakan nonaktifkan mata kuliah ini.');
        }

        $courseName = $course->name;
        $course->professions()->detach();
        $course->delete();

        return redirect()->route('admin.courses.index')
            ->with('status', 'Mata kuliah ' . $courseName . ' berhasil dihapus.');
    }

    public function toggleStatus(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $course->update(['is_active' => ! $course->is_active]);
        $message = $course->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('admin.courses.index')
            ->with('status', 'Status mata kuliah ' . $course->name . ' berhasil ' . $message . '.');
    }

    private function editor(Request $request, Course $course): View
    {
        $course->loadMissing('professions');
        $categories = CareerCategory::orderBy('name')->get();

        $existingProfessionIds = $course->exists ? $course->professions->pluck('id')->all() : [];

        $professions = Profession::query()
            ->where(function ($query) use ($existingProfessionIds) {
                $query->where('is_active', true);
                if (! empty($existingProfessionIds)) {
                    $query->orWhereIn('id', $existingProfessionIds);
                }
            })
            ->with('careerCategory')
            ->orderBy('name')
            ->get();

        return $this->page($request, 'admin.courses.form', compact('course', 'categories', 'professions'));
    }

    private function page(Request $request, string $view, array $data): View
    {
        return view($view, [...AppLayout::data($request->user('web')), ...$data]);
    }
}
