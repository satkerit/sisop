<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Log Aktivitas</h1>
        <p class="text-sm text-slate-500">Jejak audit seluruh aksi penting pada sistem.</p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-5">
            <div>
                <label for="log-name" class="mb-1 block text-xs font-medium text-slate-600">Log</label>
                <select id="log-name" wire:model.live="logName"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua log</option>
                    @foreach ($logNames as $name)
                        <option value="{{ $name }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="log-event" class="mb-1 block text-xs font-medium text-slate-600">Event</label>
                <select id="log-event" wire:model.live="event"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua event</option>
                    @foreach ($events as $eventName)
                        <option value="{{ $eventName }}">{{ $eventName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-1">
                <label for="log-search" class="mb-1 block text-xs font-medium text-slate-600">Deskripsi</label>
                <input id="log-search" type="search" wire:model.live.debounce.400ms="search" placeholder="Cari deskripsi..."
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
            <div>
                <label for="log-from" class="mb-1 block text-xs font-medium text-slate-600">Dari tanggal</label>
                <input id="log-from" type="date" wire:model.live="dateFrom"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
            <div>
                <label for="log-to" class="mb-1 block text-xs font-medium text-slate-600">Sampai tanggal</label>
                <input id="log-to" type="date" wire:model.live="dateTo"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
        </div>
        <div class="mt-3 text-right">
            <button type="button" wire:click="resetFilters" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reset Filter</button>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Log / Event</th>
                        <th class="px-4 py-3">Deskripsi</th>
                        <th class="px-4 py-3">Pelaku</th>
                        <th class="px-4 py-3">Subjek</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr wire:key="log-row-{{ $log->id }}" class="align-top hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{{ $log->created_at?->format('d-m-Y H:i:s') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">{{ $log->log_name ?? '-' }}</span>
                                @if ($log->event)
                                    <div class="mt-1 font-mono text-[11px] text-blue-700">{{ $log->event }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-slate-700">{{ $log->description }}</div>
                                @php $props = $log->properties?->toArray() ?? []; @endphp
                                @if (! empty($props))
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-[11px] font-semibold text-slate-500">Properti</summary>
                                        <pre class="mt-1 max-w-md overflow-x-auto rounded bg-slate-50 p-2 text-[10px] text-slate-600">{{ json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">{{ $log->causer?->name ?? 'Sistem' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                                @if ($log->subject_type)
                                    {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada log aktivitas yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
