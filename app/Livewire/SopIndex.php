<?php

namespace App\Livewire;

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Services\CategoryService;
use App\Services\SopService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class SopIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryId = '';

    public string $departmentId = '';

    public string $status = '';

    public string $requiresAck = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryId', 'departmentId', 'status', 'requiresAck'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'categoryId', 'departmentId', 'status', 'requiresAck']);
        $this->resetPage();
    }

    public function render(SopService $sops, CategoryService $categories): View
    {
        $user = auth()->user();
        Gate::authorize('viewAny', Sop::class);

        $filters = [
            'search' => $this->search,
            'category_id' => $this->categoryId,
            'department_id' => $this->departmentId,
            'status' => $this->status,
            'requires_acknowledgement' => $this->requiresAck,
        ];

        $sopPage = $sops->list($filters, $user, 10);

        $statusOptions = $user->isInternal()
            ? SopVersionStatus::cases()
            : [SopVersionStatus::Published, SopVersionStatus::Archived];

        return view('livewire.sop-index', [
            'sopPage' => $sopPage,
            'summary' => $sops->summary($user),
            'flatCategories' => SopCategory::query()->orderBy('name')->orderBy('id')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'statusOptions' => $statusOptions,
            'canCreate' => $user->can('sops.create'),
        ])->layout('layouts.app', ['title' => 'Daftar SOP - Sistem Manajemen SOP']);
    }
}
