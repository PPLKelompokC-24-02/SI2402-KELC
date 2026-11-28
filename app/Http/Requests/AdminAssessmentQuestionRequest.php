<?php

namespace App\Http\Requests;

use App\Models\AssessmentQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminAssessmentQuestionRequest extends FormRequest
{
    public function rules(): array
    {
        $questionId = $this->route('question');
        $code = Rule::unique(AssessmentQuestion::class, 'code');
        if ($questionId !== null) {
            $code->ignoreModel(AssessmentQuestion::findOrFail($questionId));
        }

        $presence = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'code' => [...$presence, 'string', 'max:50', $code],
            'statement' => [...$presence, 'string', 'max:10000'],
            'assessment_category_id' => [...$presence, 'integer:strict', 'exists:assessment_categories,id'],
            'options' => [...$presence, 'array', 'list', 'size:5'],
            'options.*' => ['required', 'array:value,label'],
            'options.*.value' => ['required', 'integer:strict', 'between:1,5', 'distinct'],
            'options.*.label' => ['required', 'string', 'max:150'],
            'is_active' => $this->isMethod('PUT') ? ['required', 'boolean:strict'] : ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode soal wajib diisi.',
            'code.unique' => 'Kode soal sudah digunakan.',
            'statement.required' => 'Pernyataan soal wajib diisi.',
            'assessment_category_id.required' => 'Kategori assessment wajib dipilih.',
            'assessment_category_id.exists' => 'Kategori assessment tidak ditemukan.',
            'options.required' => 'Pilihan jawaban wajib diisi.',
            'options.size' => 'Soal wajib memiliki tepat lima pilihan jawaban.',
            'options.*.value.required' => 'Nilai pilihan jawaban wajib diisi.',
            'options.*.value.integer' => 'Nilai pilihan jawaban harus berupa bilangan bulat.',
            'options.*.value.between' => 'Nilai pilihan jawaban harus berada dalam rentang 1–5.',
            'options.*.value.distinct' => 'Setiap nilai pilihan jawaban harus unik.',
            'options.*.label.required' => 'Label pilihan jawaban wajib diisi.',
            'is_active.required' => 'Status soal wajib diisi.',
            'is_active.boolean' => 'Status soal harus berupa boolean.',
        ];
    }
}
