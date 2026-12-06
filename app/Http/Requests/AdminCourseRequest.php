<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course
            ? ($this->user()?->can('update', $course) ?? false)
            : ($this->user()?->can('create', Course::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('code'))) {
            $merge['code'] = strtoupper(trim($this->input('code')));
        }

        if (is_string($this->input('name'))) {
            $merge['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('description'))) {
            $merge['description'] = trim($this->input('description'));
        }

        if ($this->has('is_active')) {
            $merge['is_active'] = $this->boolean('is_active');
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $course = $this->route('course');
        $courseId = $course instanceof Course ? $course->id : null;
        $allowedExistingProfessionIds = $course instanceof Course
            ? $course->professions()->pluck('professions.id')->all()
            : [];

        return [
            'code' => ['required', 'string', 'filled', 'max:50', Rule::unique('courses', 'code')->ignore($courseId)],
            'name' => ['required', 'string', 'filled', 'max:150'],
            'sks' => ['required', 'integer', 'min:1', 'max:6'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:8'],
            'description' => ['nullable', 'string', 'max:5000'],
            'career_category_id' => ['nullable', 'integer', 'exists:career_categories,id'],
            'profession_ids' => ['nullable', 'array'],
            'profession_ids.*' => [
                'integer',
                Rule::exists('professions', 'id')->where(function ($query) use ($allowedExistingProfessionIds) {
                    $query->where('is_active', true);
                    if (! empty($allowedExistingProfessionIds)) {
                        $query->orWhereIn('id', $allowedExistingProfessionIds);
                    }
                }),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'filled' => ':attribute tidak boleh hanya berisi spasi kosong.',
            'code.required' => 'Kode mata kuliah wajib diisi.',
            'code.unique' => 'Kode mata kuliah sudah digunakan. Silakan gunakan kode lain.',
            'name.required' => 'Nama mata kuliah wajib diisi.',
            'sks.required' => 'Bobot SKS wajib diisi.',
            'sks.integer' => 'Bobot SKS harus berupa angka.',
            'sks.min' => 'Bobot SKS minimal 1 SKS.',
            'sks.max' => 'Bobot SKS maksimal 6 SKS.',
            'semester.integer' => 'Semester harus berupa angka.',
            'semester.min' => 'Semester minimal semester 1.',
            'semester.max' => 'Semester maksimal semester 8.',
            'career_category_id.exists' => 'Bidang karier yang dipilih tidak valid.',
            'profession_ids.*.exists' => 'Profesi yang dipilih tidak valid atau sudah nonaktif.',
            'boolean' => 'Format status aktif tidak valid.',
        ];
    }
}
