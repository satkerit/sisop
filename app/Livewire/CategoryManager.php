<?php

namespace App\Livewire;

use App\Exceptions\ConflictException;
use App\Models\SopCategory;
use App\Services\CategoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class CategoryManager extends Component
{
    public ?int $editingId = null;

    public string $parent_id = '';

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $feedback = '';

    public string $errorMessage = '';

    public function mount(): void
    {
        Gate::authorize('categories.view');
    }

    public function create(): void
    {
        $this->resetMessages();
        $this->reset(['editingId', 'parent_id', 'name', 'slug', 'description']);
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->resetMessages();
        Gate::authorize('categories.update');

        $category = SopCategory::query()->findOrFail($id);

        $this->editingId = $category->id;
        $this->parent_id = $category->parent_id !== null ? (string) $category->parent_id : '';
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) $category->description;
        $this->resetValidation();
    }

    public function save(CategoryService $categories): void
    {
        $this->resetMessages();

        $isEdit = $this->editingId !== null;

        Gate::authorize($isEdit ? 'categories.update' : 'categories.create');

        $this->validate([
            'parent_id' => ['nullable', 'integer', 'exists:sop_categories,id'],
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash',
                Rule::unique('sop_categories', 'slug')->ignore($this->editingId),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $data = [
            'parent_id' => $this->parent_id !== '' ? (int) $this->parent_id : null,
            'name' => trim($this->name),
            'slug' => $this->slug !== '' ? trim($this->slug) : null,
            'description' => $this->description !== '' ? $this->description : null,
        ];

        try {
            if ($isEdit) {
                $category = SopCategory::query()->findOrFail($this->editingId);
                $categories->update($category, $data);
                $this->feedback = 'Kategori berhasil diperbarui.';
            } else {
                $categories->create($data);
                $this->feedback = 'Kategori berhasil dibuat.';
            }

            $this->reset(['editingId', 'parent_id', 'name', 'slug', 'description']);
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function delete(int $id, CategoryService $categories): void
    {
        $this->resetMessages();
        Gate::authorize('categories.delete');

        try {
            $category = SopCategory::query()->findOrFail($id);
            $categories->delete($category);

            if ($this->editingId === $id) {
                $this->reset(['editingId', 'parent_id', 'name', 'slug', 'description']);
            }

            $this->feedback = 'Kategori berhasil dihapus.';
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    private function resetMessages(): void
    {
        $this->feedback = '';
        $this->errorMessage = '';
    }

    public function render(CategoryService $categories): View
    {
        $user = auth()->user();

        return view('livewire.category-manager', [
            'tree' => $categories->tree(),
            'flatCategories' => SopCategory::query()->orderBy('name')->orderBy('id')->get(),
            'canCreate' => $user->can('categories.create'),
            'canUpdate' => $user->can('categories.update'),
            'canDelete' => $user->can('categories.delete'),
        ])->layout('layouts.app', ['title' => 'Kategori SOP - Sistem Manajemen SOP']);
    }
}
