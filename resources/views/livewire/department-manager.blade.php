<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Departemen</h1>
        <p class="text-sm text-slate-500">Kelola departemen pemilik SOP dan penanggung jawab pengguna.</p>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">Nama</th>
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">SOP</th>
                                @if ($canManage)
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($departments as $department)
                                <tr wire:key="dept-row-{{ $department->id }}" class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-blue-700">{{ $department->code }}</td>
                                    <td class="px-4 py-3 font-medium text-slate-800">{{ $department->name }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $department->users_count }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $department->sops_count }}</td>
                                    @if ($canManage)
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <button type="button" wire:click="edit({{ $department->id }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</button>
                                            <button type="button" wire:click="delete({{ $department->id }})" wire:confirm="Hapus departemen {{ $department->name }}?" class="ml-1 rounded-md border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">Belum ada departemen.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="lg:col-span-2">
            @if ($canManage)
                <form wire:submit="save" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $editingId !== null ? 'Ubah Departemen' : 'Tambah Departemen' }}</h2>
                        @if ($editingId !== null)
                            <button type="button" wire:click="create" class="text-xs font-semibold text-blue-700 hover:underline">Batal ubah</button>
                        @endif
                    </div>

                    <div>
                        <label for="dept-name" class="mb-1 block text-sm font-medium text-slate-700">Nama</label>
                        <input id="dept-name" type="text" wire:model="name" required
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="dept-code" class="mb-1 block text-sm font-medium text-slate-700">Kode</label>
                        <input id="dept-code" type="text" wire:model="code" required placeholder="QA"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                        {{ $editingId !== null ? 'Simpan Perubahan' : 'Tambah Departemen' }}
                    </button>
                </form>
            @else
                <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-500 shadow-sm">
                    Anda hanya memiliki akses lihat untuk departemen.
                </div>
            @endif
        </div>
    </div>
</div>
