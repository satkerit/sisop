@foreach ($nodes as $node)
    <div wire:key="category-node-{{ $node['id'] }}" class="border-b border-slate-100 last:border-b-0">
        <div class="flex flex-wrap items-start justify-between gap-3 py-3" style="padding-left: {{ $depth * 1.5 }}rem">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-800">{{ $node['name'] }}</span>
                    <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-slate-500">{{ $node['slug'] }}</span>
                </div>
                @if (! empty($node['description']))
                    <p class="mt-0.5 text-xs text-slate-500">{{ $node['description'] }}</p>
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-2">
                @if ($canUpdate)
                    <button type="button" wire:click="edit({{ $node['id'] }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</button>
                @endif
                @if ($canDelete)
                    <button type="button" wire:click="delete({{ $node['id'] }})" wire:confirm="Hapus kategori {{ $node['name'] }}?" class="rounded-md border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                @endif
            </div>
        </div>

        @if (! empty($node['children']))
            @include('livewire.partials.category-tree', [
                'nodes' => $node['children'],
                'depth' => $depth + 1,
                'canUpdate' => $canUpdate,
                'canDelete' => $canDelete,
            ])
        @endif
    </div>
@endforeach
