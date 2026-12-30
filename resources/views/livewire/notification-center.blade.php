<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Notifikasi</h1>
            <p class="text-sm text-slate-500">{{ $unreadCount }} notifikasi belum dibaca.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" wire:model.live="unreadOnly" class="rounded border-slate-300 text-blue-600">
                Hanya yang belum dibaca
            </label>
            @if ($unreadCount > 0)
                <button type="button" wire:click="markAllRead" wire:loading.attr="disabled" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                    Tandai semua dibaca
                </button>
            @endif
        </div>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif

    <div class="space-y-3">
        @forelse ($notifications as $notification)
            @php
                $data = $notification->data ?? [];
                $isUnread = $notification->read_at === null;
                $type = $data['type'] ?? '';
                $iconColor = match ($type) {
                    'sop_submitted' => 'bg-amber-100 text-amber-700',
                    'sop_approved' => 'bg-blue-100 text-blue-700',
                    'sop_rejected' => 'bg-rose-100 text-rose-700',
                    'sop_published' => 'bg-emerald-100 text-emerald-700',
                    default => 'bg-slate-100 text-slate-600',
                };
                $typeLabel = match ($type) {
                    'sop_submitted' => 'Review',
                    'sop_approved' => 'Disetujui',
                    'sop_rejected' => 'Ditolak',
                    'sop_published' => 'Terbit',
                    'review_due_reminder' => 'Pengingat',
                    default => 'Info',
                };
            @endphp
            <div wire:key="notif-{{ $notification->id }}" class="rounded-xl border {{ $isUnread ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white' }} p-4 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $iconColor }}">{{ $typeLabel }}</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-sm font-bold text-slate-900">{{ $data['title'] ?? 'Notifikasi' }}</h2>
                                @if ($isUnread)
                                    <span class="inline-flex items-center rounded-full bg-blue-600 px-1.5 py-0.5 text-[10px] font-bold uppercase text-white">Baru</span>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-slate-600">{{ $data['message'] ?? '' }}</p>
                            @if (! empty($data['rejection_note']))
                                <p class="mt-1 rounded-md bg-rose-50 px-2.5 py-1.5 text-xs text-rose-800"><span class="font-semibold">Catatan:</span> {{ $data['rejection_note'] }}</p>
                            @endif
                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                                <span>{{ $notification->created_at?->format('d-m-Y H:i') }}</span>
                                @if (! empty($data['url']))
                                    <a href="{{ $data['url'] }}" class="font-semibold text-blue-700 hover:underline">Buka SOP</a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @if ($isUnread)
                        <button type="button" wire:click="markRead('{{ $notification->id }}')" wire:loading.attr="disabled"
                                class="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                            Tandai dibaca
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-sm text-slate-500">
                {{ $unreadOnly ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}
            </div>
        @endforelse
    </div>

    @if ($notifications->hasPages())
        <div>{{ $notifications->links() }}</div>
    @endif
</div>
