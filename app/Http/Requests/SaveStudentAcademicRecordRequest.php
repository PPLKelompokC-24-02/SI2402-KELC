<?php

namespace App\Http\Requests;

use App\Models\Course;
use App\Models\StudentAcademicRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveStudentAcademicRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('academicRecord');

        return $record instanceof StudentAcademicRecord
            ? ($this->user('web')?->can('update', $record) ?? false)
            : ($this->user('web')?->can('create', StudentAcademicRecord::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $entryMode = $this->input('entry_mode');
        $courseId = $this->filled('course_id') ? $this->input('course_id') : null;

        if ($entryMode === 'manual') {
            $courseId = null;
        }

        $this->merge([
            'course_id' => $courseId,
            'academic_term' => is_string($this->input('academic_term')) ? trim($this->input('academic_term')) : $this->input('academic_term'),
            'course_code' => is_string($this->input('course_code')) ? strtoupper(trim($this->input('course_code'))) : $this->input('course_code'),
            'course_name' => is_string($this->input('course_name')) ? trim($this->input('course_name')) : $this->input('course_name'),
            'grade' => is_string($this->input('grade')) ? strtoupper(trim($this->input('grade'))) : $this->input('grade'),
            'notes' => is_string($this->input('notes')) ? trim($this->input('notes')) : $this->input('notes'),
        ]);
    }

    public function rules(): array
    {
        $record = $this->route('academicRecord');
        $existingCourseId = $record instanceof StudentAcademicRecord ? $record->course_id : null;

        return [
            'entry_mode' => ['nullable', Rule::in(['catalog', 'manual'])],
            'semester' => ['required', 'integer', 'min:1', 'max:14'],
            'academic_term' => ['nullable', 'string', 'max:60'],
            'course_id' => [
                'nullable',
                'integer',
                Rule::exists('courses', 'id')->where(function ($query) use ($existingCourseId) {
                    $query->where('is_active', true);
                    if ($existingCourseId) {
                        $query->orWhere('id', $existingCourseId);
                    }
                }),
            ],
            'course_code' => ['nullable', 'string', 'max:50'],
            'course_name' => ['required_without:course_id', 'nullable', 'string', 'max:150'],
            'sks' => ['required_without:course_id', 'nullable', 'integer', 'min:1', 'max:6'],
            'grade' => ['required', 'string', Rule::in(StudentAcademicRecord::ALLOWED_GRADES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user('web');
            if (! $user) {
                return;
            }

            $record = $this->route('academicRecord');
            $ignoreId = $record instanceof StudentAcademicRecord ? $record->id : null;
            $semester = (int) $this->input('semester');
            $courseId = $this->filled('course_id') ? (int) $this->input('course_id') : null;

            if ($courseId !== null) {
                $exists = StudentAcademicRecord::query()
                    ->where('user_id', $user->id)
                    ->where('semester', $semester)
                    ->where('course_id', $courseId)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('course_id', 'Mata kuliah ini sudah tercatat pada Semester '.$semester.'.');
                }

                return;
            }

            $normalizedName = mb_strtolower((string) $this->input('course_name'));
            if ($normalizedName !== '') {
                $duplicateManual = StudentAcademicRecord::query()
                    ->where('user_id', $user->id)
                    ->where('semester', $semester)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                    ->get(['id', 'course_name'])
                    ->contains(fn (StudentAcademicRecord $item) => mb_strtolower($item->course_name) === $normalizedName);

                if ($duplicateManual) {
                    $validator->errors()->add('course_name', 'Mata kuliah dengan nama yang sama sudah tercatat pada Semester '.$semester.'.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'semester.required' => 'Semester wajib dipilih.',
            'semester.integer' => 'Semester harus berupa angka.',
            'semester.min' => 'Semester minimal Semester 1.',
            'semester.max' => 'Semester maksimal Semester 14.',
            'academic_term.max' => 'Periode akademik maksimal 60 karakter.',
            'course_id.exists' => 'Mata kuliah katalog yang dipilih tidak valid atau sudah nonaktif.',
            'course_code.max' => 'Kode mata kuliah maksimal 50 karakter.',
            'course_name.required_without' => 'Nama mata kuliah wajib diisi jika tidak memilih dari katalog.',
            'course_name.max' => 'Nama mata kuliah maksimal 150 karakter.',
            'sks.required_without' => 'Jumlah SKS wajib diisi jika tidak memilih dari katalog.',
            'sks.integer' => 'Jumlah SKS harus berupa angka.',
            'sks.min' => 'Jumlah SKS minimal 1.',
            'sks.max' => 'Jumlah SKS maksimal 6.',
            'grade.required' => 'Nilai KHS wajib dipilih.',
            'grade.in' => 'Nilai KHS harus salah satu dari: '.implode(', ', StudentAcademicRecord::ALLOWED_GRADES).'.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();
        $courseId = isset($data['course_id']) && $data['course_id'] !== null ? (int) $data['course_id'] : null;

        if ($courseId !== null) {
            $course = Course::findOrFail($courseId);
            $courseCode = $course->code;
            $courseName = $course->name;
            $sks = $course->sks;
        } else {
            $courseCode = ($data['course_code'] ?? '') !== '' ? $data['course_code'] : null;
            $courseName = (string) $data['course_name'];
            $sks = (int) $data['sks'];
        }

        return [
            'course_id' => $courseId,
            'semester' => (int) $data['semester'],
            'academic_term' => ($data['academic_term'] ?? '') !== '' ? $data['academic_term'] : null,
            'course_code' => $courseCode,
            'course_name' => $courseName,
            'sks' => $sks,
            'grade' => (string) $data['grade'],
            'notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
        ];
    }
}
