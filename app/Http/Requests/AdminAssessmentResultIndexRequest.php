<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class AdminAssessmentResultIndexRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'sort' => ['sometimes', 'nullable', Rule::in(['newest', 'oldest'])],
        ];
    }
}
