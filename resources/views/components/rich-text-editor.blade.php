@props([
    'id',
    'model',
    'value' => '',
    'placeholder' => 'Tuliskan isi SOP...',
    'label' => 'Konten SOP',
])

<div class="rich-text-editor overflow-hidden rounded-lg border border-slate-300 bg-white focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-200" data-rich-editor>
    <div wire:ignore data-quill-editor data-placeholder="{{ $placeholder }}" data-label="{{ $label }}"></div>
    <textarea id="{{ $id }}" wire:model="{{ $model }}" class="hidden" data-rich-editor-input>{{ $value }}</textarea>
</div>
