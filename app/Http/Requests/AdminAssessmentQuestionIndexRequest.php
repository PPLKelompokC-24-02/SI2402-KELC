<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class AdminAssessmentQuestionIndexRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'assessment_category_id' => ['sometimes', 'required', 'integer', 'exists:assessment_categories,id'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'sort' => ['sometimes', Rule::in(['recent'])],
        ];
    }
}
