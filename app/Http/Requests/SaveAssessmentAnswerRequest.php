<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveAssessmentAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assessment_question_id' => ['required', 'integer', 'min:1'],
            'assessment_option_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'assessment_question_id.required' => 'Pertanyaan asesmen wajib dipilih.',
            'assessment_question_id.integer' => 'Identitas pertanyaan tidak valid.',
            'assessment_option_id.required' => 'Pilihan jawaban wajib dipilih.',
            'assessment_option_id.integer' => 'Pilihan jawaban tidak valid.',
        ];
    }
}
