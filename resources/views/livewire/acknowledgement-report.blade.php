<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Laporan Konfirmasi Baca</h1>
        <p class="text-sm text-slate-500">Pantau siapa saja yang sudah membaca dan mengonfirmasi SOP wajib baca.</p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="ack-sop" class="mb-1 block text-xs font-medium text-slate-600">Pilih SOP (memiliki versi terbit aktif)</label>
                <select id="ack-sop" wire:model.live="sopId"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">— Pilih SOP —</option>
                    @foreach ($sopOptions as $option)
                        <option value="{{ $option->id }}">{{ $option->sop_code }} — {{ $option->title }}{{ $option->requires_acknowledgement ? ' (wajib baca)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ack-status" class="mb-1 block text-xs font-medium text-slate-600">Status</label>
                <select id="ack-status" wire:model.live="status" @disabled($sopId === '')
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:bg-slate-100">
                    <option value="">Semua pengguna aktif</option>
                    <option value="acknowledged">Sudah dikonfirmasi</option>
                    <option value="pending">Belum dikonfirmasi</option>
                </select>
            </div>
        </div>
    </div>

    @if ($errorMessage !== null)
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    @if ($selectedSop !== null && $summary !== null)
        <div class="grid gap-4 sm:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">SOP</div>
                <div class="mt-1 font-mono text-sm font-bold text-blue-700">{{ $selectedSop->sop_code }}</div>
                <div class="text-xs text-slate-500">Versi {{ $summary['version_number'] }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pengguna Aktif</div>
                <div class="mt-1 text-2xl font-bold text-slate-900">{{ number_format($summary['total']) }}</div>
            </div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Sudah Dikonfirmasi</div>
                <div class="mt-1 text-2xl font-bold text-emerald-800">{{ number_format($summary['acknowledged']) }}</div>
            </div>
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wide text-amber-700">Belum Dikonfirmasi</div>
                <div class="mt-1 text-2xl font-bold text-amber-800">{{ number_format($summary['pending']) }}</div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Nama</th>
                            <th class="px-4 py-3">Email</th>
                            <th class="px-4 py-3">Departemen</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Waktu Konfirmasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($report as $row)
                            <tr wire:key="ack-row-{{ $row['user_id'] }}" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-medium text-slate-800">{{ $row['name'] }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $row['email'] }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $row['department'] ?? '-' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($row['status'] === 'acknowledged')
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Sudah</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700">Belum</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                                    {{ $row['acknowledged_at'] !== null ? \Illuminate\Support\Carbon::parse($row['acknowledged_at'])->timezone(config('app.timezone'))->format('d-m-Y H:i') : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">Tidak ada data untuk filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($report !== null && $report->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $report->links() }}
                </div>
            @endif
        </div>
    @elseif ($errorMessage === null)
        <div class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-sm text-slate-500">
            Pilih SOP terlebih dahulu untuk melihat laporan konfirmasi baca.
        </div>
    @endif
</div>
