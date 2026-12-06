<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Validation\Rule;

class AdminCourseIndexRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', Course::class) ?? false;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'category' => ['nullable', 'integer', 'exists:career_categories,id'],
            'profession' => ['nullable', 'integer', 'exists:professions,id'],
        ];
    }
}
