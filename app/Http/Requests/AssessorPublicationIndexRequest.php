<?php

namespace App\Http\Requests;

use App\Models\AssessmentDraft;
use Illuminate\Validation\Rule;

class AssessorPublicationIndexRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('publishAny', AssessmentDraft::class) ?? false;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::in(['under_review', 'published', 'all'])],
        ];
    }
}
