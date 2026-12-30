<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Daftar SOP</h1>
            <p class="text-sm text-slate-500">Cari dan filter standar operasional prosedur.</p>
        </div>
        @if ($canCreate)
            <a href="{{ route('web.sops.create') }}" class="rounded-lg bg-blue-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-800">Buat SOP</a>
        @endif
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total SOP</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ number_format($summary['total']) }}</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Memiliki Versi Terbit</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700">{{ number_format($summary['published']) }}</div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">SOP Wajib Dibaca</div>
            <div class="mt-1 text-2xl font-bold text-amber-600">{{ number_format($summary['requires_acknowledgement']) }}</div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label for="sop-search" class="mb-1 block text-xs font-medium text-slate-600">Pencarian</label>
                <input id="sop-search" type="search" wire:model.live.debounce.400ms="search" placeholder="Kode, judul, atau isi konten..."
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
            <div>
                <label for="sop-category" class="mb-1 block text-xs font-medium text-slate-600">Kategori</label>
                <select id="sop-category" wire:model.live="categoryId"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua kategori</option>
                    @foreach ($flatCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="sop-department" class="mb-1 block text-xs font-medium text-slate-600">Departemen</label>
                <select id="sop-department" wire:model.live="departmentId"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="sop-status" class="mb-1 block text-xs font-medium text-slate-600">Status</label>
                <select id="sop-status" wire:model.live="status"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua status</option>
                    @foreach ($statusOptions as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
            <div>
                <label for="sop-ack" class="mb-1 block text-xs font-medium text-slate-600">Wajib dibaca</label>
                <select id="sop-ack" wire:model.live="requiresAck"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua</option>
                    <option value="1">Ya</option>
                    <option value="0">Tidak</option>
                </select>
            </div>
            <button type="button" wire:click="resetFilters" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reset Filter</button>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Judul</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3">Departemen</th>
                        <th class="px-4 py-3">Versi Aktif</th>
                        <th class="px-4 py-3">Wajib Baca</th>
                        <th class="px-4 py-3">Diperbarui</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($sopPage as $sop)
                        <tr wire:key="sop-row-{{ $sop->id }}" class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-blue-700">
                                <a href="{{ route('web.sops.show', $sop) }}" class="hover:underline">{{ $sop->sop_code }}</a>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('web.sops.show', $sop) }}" class="font-semibold text-slate-800 hover:text-blue-700">{{ $sop->title }}</a>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $sop->category?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $sop->department?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($sop->currentVersion !== null)
                                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">v{{ $sop->currentVersion->version_number }}</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">Belum terbit</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($sop->requires_acknowledgement)
                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700">Wajib</span>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{{ $sop->updated_at?->format('d-m-Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada SOP yang cocok dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sopPage->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $sopPage->links() }}
            </div>
        @endif
    </div>
</div>
