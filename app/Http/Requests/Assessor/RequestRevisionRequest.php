<?php

namespace App\Http\Requests\Assessor;

use Illuminate\Foundation\Http\FormRequest;

class RequestRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('revision_notes'))) {
            $this->merge([
                'revision_notes' => trim($this->input('revision_notes')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'revision_notes' => ['required', 'string', 'filled', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'revision_notes.required' => 'Catatan atau alasan permintaan revisi wajib diisi.',
            'revision_notes.filled' => 'Catatan revisi tidak boleh hanya berisi spasi kosong.',
            'revision_notes.max' => 'Catatan revisi maksimal :max karakter.',
        ];
    }
}
