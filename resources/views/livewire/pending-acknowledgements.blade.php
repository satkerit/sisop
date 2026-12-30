<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">SOP Wajib Dibaca</h1>
        <p class="text-sm text-slate-500">Daftar SOP wajib baca yang belum Anda konfirmasi.</p>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="space-y-3">
        @forelse ($pending as $sop)
            <div wire:key="pending-{{ $sop->id }}" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="font-mono text-xs font-bold uppercase tracking-widest text-blue-700">{{ $sop->sop_code }}</div>
                        <a href="{{ route('web.sops.show', $sop) }}" class="mt-0.5 block text-base font-bold text-slate-900 hover:text-blue-700">{{ $sop->title }}</a>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span>Versi aktif <strong class="text-slate-700">{{ $sop->currentVersion?->version_number }}</strong></span>
                            <span>Berlaku <strong class="text-slate-700">{{ $sop->currentVersion?->effective_date?->format('d-m-Y') ?? '-' }}</strong></span>
                            <span>Kategori <strong class="text-slate-700">{{ $sop->category?->name ?? '-' }}</strong></span>
                            <span>Departemen <strong class="text-slate-700">{{ $sop->department?->name ?? '-' }}</strong></span>
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <a href="{{ route('web.sops.show', $sop) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Baca SOP</a>
                        <button type="button" wire:click="acknowledge({{ $sop->id }})" wire:confirm="Konfirmasi bahwa Anda telah membaca SOP {{ $sop->sop_code }}?" wire:loading.attr="disabled"
                                class="rounded-lg bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                            Saya sudah membaca
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-sm text-slate-500">
                Semua SOP wajib baca sudah Anda konfirmasi.
            </div>
        @endforelse
    </div>

    @if ($pending->hasPages())
        <div>{{ $pending->links() }}</div>
    @endif
</div>
