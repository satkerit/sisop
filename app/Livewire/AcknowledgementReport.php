<?php

namespace App\Livewire;

use App\Exceptions\ConflictException;
use App\Models\Sop;
use App\Models\SopAcknowledgement;
use App\Models\User;
use App\Services\AcknowledgementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class AcknowledgementReport extends Component
{
    use WithPagination;

    public string $sopId = '';

    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('sops.acknowledgements.view');

        $sop = request()->query('sop');

        if (is_scalar($sop) && ctype_digit((string) $sop)) {
            $this->sopId = (string) $sop;
        }
    }

    public function updatedSopId(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render(AcknowledgementService $acknowledgements): View
    {
        Gate::authorize('sops.acknowledgements.view');

        $sopOptions = Sop::query()
            ->whereNotNull('current_version_id')
            ->orderBy('sop_code')
            ->get(['id', 'sop_code', 'title', 'requires_acknowledgement']);

        $report = null;
        $summary = null;
        $selectedSop = null;
        $errorMessage = null;

        if ($this->sopId !== '') {
            $selectedSop = Sop::query()->with('currentVersion')->find($this->sopId);

            if ($selectedSop === null) {
                $errorMessage = 'SOP tidak ditemukan.';
            } else {
                $filters = $this->status !== '' ? ['status' => $this->status] : [];

                try {
                    $report = $acknowledgements->report($selectedSop, $filters, 15);
                    $version = $selectedSop->currentVersion;

                    if ($version !== null) {
                        $activeUsers = User::query()->where('is_active', true)->pluck('id');
                        $acknowledgedIds = SopAcknowledgement::query()
                            ->where('sop_version_id', $version->id)
                            ->whereIn('user_id', $activeUsers)
                            ->pluck('user_id')
                            ->unique();

                        $summary = [
                            'total' => $activeUsers->count(),
                            'acknowledged' => $acknowledgedIds->count(),
                            'pending' => max(0, $activeUsers->count() - $acknowledgedIds->count()),
                            'version_number' => $version->version_number,
                        ];
                    }
                } catch (ConflictException $e) {
                    $errorMessage = $e->getMessage();
                }
            }
        }

        return view('livewire.acknowledgement-report', [
            'sopOptions' => $sopOptions,
            'selectedSop' => $selectedSop,
            'report' => $report,
            'summary' => $summary,
            'errorMessage' => $errorMessage,
        ])->layout('layouts.app', ['title' => 'Laporan Konfirmasi Baca - Sistem Manajemen SOP']);
    }
}
