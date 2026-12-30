<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Sop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class DepartmentManager extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $feedback = '';

    public string $errorMessage = '';

    public function mount(): void
    {
        Gate::authorize('departments.view');
    }

    public function create(): void
    {
        $this->resetMessages();
        $this->reset(['editingId', 'name', 'code']);
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $this->resetMessages();
        Gate::authorize('departments.manage');

        $department = Department::query()->findOrFail($id);

        $this->editingId = $department->id;
        $this->name = $department->name;
        $this->code = $department->code;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->resetMessages();
        Gate::authorize('departments.manage');

        $this->code = strtoupper(trim($this->code));

        $this->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('departments', 'name')->ignore($this->editingId),
            ],
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9-]+$/',
                Rule::unique('departments', 'code')->ignore($this->editingId),
            ],
        ], [
            'code.regex' => 'Kode hanya boleh berisi huruf kapital, angka, dan tanda hubung.',
        ]);

        if ($this->editingId !== null) {
            $department = Department::query()->findOrFail($this->editingId);
            $department->fill(['name' => trim($this->name), 'code' => $this->code]);

            if ($department->isDirty()) {
                $department->save();
                $this->log($department, 'updated', 'Memperbarui departemen '.$department->name);
            }

            $this->feedback = 'Departemen berhasil diperbarui.';
        } else {
            $department = Department::query()->create(['name' => trim($this->name), 'code' => $this->code]);
            $this->log($department, 'created', 'Membuat departemen '.$department->name);
            $this->feedback = 'Departemen berhasil dibuat.';
        }

        $this->reset(['editingId', 'name', 'code']);
    }

    public function delete(int $id): void
    {
        $this->resetMessages();
        Gate::authorize('departments.manage');

        $department = Department::query()->findOrFail($id);

        if ($department->users()->exists()) {
            $this->errorMessage = 'Departemen masih digunakan oleh pengguna dan tidak dapat dihapus.';

            return;
        }

        if (Sop::withTrashed()->where('department_id', $department->id)->exists()) {
            $this->errorMessage = 'Departemen masih digunakan oleh SOP dan tidak dapat dihapus.';

            return;
        }

        $name = $department->name;
        $department->delete();
        $this->log($department, 'deleted', 'Menghapus departemen '.$name);

        if ($this->editingId === $id) {
            $this->reset(['editingId', 'name', 'code']);
        }

        $this->feedback = 'Departemen berhasil dihapus.';
    }

    private function resetMessages(): void
    {
        $this->feedback = '';
        $this->errorMessage = '';
    }

    private function log(Department $department, string $event, string $description): void
    {
        $logger = activity('department')->performedOn($department)->event($event);

        if (auth()->check()) {
            $logger->causedBy(auth()->user());
        }

        $logger->log($description);
    }

    public function render(): View
    {
        $departments = Department::query()
            ->withCount(['users', 'sops'])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('livewire.department-manager', [
            'departments' => $departments,
            'canManage' => auth()->user()->can('departments.manage'),
        ])->layout('layouts.app', ['title' => 'Departemen - Sistem Manajemen SOP']);
    }
}
