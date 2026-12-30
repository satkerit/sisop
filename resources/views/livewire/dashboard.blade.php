<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Dashboard</h1>
            <p class="text-sm text-slate-500">Ringkasan sistem SOP untuk {{ auth()->user()->name }}.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('web.sops.index') }}" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Lihat Semua SOP</a>
            @can('create', \App\Models\Sop::class)
                <a href="{{ route('web.sops.create') }}" class="rounded-lg bg-blue-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-800">Buat SOP</a>
            @endcan
        </div>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total SOP</div>
            <div class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($totalSops) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ number_format($publishedSops) }} memiliki versi terbit aktif</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">SOP Wajib Dibaca</div>
            <div class="mt-2 text-3xl font-bold text-blue-700">{{ number_format($requiresAckSops) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ number_format($pendingTotal) }} menunggu konfirmasi Anda</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Notifikasi Belum Dibaca</div>
            <div class="mt-2 text-3xl font-bold text-amber-600">{{ number_format(auth()->user()->unreadNotifications()->count()) }}</div>
            <div class="mt-1 text-xs"><a href="{{ route('web.notifications') }}" class="font-medium text-blue-700 hover:underline">Buka pusat notifikasi</a></div>
        </div>
    </div>

    @if (! empty($workflowCounts))
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Antrean Workflow Versi</h2>
            <div class="grid gap-3 sm:grid-cols-4">
                @foreach (['draft' => 'Draft', 'in_review' => 'In Review', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                        <div class="text-xs font-medium text-slate-500">{{ $label }}</div>
                        <div class="text-2xl font-bold text-slate-900">{{ number_format($workflowCounts[$key] ?? 0) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">SOP Wajib Baca Menunggu Anda</h2>
                @if ($pendingTotal > 0)
                    <a href="{{ route('web.pending-acknowledgements') }}" class="text-xs font-semibold text-blue-700 hover:underline">Lihat semua ({{ $pendingTotal }})</a>
                @endif
            </div>

            @forelse ($pending as $sop)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 py-3 last:border-b-0">
                    <div class="min-w-0">
                        <a href="{{ route('web.sops.show', $sop) }}" class="font-semibold text-slate-800 hover:text-blue-700">{{ $sop->sop_code }} — {{ $sop->title }}</a>
                        <div class="text-xs text-slate-500">Versi {{ $sop->currentVersion?->version_number }} · {{ $sop->department?->name }}</div>
                    </div>
                    <button type="button" wire:click="acknowledge({{ $sop->id }})" wire:confirm="Konfirmasi bahwa Anda telah membaca SOP ini?" wire:loading.attr="disabled"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                        Saya sudah membaca
                    </button>
                </div>
            @empty
                <p class="text-sm text-slate-500">Tidak ada SOP wajib baca yang menunggu konfirmasi Anda.</p>
            @endforelse
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Notifikasi Terbaru</h2>
                <a href="{{ route('web.notifications') }}" class="text-xs font-semibold text-blue-700 hover:underline">Semua notifikasi</a>
            </div>

            @forelse ($notifications as $notification)
                @php
                    $data = $notification->data ?? [];
                    $isUnread = $notification->read_at === null;
                @endphp
                <div class="border-b border-slate-100 py-3 last:border-b-0">
                    <div class="flex items-start gap-2">
                        @if ($isUnread)
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-blue-600"></span>
                        @endif
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-slate-800">{{ $data['title'] ?? 'Notifikasi' }}</div>
                            <div class="text-xs text-slate-600">{{ $data['message'] ?? '' }}</div>
                            <div class="mt-0.5 text-[11px] text-slate-400">{{ $notification->created_at?->diffForHumans() }}</div>
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada notifikasi.</p>
            @endforelse
        </div>
    </div>
</div>
