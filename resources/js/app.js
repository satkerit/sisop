import './bootstrap';
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

const editorStates = new WeakMap();
let livewireHooksRegistered = false;

const quillOptions = {
    theme: 'snow',
    modules: {
        toolbar: [
            [{ header: [1, 2, 3, false] }],
            ['bold', 'italic', 'underline'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['blockquote', 'code-block'],
            ['link'],
            ['clean'],
        ],
    },
    formats: ['header', 'bold', 'italic', 'underline', 'list', 'blockquote', 'code-block', 'link'],
};

function setQuillHtml(quill, html) {
    if (!html) {
        quill.setContents([], 'silent');

        return;
    }

    quill.setContents(quill.clipboard.convert({ html }), 'silent');
}

function normalizedQuillHtml(quill) {
    return quill.getLength() <= 1 ? '' : quill.getSemanticHTML();
}

function initRichEditor(wrapper) {
    if (editorStates.has(wrapper)) {
        return;
    }

    const textarea = wrapper.querySelector('[data-rich-editor-input]');
    const host = wrapper.querySelector('[data-quill-editor]');

    if (!textarea || !host) {
        return;
    }

    const quill = new Quill(host, {
        ...quillOptions,
        placeholder: host.dataset.placeholder || '',
    });

    quill.root.setAttribute('aria-label', host.dataset.label || 'Konten SOP');

    setQuillHtml(quill, textarea.value);

    const state = { quill, textarea, lastValue: textarea.value };
    editorStates.set(wrapper, state);

    quill.on('text-change', () => {
        const html = normalizedQuillHtml(quill);

        if (textarea.value === html) {
            return;
        }

        state.lastValue = html;
        textarea.value = html;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

function syncRichEditors(root = document) {
    root.querySelectorAll('[data-rich-editor]').forEach((wrapper) => {
        if (!wrapper.isConnected) {
            return;
        }

        if (!editorStates.has(wrapper)) {
            initRichEditor(wrapper);

            return;
        }

        const state = editorStates.get(wrapper);
        const textarea = wrapper.querySelector('[data-rich-editor-input]');

        if (!textarea) {
            return;
        }

        if (state.textarea !== textarea) {
            editorStates.delete(wrapper);
            initRichEditor(wrapper);

            return;
        }

        // Perubahan nilai dari server (mis. startEdit / createVersion) disinkronkan ke Quill.
        if (textarea.value !== state.lastValue) {
            state.lastValue = textarea.value;
            setQuillHtml(state.quill, textarea.value);
        }
    });
}

function registerLivewireHooks() {
    if (livewireHooksRegistered || !window.Livewire) {
        return;
    }

    livewireHooksRegistered = true;
    window.Livewire.hook('morphed', () => syncRichEditors());
    window.Livewire.hook('morph.updated', ({ el }) => {
        if (el instanceof Element && (el.matches('[data-rich-editor]') || el.closest('[data-rich-editor]'))) {
            syncRichEditors();
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    syncRichEditors();
    registerLivewireHooks();
});

document.addEventListener('livewire:init', registerLivewireHooks);

syncRichEditors();
registerLivewireHooks();
