<?php

namespace App\Http\Requests;

use App\Models\SopCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var SopCategory $category */
        $category = $this->route('category');

        return [
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:sop_categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'slug' => ['sometimes', 'required', 'string', 'max:120', 'alpha_dash', Rule::unique('sop_categories', 'slug')->ignore($category->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Tolak induk yang merupakan diri sendiri atau keturunan kategori.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $parentId = $this->input('parent_id');

                if ($parentId === null || $validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var SopCategory $category */
                $category = $this->route('category');
                $seen = [];
                $cursor = SopCategory::query()->find((int) $parentId);

                while ($cursor !== null) {
                    if ($cursor->id === $category->id) {
                        $validator->errors()->add('parent_id', 'Kategori induk tidak boleh diri sendiri atau turunannya.');

                        return;
                    }

                    if (isset($seen[$cursor->id]) || $cursor->parent_id === null) {
                        return;
                    }

                    $seen[$cursor->id] = true;
                    $cursor = SopCategory::query()->find($cursor->parent_id);
                }
            },
        ];
    }
}
