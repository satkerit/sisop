<?php

namespace App\Livewire;

use App\Exceptions\ConflictException;
use App\Models\Sop;
use App\Services\AcknowledgementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class PendingAcknowledgements extends Component
{
    use WithPagination;

    public string $feedback = '';

    public string $errorMessage = '';

    public function acknowledge(int $sopId, AcknowledgementService $acknowledgements): void
    {
        $this->feedback = '';
        $this->errorMessage = '';

        $sop = Sop::query()->with('currentVersion')->findOrFail($sopId);
        $version = $sop->currentVersion;

        if ($version === null) {
            $this->errorMessage = 'SOP belum memiliki versi aktif.';

            return;
        }

        Gate::authorize('acknowledge', $version);

        try {
            $result = $acknowledgements->acknowledge($version, auth()->user());
            $this->feedback = $result['created']
                ? 'Konfirmasi baca berhasil dicatat. Terima kasih.'
                : 'SOP ini sudah Anda konfirmasi sebelumnya.';
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(AcknowledgementService $acknowledgements): View
    {
        $pending = $acknowledgements->pendingFor(auth()->user(), 10);

        return view('livewire.pending-acknowledgements', [
            'pending' => $pending,
        ])->layout('layouts.app', ['title' => 'SOP Wajib Dibaca - Sistem Manajemen SOP']);
    }
}
