<?php

namespace App\Livewire;

use App\Exceptions\ConflictException;
use App\Models\Sop;
use App\Models\SopVersion;
use App\Services\AcknowledgementService;
use App\Services\SopService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Dashboard extends Component
{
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
                ? 'Konfirmasi baca berhasil dicatat.'
                : 'SOP ini sudah Anda konfirmasi sebelumnya.';
        } catch (ConflictException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(AcknowledgementService $acknowledgements, SopService $sops): View
    {
        $user = auth()->user();
        Gate::authorize('viewAny', Sop::class);

        $summary = $sops->summary($user);
        $pending = $acknowledgements->pendingFor($user, 5);
        $notifications = $user->notifications()->orderByDesc('created_at')->limit(5)->get();

        $workflowCounts = [];

        if ($user->isInternal()) {
            foreach (['draft', 'in_review', 'approved', 'rejected'] as $status) {
                $workflowCounts[$status] = SopVersion::query()
                    ->where('approval_status', $status)
                    ->whereHas('sop')
                    ->count();
            }
        }

        return view('livewire.dashboard', [
            'totalSops' => $summary['total'],
            'publishedSops' => $summary['published'],
            'requiresAckSops' => $summary['requires_acknowledgement'],
            'pending' => $pending,
            'pendingTotal' => $pending->total(),
            'notifications' => $notifications,
            'workflowCounts' => $workflowCounts,
        ])->layout('layouts.app', ['title' => 'Dashboard - Sistem Manajemen SOP']);
    }
}
