<?php

namespace App\Http\Requests\Assessor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $score = $this->input('score');
        $categoryId = $this->input('recommended_career_category_id');
        $professionId = $this->input('recommended_profession_id');
        $recommendation = $this->input('career_recommendation');

        $this->merge([
            'score' => ($score !== null && $score !== '') ? $score : null,
            'evaluation_notes' => is_string($this->input('evaluation_notes')) ? trim($this->input('evaluation_notes')) : $this->input('evaluation_notes'),
            'feedback' => is_string($this->input('feedback')) ? trim($this->input('feedback')) : $this->input('feedback'),
            'recommended_career_category_id' => ($categoryId !== null && $categoryId !== '') ? $categoryId : null,
            'recommended_profession_id' => ($professionId !== null && $professionId !== '') ? $professionId : null,
            'career_recommendation' => is_string($recommendation) ? trim($recommendation) : $recommendation,
        ]);
    }

    public function rules(): array
    {
        return [
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'evaluation_notes' => ['required', 'string', 'filled', 'max:5000'],
            'feedback' => ['required', 'string', 'filled', 'max:5000'],
            'recommended_career_category_id' => ['nullable', 'integer', 'exists:career_categories,id'],
            'recommended_profession_id' => ['nullable', 'integer', 'exists:professions,id'],
            'career_recommendation' => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasCategory = filled($this->input('recommended_career_category_id'));
            $hasProfession = filled($this->input('recommended_profession_id'));
            $hasText = filled($this->input('career_recommendation'));

            if (! $hasCategory && ! $hasProfession && ! $hasText) {
                $validator->errors()->add(
                    'career_recommendation',
                    'Rekomendasi bidang pekerjaan atau profesi karier wajib dipilih atau diisi.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'score.numeric' => 'Nilai penilaian harus berupa angka.',
            'score.min' => 'Nilai penilaian minimal 0.',
            'score.max' => 'Nilai penilaian maksimal 100.',
            'evaluation_notes.required' => 'Catatan evaluasi wajib diisi.',
            'evaluation_notes.filled' => 'Catatan evaluasi tidak boleh hanya berisi spasi kosong.',
            'feedback.required' => 'Feedback untuk mahasiswa wajib diisi.',
            'feedback.filled' => 'Feedback untuk mahasiswa tidak boleh hanya berisi spasi kosong.',
            'recommended_career_category_id.exists' => 'Bidang karier yang dipilih tidak valid.',
            'recommended_profession_id.exists' => 'Profesi yang dipilih tidak valid.',
        ];
    }
}
