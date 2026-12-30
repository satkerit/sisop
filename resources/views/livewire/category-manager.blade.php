<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Kategori SOP</h1>
        <p class="text-sm text-slate-500">Kelola struktur kategori bertingkat untuk pengelompokan SOP.</p>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="lg:col-span-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Struktur Kategori</h2>

                @if (empty($tree))
                    <p class="py-8 text-center text-sm text-slate-500">Belum ada kategori.</p>
                @else
                    @include('livewire.partials.category-tree', [
                        'nodes' => $tree,
                        'depth' => 0,
                        'canUpdate' => $canUpdate,
                        'canDelete' => $canDelete,
                    ])
                @endif
            </div>
        </div>

        <div class="lg:col-span-2">
            @if ($canCreate || $canUpdate)
                <form wire:submit="save" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $editingId !== null ? 'Ubah Kategori' : 'Tambah Kategori' }}</h2>
                        @if ($editingId !== null)
                            <button type="button" wire:click="create" class="text-xs font-semibold text-blue-700 hover:underline">Batal ubah</button>
                        @endif
                    </div>

                    <div>
                        <label for="cat-name" class="mb-1 block text-sm font-medium text-slate-700">Nama</label>
                        <input id="cat-name" type="text" wire:model="name" required
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cat-parent" class="mb-1 block text-sm font-medium text-slate-700">Induk Kategori</label>
                        <select id="cat-parent" wire:model="parent_id"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                            <option value="">— Kategori utama —</option>
                            @foreach ($flatCategories as $category)
                                @if ($editingId === null || $category->id !== $editingId)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('parent_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cat-slug" class="mb-1 block text-sm font-medium text-slate-700">Slug <span class="text-xs font-normal text-slate-400">(opsional)</span></label>
                        <input id="cat-slug" type="text" wire:model="slug" placeholder="otomatis dari nama"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @error('slug') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cat-desc" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi <span class="text-xs font-normal text-slate-400">(opsional)</span></label>
                        <textarea id="cat-desc" wire:model="description" rows="3"
                                  class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
                        @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                        {{ $editingId !== null ? 'Simpan Perubahan' : 'Tambah Kategori' }}
                    </button>
                </form>
            @else
                <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-500 shadow-sm">
                    Anda hanya memiliki akses lihat untuk kategori.
                </div>
            @endif
        </div>
    </div>
</div>
