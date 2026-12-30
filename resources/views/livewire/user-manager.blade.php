<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Pengguna</h1>
        <p class="text-sm text-slate-500">Kelola akun, departemen, status aktif, dan role pengguna.</p>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-4">
            <div class="md:col-span-2">
                <label for="user-search" class="mb-1 block text-xs font-medium text-slate-600">Cari nama / email</label>
                <input id="user-search" type="search" wire:model.live.debounce.400ms="search"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
            <div>
                <label for="user-role" class="mb-1 block text-xs font-medium text-slate-600">Role</label>
                <select id="user-role" wire:model.live="roleFilter"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua role</option>
                    @foreach ($roleOptions as $role)
                        <option value="{{ $role->value }}">{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="user-status" class="mb-1 block text-xs font-medium text-slate-600">Status</label>
                <select id="user-status" wire:model.live="statusFilter"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Semua status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>
        </div>
        <div class="mt-3 text-right">
            <button type="button" wire:click="resetFilters" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reset Filter</button>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-5">
        <div class="xl:col-span-3">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Nama / Email</th>
                                <th class="px-4 py-3">Role</th>
                                <th class="px-4 py-3">Departemen</th>
                                <th class="px-4 py-3">Status</th>
                                @if ($canManage)
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($users as $user)
                                <tr wire:key="user-row-{{ $user->id }}" class="hover:bg-slate-50">
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-slate-800">{{ $user->name }}</div>
                                        <div class="text-xs text-slate-500">{{ $user->email }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($user->roles as $role)
                                                <span class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">
                                                    {{ \App\Enums\RoleEnum::tryFrom($role->name)?->label() ?? $role->name }}
                                                </span>
                                            @empty
                                                <span class="text-xs text-slate-400">Tanpa role</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $user->department?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if ($user->is_active)
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Aktif</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700">Nonaktif</span>
                                        @endif
                                    </td>
                                    @if ($canManage)
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <button type="button" wire:click="edit({{ $user->id }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</button>
                                            <button type="button" wire:click="delete({{ $user->id }})" wire:confirm="Hapus pengguna {{ $user->email }}?" class="ml-1 rounded-md border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">Tidak ada pengguna yang cocok.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($users->hasPages())
                    <div class="border-t border-slate-200 px-4 py-3">
                        {{ $users->links() }}
                    </div>
                @endif
            </div>
        </div>

        <div class="xl:col-span-2">
            @if ($canManage)
                <form wire:submit="save" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $editingId !== null ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h2>
                        @if ($editingId !== null)
                            <button type="button" wire:click="create" class="text-xs font-semibold text-blue-700 hover:underline">Batal ubah</button>
                        @endif
                    </div>

                    <div>
                        <label for="u-name" class="mb-1 block text-sm font-medium text-slate-700">Nama</label>
                        <input id="u-name" type="text" wire:model="name" required
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="u-email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                        <input id="u-email" type="email" wire:model="email" required
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="u-password" class="mb-1 block text-sm font-medium text-slate-700">
                            Password {{ $editingId !== null ? '(kosongkan bila tidak diubah)' : '' }}
                        </label>
                        <input id="u-password" type="password" wire:model="password" autocomplete="new-password" @if ($editingId === null) required @endif
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('password') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="u-dept" class="mb-1 block text-sm font-medium text-slate-700">Departemen</label>
                        <select id="u-dept" wire:model="department_id"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                            <option value="">— Tanpa departemen —</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                        @error('department_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <fieldset>
                        <legend class="mb-1 block text-sm font-medium text-slate-700">Role</legend>
                        <div class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
                            @foreach ($roleOptions as $role)
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" wire:model="roles" value="{{ $role->value }}" class="rounded border-slate-300 text-blue-600">
                                    <span>{{ $role->label() }}</span>
                                    <span class="font-mono text-[11px] text-slate-400">{{ $role->value }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('roles') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('roles.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </fieldset>

                    <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-blue-600">
                        Akun aktif
                    </label>

                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                        {{ $editingId !== null ? 'Simpan Perubahan' : 'Tambah Pengguna' }}
                    </button>
                </form>
            @else
                <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-500 shadow-sm">
                    Anda hanya memiliki akses lihat untuk pengguna.
                </div>
            @endif
        </div>
    </div>
</div>
