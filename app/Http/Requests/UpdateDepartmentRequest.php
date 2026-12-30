<?php

namespace App\Http\Requests;

use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('name')) {
            $data['name'] = trim((string) $this->input('name'));
        }

        if ($this->has('code')) {
            $data['code'] = strtoupper(trim((string) $this->input('code')));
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
        /** @var Department $department */
        $department = $this->route('department');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department->id)],
            'code' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('departments', 'code')->ignore($department->id)],
        ];
    }
}
