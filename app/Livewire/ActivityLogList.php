<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

class ActivityLogList extends Component
{
    use WithPagination;

    public string $logName = '';

    public string $event = '';

    public string $search = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function mount(): void
    {
        Gate::authorize('activity-log.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['logName', 'event', 'search', 'dateFrom', 'dateTo'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['logName', 'event', 'search', 'dateFrom', 'dateTo']);
        $this->resetPage();
    }

    public function render(): View
    {
        $query = Activity::query()->with('causer');

        if ($this->logName !== '') {
            $query->where('log_name', $this->logName);
        }

        if ($this->event !== '') {
            $query->where('event', $this->event);
        }

        $search = trim($this->search);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where('description', 'like', $like);
        }

        if ($this->dateFrom !== '') {
            $query->whereDate('created_at', '>=', $this->dateFrom);
        }

        if ($this->dateTo !== '') {
            $query->whereDate('created_at', '<=', $this->dateTo);
        }

        $logs = $query->orderByDesc('id')->paginate(15);

        $logNames = Activity::query()
            ->select('log_name')
            ->whereNotNull('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->all();

        $events = Activity::query()
            ->select('event')
            ->whereNotNull('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->all();

        return view('livewire.activity-log-list', [
            'logs' => $logs,
            'logNames' => $logNames,
            'events' => $events,
        ])->layout('layouts.app', ['title' => 'Log Aktivitas - Sistem Manajemen SOP']);
    }
}
