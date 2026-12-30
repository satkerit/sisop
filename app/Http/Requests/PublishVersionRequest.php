<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishVersionRequest extends FormRequest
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
            'effective_date' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
