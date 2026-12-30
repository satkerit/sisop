<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['sometimes', 'nullable', 'string', 'max:200000'],
            'changelog' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'effective_date' => ['sometimes', 'nullable', 'date'],
            'review_due_date' => ['sometimes', 'nullable', 'date'],
            'file' => ['sometimes', 'nullable', 'file', 'mimes:pdf,docx', 'max:20480'],
            'remove_file' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Berkas harus berformat PDF atau DOCX.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ];
    }
}
