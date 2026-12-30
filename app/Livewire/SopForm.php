<?php

namespace App\Livewire;

use App\Models\Department;
use App\Models\Sop;
use App\Models\SopCategory;
use App\Services\CategoryService;
use App\Services\SopService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithFileUploads;

class SopForm extends Component
{
    use WithFileUploads;

    public ?Sop $sop = null;

    public string $sop_code = '';

    public string $title = '';

    public string $description = '';

    public string $category_id = '';

    public string $department_id = '';

    public bool $requires_acknowledgement = false;

    public string $content = '';

    public string $effective_date = '';

    public string $review_due_date = '';

    public $file = null;

    public function mount(?Sop $sop = null): void
    {
        if ($sop !== null && $sop->exists) {
            Gate::authorize('update', $sop);

            $sop->loadMissing(['category', 'department']);
            $this->sop = $sop;
            $this->sop_code = $sop->sop_code;
            $this->title = $sop->title;
            $this->description = (string) $sop->description;
            $this->category_id = (string) $sop->category_id;
            $this->department_id = (string) $sop->department_id;
            $this->requires_acknowledgement = (bool) $sop->requires_acknowledgement;

            return;
        }

        Gate::authorize('create', Sop::class);
    }

    public function save(SopService $sops): void
    {
        $this->feedbackReset();

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', 'exists:sop_categories,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'requires_acknowledgement' => ['boolean'],
        ];

        $isEdit = $this->sop !== null && $this->sop->exists;

        if (! $isEdit) {
            $this->sop_code = strtoupper(trim($this->sop_code));
            $rules['sop_code'] = ['required', 'string', 'max:50', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/', 'unique:sops,sop_code'];
            $rules['content'] = ['nullable', 'string', 'max:200000'];
            $rules['effective_date'] = ['nullable', 'date'];
            $rules['review_due_date'] = ['nullable', 'date'];
            $rules['file'] = ['nullable', 'file', 'mimes:pdf,docx', 'max:20480'];
        }

        $this->validate($rules, [
            'sop_code.regex' => 'Format kode SOP tidak valid. Gunakan huruf kapital, angka, dan tanda hubung (contoh: SOP-IT-001).',
            'file.mimes' => 'Berkas harus berformat PDF atau DOCX.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ]);

        $canManageAck = auth()->user()->hasAnyRole(['super-admin', 'qa']);

        if ($isEdit) {
            Gate::authorize('update', $this->sop);

            $data = [
                'title' => trim($this->title),
                'description' => $this->description !== '' ? $this->description : null,
                'category_id' => (int) $this->category_id,
                'department_id' => (int) $this->department_id,
            ];

            if ($canManageAck) {
                $data['requires_acknowledgement'] = $this->requires_acknowledgement;
            }

            $sop = $sops->update($this->sop, $data, auth()->user());
            session()->flash('status', 'SOP berhasil diperbarui.');
            $this->redirectRoute('web.sops.show', ['sop' => $sop->id]);

            return;
        }

        Gate::authorize('create', Sop::class);

        $data = [
            'sop_code' => $this->sop_code,
            'title' => trim($this->title),
            'description' => $this->description !== '' ? $this->description : null,
            'category_id' => (int) $this->category_id,
            'department_id' => (int) $this->department_id,
            'requires_acknowledgement' => $canManageAck && $this->requires_acknowledgement,
            'content' => $this->content !== '' ? $this->content : null,
            'effective_date' => $this->effective_date !== '' ? $this->effective_date : null,
            'review_due_date' => $this->review_due_date !== '' ? $this->review_due_date : null,
            'file' => $this->file,
        ];

        $sop = $sops->create($data, auth()->user());
        session()->flash('status', 'SOP berhasil dibuat beserta draf versi 1.0.');
        $this->redirectRoute('web.sops.show', ['sop' => $sop->id]);
    }

    private function feedbackReset(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function render(CategoryService $categories): View
    {
        $user = auth()->user();

        return view('livewire.sop-form', [
            'isEdit' => $this->sop !== null && $this->sop->exists,
            'categories' => $categories->tree(),
            'flatCategories' => SopCategory::query()->orderBy('name')->orderBy('id')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'canManageAck' => $user->hasAnyRole(['super-admin', 'qa']),
        ])->layout('layouts.app', ['title' => 'Form SOP - Sistem Manajemen SOP']);
    }
}
