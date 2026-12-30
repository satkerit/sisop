@php
    use App\Enums\SopVersionStatus;

    $badge = static fn (SopVersionStatus $status): string => match ($status) {
        SopVersionStatus::Draft => 'bg-slate-100 text-slate-700',
        SopVersionStatus::InReview => 'bg-amber-100 text-amber-800',
        SopVersionStatus::Approved => 'bg-blue-100 text-blue-800',
        SopVersionStatus::Rejected => 'bg-rose-100 text-rose-800',
        SopVersionStatus::Published => 'bg-emerald-100 text-emerald-800',
        SopVersionStatus::Archived => 'bg-zinc-200 text-zinc-700',
    };
    $user = auth()->user();
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('web.sops.index') }}" class="text-sm font-medium text-blue-700 hover:underline">&larr; Kembali ke daftar SOP</a>
        <div class="flex flex-wrap gap-2">
            @can('update', $sop)
                <a href="{{ route('web.sops.edit', $sop) }}" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Ubah Metadata</a>
            @endcan
        </div>
    </div>

    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $feedback }}</div>
    @endif
    @if ($errorMessage !== '')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- Ringkasan SOP --}}
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="font-mono text-xs font-bold uppercase tracking-widest text-blue-700">{{ $sop->sop_code }}</div>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $sop->title }}</h1>
                @if ($sop->description)
                    <p class="mt-2 max-w-3xl text-sm text-slate-600">{{ $sop->description }}</p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($sop->requires_acknowledgement)
                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">Wajib Dibaca</span>
                @endif
                @if ($currentVersion !== null)
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge($currentVersion->approval_status) }}">
                        v{{ $currentVersion->version_number }} · {{ $currentVersion->approval_status->label() }}
                    </span>
                @else
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">Belum ada versi terbit</span>
                @endif
            </div>
        </div>

        <dl class="mt-5 grid gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Kategori</dt>
                <dd class="mt-0.5 font-medium text-slate-800">{{ $sop->category?->name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Departemen</dt>
                <dd class="mt-0.5 font-medium text-slate-800">{{ $sop->department?->name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dibuat Oleh</dt>
                <dd class="mt-0.5 font-medium text-slate-800">{{ $sop->creator?->name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Total Versi</dt>
                <dd class="mt-0.5 font-medium text-slate-800">{{ $sop->versions->count() }} versi</dd>
            </div>
        </dl>
    </div>

    {{-- Versi Aktif --}}
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-bold text-slate-900">Versi Aktif</h2>
            @if ($ackStats !== null)
                <a href="{{ route('web.acknowledgements', ['sop' => $sop->id]) }}" class="text-sm font-semibold text-blue-700 hover:underline">
                    Laporan konfirmasi: {{ $ackStats['acknowledged'] }} dibaca / {{ $ackStats['pending'] }} menunggu
                </a>
            @endif
        </div>

        @if ($currentVersion === null)
            <p class="mt-3 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                SOP ini belum memiliki versi yang diterbitkan. @if ($user->isInternal()) Lihat riwayat versi di bawah untuk memproses draf. @endif
            </p>
        @else
            <div class="mt-4 grid gap-5 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                        <span>Versi <strong class="text-slate-700">{{ $currentVersion->version_number }}</strong></span>
                        <span>Berlaku <strong class="text-slate-700">{{ $currentVersion->effective_date?->format('d-m-Y') ?? '-' }}</strong></span>
                        <span>Review berikutnya <strong class="text-slate-700">{{ $currentVersion->review_due_date?->format('d-m-Y') ?? '-' }}</strong></span>
                        <span>Disetujui <strong class="text-slate-700">{{ $currentVersion->approver?->name ?? '-' }}</strong></span>
                    </div>
                    @if (filled(strip_tags((string) $currentVersion->content)))
                        <div class="sop-content rounded-lg border border-slate-200 bg-white p-4">
                            {!! $currentVersion->content !!}
                        </div>
                    @else
                        <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">Versi ini tidak memiliki konten teks.</p>
                    @endif
                </div>

                <div class="space-y-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Berkas &amp; Ekspor</div>
                        <div class="mt-2 flex flex-col gap-2">
                            @if ($currentVersion->hasFile())
                                <a href="{{ route('web.versions.download', ['sop' => $sop, 'version' => $currentVersion]) }}"
                                   class="rounded-lg bg-blue-700 px-3 py-2 text-center text-sm font-semibold text-white hover:bg-blue-800">
                                    Unduh {{ $currentVersion->file_name }}
                                </a>
                                <a href="{{ route('web.versions.download', ['sop' => $sop, 'version' => $currentVersion, 'preview' => 1]) }}" target="_blank" rel="noopener"
                                   class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                    Pratinjau Berkas
                                </a>
                            @else
                                <p class="text-xs text-slate-500">Tidak ada berkas lampiran.</p>
                            @endif
                            <a href="{{ route('web.versions.pdf', ['sop' => $sop, 'version' => $currentVersion]) }}" target="_blank" rel="noopener"
                               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Lihat PDF
                            </a>
                            <a href="{{ route('web.versions.pdf', ['sop' => $sop, 'version' => $currentVersion, 'download' => 1]) }}"
                               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Unduh PDF
                            </a>
                        </div>
                    </div>

                    @if ($sop->requires_acknowledgement && $currentVersion->approval_status === SopVersionStatus::Published)
                        <div class="rounded-lg border {{ $hasAcknowledged ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }} p-4">
                            @if ($hasAcknowledged)
                                <div class="text-sm font-semibold text-emerald-800">Sudah dikonfirmasi</div>
                                <p class="mt-1 text-xs text-emerald-700">Anda telah menyatakan sudah membaca versi ini.</p>
                            @else
                                <div class="text-sm font-semibold text-amber-900">Wajib dibaca</div>
                                <p class="mt-1 text-xs text-amber-800">Konfirmasi bahwa Anda telah membaca dan memahami SOP ini.</p>
                                <button type="button" wire:click="acknowledge" wire:confirm="Konfirmasi bahwa Anda telah membaca SOP ini?" wire:loading.attr="disabled"
                                        class="mt-3 w-full rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                                    Saya sudah membaca
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>

    {{-- Riwayat & Pengelolaan Versi --}}
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-bold text-slate-900">Riwayat Versi</h2>
            @if ($user->isInternal())
                @can('create', \App\Models\SopVersion::class)
                    @if ($currentVersion !== null && $currentVersion->approval_status === SopVersionStatus::Published)
                        <div class="flex flex-wrap gap-2">
                            <button type="button" wire:click="createVersion('minor')" wire:confirm="Buat draf revisi minor dari versi terbit aktif?" wire:loading.attr="disabled"
                                    class="rounded-lg bg-blue-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                                Revisi Minor ({{ $currentVersion->version_number }} &rarr; {{ (int) explode('.', $currentVersion->version_number)[0] }}.{{ (int) (explode('.', $currentVersion->version_number)[1] ?? 0) + 1 }})
                            </button>
                            <button type="button" wire:click="createVersion('major')" wire:confirm="Buat draf revisi mayor dari versi terbit aktif?" wire:loading.attr="disabled"
                                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                                Revisi Mayor ({{ (int) explode('.', $currentVersion->version_number)[0] + 1 }}.0)
                            </button>
                        </div>
                    @endif
                @endcan
            @endif
        </div>

        @forelse ($sop->versions as $version)
            @php
                $isCurrent = $currentVersionId === $version->id;
                $canUpdate = $user->can('update', $version);
                $canSubmit = $user->can('submit', $version);
                $canApprove = $user->can('approve', $version);
                $canReject = $user->can('reject', $version);
                $canPublish = $user->can('publish', $version);
                $canArchive = $user->can('archive', $version);
                $canDelete = $user->can('delete', $version);
                $hasActions = $canSubmit || $canApprove || $canReject || $canPublish || $canArchive || $canDelete;
            @endphp

            <div wire:key="version-card-{{ $version->id }}" class="rounded-xl border {{ $isCurrent ? 'border-emerald-300 ring-1 ring-emerald-200' : 'border-slate-200' }} bg-white shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 p-5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-bold text-slate-900">Versi {{ $version->version_number }}</h3>
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge($version->approval_status) }}">{{ $version->approval_status->label() }}</span>
                            @if ($isCurrent)
                                <span class="inline-flex items-center rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">Aktif</span>
                            @endif
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span>Dibuat oleh <strong class="text-slate-700">{{ $version->creator?->name ?? '-' }}</strong></span>
                            @if ($version->submitted_at)
                                <span>Diajukan {{ $version->submitted_at->format('d-m-Y H:i') }}</span>
                            @endif
                            @if ($version->approver)
                                <span>Disetujui oleh <strong class="text-slate-700">{{ $version->approver->name }}</strong> ({{ $version->approved_at?->format('d-m-Y H:i') }})</span>
                            @endif
                            @if ($version->published_at)
                                <span>Diterbitkan {{ $version->published_at->format('d-m-Y H:i') }}</span>
                            @endif
                        </div>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span>Tanggal berlaku: <strong class="text-slate-700">{{ $version->effective_date?->format('d-m-Y') ?? '-' }}</strong></span>
                            <span>Review berikutnya: <strong class="text-slate-700">{{ $version->review_due_date?->format('d-m-Y') ?? '-' }}</strong></span>
                            @if ($version->hasFile())
                                <span>Lampiran: <strong class="text-slate-700">{{ $version->file_name }}</strong></span>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($version->hasFile())
                            <a href="{{ route('web.versions.download', ['sop' => $sop, 'version' => $version]) }}"
                               class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Unduh Berkas</a>
                        @endif
                        <a href="{{ route('web.versions.pdf', ['sop' => $sop, 'version' => $version]) }}" target="_blank" rel="noopener"
                           class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">PDF</a>
                    </div>
                </div>

                <div class="space-y-4 p-5">
                    @if ($version->rejection_note)
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                            <span class="font-semibold">Catatan penolakan:</span> {{ $version->rejection_note }}
                        </div>
                    @endif

                    @if ($version->changelog)
                        <div class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-700">
                            <span class="font-semibold text-slate-600">Changelog:</span> {{ $version->changelog }}
                        </div>
                    @endif

                    @if (filled(strip_tags((string) $version->content)))
                        @if ($isCurrent)
                            <div class="text-xs text-slate-500">Konten versi aktif ditampilkan pada panel di atas.</div>
                        @else
                            <details class="rounded-lg border border-slate-200 bg-slate-50/60">
                                <summary class="cursor-pointer px-4 py-2.5 text-sm font-semibold text-slate-700">Lihat konten versi {{ $version->version_number }}</summary>
                                <div class="sop-content border-t border-slate-200 bg-white p-4">
                                    {!! $version->content !!}
                                </div>
                            </details>
                        @endif
                    @elseif (! $version->hasFile())
                        <p class="text-sm text-slate-400">Belum ada konten atau berkas pada versi ini.</p>
                    @endif

                    {{-- Form edit draf --}}
                    @if ($editingVersionId === $version->id)
                        <form wire:submit="saveVersion" class="space-y-4 rounded-lg border border-blue-200 bg-blue-50/40 p-4">
                            <h4 class="text-sm font-bold text-slate-800">Ubah Draf Versi {{ $version->version_number }}</h4>

                            <div>
                                <label for="edit-content-{{ $version->id }}" class="mb-1 block text-xs font-medium text-slate-600">Konten SOP</label>
                                <x-rich-text-editor id="edit-content-{{ $version->id }}" model="content" :value="$content" placeholder="Tuliskan konten SOP..." :label="'Konten SOP versi '.$version->version_number" />
                                <p class="mt-1 text-xs text-slate-500">Gunakan editor untuk menyusun konten. Tag berbahaya seperti script/iframe dibersihkan otomatis saat disimpan.</p>
                                @error('content') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="edit-changelog-{{ $version->id }}" class="mb-1 block text-xs font-medium text-slate-600">Changelog {{ $version->version_number !== '1.0' ? '(wajib saat pengajuan review)' : '' }}</label>
                                <textarea id="edit-changelog-{{ $version->id }}" wire:model="changelog" rows="2"
                                          class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
                                @error('changelog') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="edit-effective-{{ $version->id }}" class="mb-1 block text-xs font-medium text-slate-600">Tanggal Berlaku</label>
                                    <input id="edit-effective-{{ $version->id }}" type="date" wire:model="effective_date"
                                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                    @error('effective_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="edit-review-{{ $version->id }}" class="mb-1 block text-xs font-medium text-slate-600">Tanggal Review Berikutnya</label>
                                    <input id="edit-review-{{ $version->id }}" type="date" wire:model="review_due_date"
                                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                    @error('review_due_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="space-y-2">
                                <label for="edit-file-{{ $version->id }}" class="block text-xs font-medium text-slate-600">
                                    {{ $version->hasFile() ? 'Ganti Berkas Lampiran' : 'Unggah Berkas Lampiran' }} (PDF/DOCX, maks 20 MB)
                                </label>
                                <input id="edit-file-{{ $version->id }}" type="file" wire:model="file" accept=".pdf,.docx"
                                       class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
                                <div wire:loading wire:target="file" class="text-xs text-slate-500">Mengunggah...</div>
                                @error('file') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                                @if ($version->hasFile())
                                    <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                                        <input type="checkbox" wire:model="remove_file" class="rounded border-slate-300 text-rose-600">
                                        Hapus berkas saat ini tanpa mengganti
                                    </label>
                                    @error('remove_file') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                @endif
                            </div>

                            <div class="flex items-center justify-end gap-2">
                                <button type="button" wire:click="cancelEdit" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-blue-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">Simpan Draf</button>
                            </div>
                        </form>
                    @endif

                    {{-- Form penolakan --}}
                    @if ($rejectingVersionId === $version->id)
                        <form wire:submit="reject" class="space-y-3 rounded-lg border border-rose-200 bg-rose-50 p-4">
                            <h4 class="text-sm font-bold text-rose-900">Tolak Versi {{ $version->version_number }}</h4>
                            <div>
                                <label for="reject-note-{{ $version->id }}" class="mb-1 block text-xs font-medium text-rose-800">Catatan Penolakan (wajib)</label>
                                <textarea id="reject-note-{{ $version->id }}" wire:model="rejection_note" rows="3" required
                                          class="w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-200"></textarea>
                                @error('rejection_note') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" wire:click="cancelReject" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-rose-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60">Kirim Penolakan</button>
                            </div>
                        </form>
                    @endif

                    {{-- Form penerbitan --}}
                    @if ($publishingVersionId === $version->id)
                        <form wire:submit="publish" class="space-y-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
                            <h4 class="text-sm font-bold text-emerald-900">Terbitkan Versi {{ $version->version_number }}</h4>
                            <p class="text-xs text-emerald-800">Versi published sebelumnya akan diarsipkan otomatis dan versi ini menjadi versi aktif SOP.</p>
                            <div>
                                <label for="publish-date-{{ $version->id }}" class="mb-1 block text-xs font-medium text-emerald-800">Tanggal Berlaku (wajib)</label>
                                <input id="publish-date-{{ $version->id }}" type="date" wire:model="publish_effective_date" required
                                       class="w-full rounded-lg border border-emerald-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200 sm:max-w-xs">
                                @error('publish_effective_date') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" wire:click="cancelPublish" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">Terbitkan Sekarang</button>
                            </div>
                        </form>
                    @endif

                    {{-- Tombol aksi workflow --}}
                    @if ($hasActions && $editingVersionId !== $version->id)
                        <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                            @if ($version->approval_status->isEditable() && $canUpdate)
                                <button type="button" wire:click="startEdit({{ $version->id }})" wire:loading.attr="disabled"
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                                    Ubah Draf
                                </button>
                            @endif

                            @if ($version->approval_status->isEditable() && $canSubmit)
                                <button type="button" wire:click="submit({{ $version->id }})" wire:confirm="Ajukan versi {{ $version->version_number }} untuk review?" wire:loading.attr="disabled"
                                        class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-60">
                                    Ajukan Review
                                </button>
                            @endif

                            @if ($version->approval_status === SopVersionStatus::Draft && $canDelete)
                                <button type="button" wire:click="deleteVersion({{ $version->id }})" wire:confirm="Hapus draf versi {{ $version->version_number }} beserta berkasnya? Tindakan ini tidak dapat dibatalkan." wire:loading.attr="disabled"
                                        class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-60">
                                    Hapus Draf
                                </button>
                            @endif

                            @if ($version->approval_status === SopVersionStatus::InReview && $canApprove)
                                <button type="button" wire:click="approve({{ $version->id }})" wire:confirm="Setujui versi {{ $version->version_number }}?" wire:loading.attr="disabled"
                                        class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                                    Setujui
                                </button>
                            @endif

                            @if ($version->approval_status === SopVersionStatus::InReview && $canReject && $rejectingVersionId !== $version->id)
                                <button type="button" wire:click="startReject({{ $version->id }})" wire:loading.attr="disabled"
                                        class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-60">
                                    Tolak
                                </button>
                            @endif

                            @if ($version->approval_status === SopVersionStatus::Approved && $canPublish && $publishingVersionId !== $version->id)
                                <button type="button" wire:click="startPublish({{ $version->id }})" wire:loading.attr="disabled"
                                        class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                                    Terbitkan
                                </button>
                            @endif

                            @if ($version->approval_status === SopVersionStatus::Published && $canArchive)
                                <button type="button" wire:click="archive({{ $version->id }})" wire:confirm="Arsipkan versi {{ $version->version_number }}? SOP tidak akan memiliki versi aktif sampai versi lain diterbitkan." wire:loading.attr="disabled"
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                                    Arsipkan
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <p class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-8 text-center text-sm text-slate-500">Belum ada versi.</p>
        @endforelse
    </div>
</div>
