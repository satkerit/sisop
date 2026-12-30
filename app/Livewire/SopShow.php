<?php

namespace App\Livewire;

use App\Enums\SopVersionStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Services\AcknowledgementService;
use App\Services\SopService;
use App\Services\VersioningService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class SopShow extends Component
{
    use WithFileUploads;

    public Sop $sop;

    public string $feedback = '';

    public string $errorMessage = '';

    public ?int $editingVersionId = null;

    public string $content = '';

    public string $changelog = '';

    public string $effective_date = '';

    public string $review_due_date = '';

    public $file = null;

    public bool $remove_file = false;

    public ?int $rejectingVersionId = null;

    public string $rejection_note = '';

    public ?int $publishingVersionId = null;

    public string $publish_effective_date = '';

    public function mount(Sop $sop): void
    {
        Gate::authorize('view', $sop);

        $this->sop = $sop;
    }

    public function acknowledge(AcknowledgementService $acknowledgements): void
    {
        $this->resetMessages();

        $version = $this->sop->currentVersion()->first();

        if ($version === null) {
            $this->errorMessage = 'SOP belum memiliki versi aktif.';

            return;
        }

        Gate::authorize('acknowledge', $version);

        try {
            $result = $acknowledgements->acknowledge($version, auth()->user());
            $this->feedback = $result['created']
                ? 'Konfirmasi baca berhasil dicatat. Terima kasih.'
                : 'Anda sudah mengonfirmasi versi ini sebelumnya.';
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function createVersion(string $bump, VersioningService $versions): void
    {
        $this->resetMessages();

        Gate::authorize('create', SopVersion::class);

        try {
            $version = $versions->createNewVersion($this->sop, auth()->user(), $bump);
            $this->startEdit($version->id);
            $this->feedback = "Draf versi {$version->version_number} berhasil dibuat.";
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function startEdit(int $versionId): void
    {
        $this->resetMessages();

        $version = $this->findVersion($versionId);
        Gate::authorize('update', $version);

        if (! $version->approval_status->isEditable()) {
            $this->errorMessage = "Versi {$version->version_number} tidak dapat diubah pada status {$version->approval_status->label()}.";

            return;
        }

        $this->editingVersionId = $version->id;
        $this->content = (string) $version->content;
        $this->changelog = (string) $version->changelog;
        $this->effective_date = $version->effective_date?->toDateString() ?? '';
        $this->review_due_date = $version->review_due_date?->toDateString() ?? '';
        $this->file = null;
        $this->remove_file = false;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->resetMessages();
        $this->editingVersionId = null;
        $this->file = null;
        $this->remove_file = false;
    }

    public function saveVersion(VersioningService $versions): void
    {
        $this->resetMessages();

        $version = $this->findVersion((int) $this->editingVersionId);
        Gate::authorize('update', $version);

        $this->validate([
            'content' => ['nullable', 'string', 'max:200000'],
            'changelog' => ['nullable', 'string', 'max:2000'],
            'effective_date' => ['nullable', 'date'],
            'review_due_date' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx', 'max:20480'],
            'remove_file' => ['boolean'],
        ], [
            'file.mimes' => 'Berkas harus berformat PDF atau DOCX.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ]);

        try {
            $updated = $versions->updateDraft(
                $version,
                [
                    'content' => $this->content !== '' ? $this->content : null,
                    'changelog' => $this->changelog !== '' ? $this->changelog : null,
                    'effective_date' => $this->effective_date !== '' ? $this->effective_date : null,
                    'review_due_date' => $this->review_due_date !== '' ? $this->review_due_date : null,
                ],
                $this->file,
                $this->remove_file,
                auth()->user(),
            );

            $this->editingVersionId = null;
            $this->file = null;
            $this->remove_file = false;
            $this->feedback = "Draf versi {$updated->version_number} berhasil disimpan.";
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function submit(int $versionId, VersioningService $versions): void
    {
        $this->runWorkflow(function () use ($versionId, $versions): string {
            $version = $this->findVersion($versionId);
            Gate::authorize('submit', $version);

            $updated = $versions->submit($version, auth()->user());

            return "Versi {$updated->version_number} berhasil diajukan untuk review.";
        });
    }

    public function approve(int $versionId, VersioningService $versions): void
    {
        $this->runWorkflow(function () use ($versionId, $versions): string {
            $version = $this->findVersion($versionId);
            Gate::authorize('approve', $version);

            $updated = $versions->approve($version, auth()->user());

            return "Versi {$updated->version_number} berhasil disetujui.";
        });
    }

    public function startReject(int $versionId): void
    {
        $this->resetMessages();

        $version = $this->findVersion($versionId);
        Gate::authorize('reject', $version);

        $this->rejectingVersionId = $version->id;
        $this->rejection_note = '';
        $this->resetValidation();
    }

    public function cancelReject(): void
    {
        $this->resetMessages();
        $this->rejectingVersionId = null;
        $this->rejection_note = '';
    }

    public function reject(VersioningService $versions): void
    {
        $this->resetMessages();

        $version = $this->findVersion((int) $this->rejectingVersionId);
        Gate::authorize('reject', $version);

        $this->validate([
            'rejection_note' => ['required', 'string', 'max:2000'],
        ], [
            'rejection_note.required' => 'Catatan penolakan wajib diisi.',
        ]);

        $this->runWorkflow(function () use ($version, $versions): string {
            $updated = $versions->reject($version, auth()->user(), $this->rejection_note);
            $this->rejectingVersionId = null;
            $this->rejection_note = '';

            return "Versi {$updated->version_number} ditolak.";
        });
    }

    public function startPublish(int $versionId): void
    {
        $this->resetMessages();

        $version = $this->findVersion($versionId);
        Gate::authorize('publish', $version);

        $this->publishingVersionId = $version->id;
        $this->publish_effective_date = $version->effective_date?->toDateString() ?? now()->toDateString();
        $this->resetValidation();
    }

    public function cancelPublish(): void
    {
        $this->resetMessages();
        $this->publishingVersionId = null;
        $this->publish_effective_date = '';
    }

    public function publish(VersioningService $versions): void
    {
        $this->resetMessages();

        $version = $this->findVersion((int) $this->publishingVersionId);
        Gate::authorize('publish', $version);

        $this->validate([
            'publish_effective_date' => ['required', 'date'],
        ], [
            'publish_effective_date.required' => 'Tanggal berlaku wajib diisi sebelum menerbitkan.',
        ]);

        $this->runWorkflow(function () use ($version, $versions): string {
            $updated = $versions->publish($version, auth()->user(), $this->publish_effective_date);
            $this->publishingVersionId = null;
            $this->publish_effective_date = '';

            return "Versi {$updated->version_number} berhasil diterbitkan.";
        });
    }

    public function archive(int $versionId, VersioningService $versions): void
    {
        $this->runWorkflow(function () use ($versionId, $versions): string {
            $version = $this->findVersion($versionId);
            Gate::authorize('archive', $version);

            $updated = $versions->archive($version, auth()->user());

            return "Versi {$updated->version_number} berhasil diarsipkan.";
        });
    }

    public function deleteVersion(int $versionId, VersioningService $versions): void
    {
        $this->runWorkflow(function () use ($versionId, $versions): string {
            $version = $this->findVersion($versionId);
            Gate::authorize('delete', $version);

            $number = $version->version_number;
            $versions->deleteDraft($version, auth()->user());

            if ($this->editingVersionId === $versionId) {
                $this->cancelEdit();
            }

            return "Draf versi {$number} berhasil dihapus.";
        });
    }

    /**
     * @param  callable(): string  $callback
     */
    private function runWorkflow(callable $callback): void
    {
        $this->resetMessages();

        try {
            $this->feedback = $callback();
        } catch (ConflictException|InvalidStatusTransitionException $e) {
            $this->errorMessage = $e->getMessage();
        } catch (ValidationException $e) {
            throw $e;
        }
    }

    private function findVersion(int $versionId): SopVersion
    {
        $version = SopVersion::query()->with('sop')->findOrFail($versionId);

        if ((int) $version->sop_id !== (int) $this->sop->id) {
            abort(404);
        }

        return $version;
    }

    private function resetMessages(): void
    {
        $this->feedback = '';
        $this->errorMessage = '';
    }

    public function render(SopService $sops, AcknowledgementService $acknowledgements): View
    {
        $user = auth()->user();
        $sop = $sops->loadDetail($this->sop->fresh() ?? $this->sop, $user->isInternal());

        $currentVersion = $sop->currentVersion;
        $hasAcknowledged = false;

        if ($currentVersion !== null) {
            $hasAcknowledged = $currentVersion->acknowledgements()
                ->where('user_id', $user->id)
                ->exists();
        }

        $pendingAck = $currentVersion !== null
            && $sop->requires_acknowledgement
            && $currentVersion->approval_status === SopVersionStatus::Published
            && ! $hasAcknowledged;

        $ackStats = null;

        if ($user->can('sops.acknowledgements.view') && $currentVersion !== null) {
            $ackStats = [
                'acknowledged' => $currentVersion->acknowledgements()->count(),
                'pending' => $acknowledgements->report($sop, ['status' => 'pending'], 1)->total(),
            ];
        }

        return view('livewire.sop-show', [
            'sop' => $sop,
            'currentVersion' => $currentVersion,
            'hasAcknowledged' => $hasAcknowledged,
            'pendingAck' => $pendingAck,
            'ackStats' => $ackStats,
            'currentVersionId' => $currentVersion?->id,
        ])->layout('layouts.app', ['title' => $sop->sop_code.' - '.$sop->title]);
    }
}
