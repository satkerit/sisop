<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('sop_code')) {
            $data['sop_code'] = strtoupper(trim((string) $this->input('sop_code')));
        }

        if ($this->has('title')) {
            $data['title'] = trim((string) $this->input('title'));
        }

        if ($data !== []) {
            $this->merge($data);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sop_code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/', 'unique:sops,sop_code'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:sop_categories,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'requires_acknowledgement' => ['sometimes', 'boolean'],
            'content' => ['nullable', 'string', 'max:200000'],
            'changelog' => ['nullable', 'string', 'max:2000'],
            'effective_date' => ['nullable', 'date'],
            'review_due_date' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx', 'max:20480'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sop_code.regex' => 'Format kode SOP tidak valid. Gunakan huruf kapital, angka, dan tanda hubung (contoh: SOP-IT-001).',
            'file.mimes' => 'Berkas harus berformat PDF atau DOCX.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ];
    }
}
