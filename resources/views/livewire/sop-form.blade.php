<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $isEdit ? 'Ubah SOP' : 'Buat SOP Baru' }}</h1>
            <p class="text-sm text-slate-500">
                {{ $isEdit ? 'Perbarui metadata master SOP. Perubahan konten dilakukan melalui versi.' : 'Master SOP akan dibuat bersama draf versi 1.0.' }}
            </p>
        </div>
        <a href="{{ $isEdit ? route('web.sops.show', $sop) : route('web.sops.index') }}" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kembali</a>
    </div>

    <form wire:submit="save" class="space-y-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="sop_code" class="mb-1 block text-sm font-medium text-slate-700">Kode SOP</label>
                @if ($isEdit)
                    <input id="sop_code" type="text" value="{{ $sop_code }}" disabled
                           class="w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm text-slate-600">
                @else
                    <input id="sop_code" type="text" wire:model="sop_code" required placeholder="SOP-IT-001"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <p class="mt-1 text-xs text-slate-500">Huruf kapital, angka, dan tanda hubung. Contoh: SOP-IT-001.</p>
                @endif
                @error('sop_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="title" class="mb-1 block text-sm font-medium text-slate-700">Judul SOP</label>
                <input id="title" type="text" wire:model="title" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                @error('title') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="category_id" class="mb-1 block text-sm font-medium text-slate-700">Kategori</label>
                <select id="category_id" wire:model="category_id" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Pilih kategori...</option>
                    @foreach ($flatCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="department_id" class="mb-1 block text-sm font-medium text-slate-700">Departemen Pemilik</label>
                <select id="department_id" wire:model="department_id" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <option value="">Pilih departemen...</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }} ({{ $department->code }})</option>
                    @endforeach
                </select>
                @error('department_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="md:col-span-2">
                <label for="description" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi Singkat</label>
                <textarea id="description" wire:model="description" rows="3"
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
                @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="md:col-span-2">
                <label class="inline-flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="requires_acknowledgement" @disabled(! $canManageAck) class="mt-0.5 rounded border-slate-300 text-blue-600">
                    <span>
                        Wajib dibaca &amp; dikonfirmasi seluruh pengguna
                        @unless ($canManageAck)
                            <span class="block text-xs text-slate-500">Hanya QA / Super Admin yang dapat mengubah penanda ini.</span>
                        @endunless
                    </span>
                </label>
                @error('requires_acknowledgement') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        @unless ($isEdit)
            <div class="border-t border-slate-200 pt-5">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Draf Versi 1.0 (Opsional)</h2>
                <div class="space-y-4">
                    <div>
                        <label for="content" class="mb-1 block text-sm font-medium text-slate-700">Konten SOP</label>
                        <x-rich-text-editor id="content" model="content" :value="$content" placeholder="Tuliskan isi prosedur di sini..." label="Konten SOP versi 1.0" />
                        <p class="mt-1 text-xs text-slate-500">Gunakan editor untuk menyusun konten. Tag berbahaya seperti script/iframe akan dibersihkan otomatis saat disimpan.</p>
                        @error('content') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="effective_date" class="mb-1 block text-sm font-medium text-slate-700">Tanggal Berlaku</label>
                            <input id="effective_date" type="date" wire:model="effective_date"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                            @error('effective_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="review_due_date" class="mb-1 block text-sm font-medium text-slate-700">Tanggal Review Berikutnya</label>
                            <input id="review_due_date" type="date" wire:model="review_due_date"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                            @error('review_due_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="file" class="mb-1 block text-sm font-medium text-slate-700">Berkas Lampiran (PDF/DOCX, maks 20 MB)</label>
                        <input id="file" type="file" wire:model="file" accept=".pdf,.docx"
                               class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
                        <div wire:loading wire:target="file" class="mt-1 text-xs text-slate-500">Mengunggah...</div>
                        @error('file') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        @endunless

        <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
            <a href="{{ $isEdit ? route('web.sops.show', $sop) : route('web.sops.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
            <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                {{ $isEdit ? 'Simpan Perubahan' : 'Buat SOP' }}
            </button>
        </div>
    </form>
</div>
