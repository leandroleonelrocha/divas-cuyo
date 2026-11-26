import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

test('pencil opens existing text and cancel restores saved text and focus', () => {
    const element = (extra = {}) => ({
        listeners: {}, attributes: {},
        addEventListener(name, fn) { this.listeners[name] = fn; },
        setAttribute(name, value) { this.attributes[name] = value; },
        focus() { this.focused = true; },
        ...extra,
    });
    const textarea = element({ value: 'Texto guardado' });
    const preview = element({ hidden: false, querySelector: () => ({ textContent: 'Texto guardado' }) });
    const form = element({ hidden: true, querySelector: () => textarea });
    const edit = element();
    const cancel = element();
    const section = { querySelector: (selector) => ({
        '[data-bio-preview]': preview, '#bio-edit-form': form,
        '[data-bio-edit]': edit, '[data-bio-cancel]': cancel,
    })[selector] };
    vm.runInNewContext(readFileSync(new URL('../../public/js/profile-bio-editor.js', import.meta.url), 'utf8'), {
        document: { querySelectorAll: () => [section] },
    });
    edit.listeners.click();
    assert.equal(form.hidden, false);
    assert.equal(preview.hidden, true);
    assert.equal(textarea.value, 'Texto guardado');
    assert.equal(textarea.focused, true);
    textarea.value = 'Cambio sin guardar';
    cancel.listeners.click();
    assert.equal(textarea.value, 'Texto guardado');
    assert.equal(form.hidden, true);
    assert.equal(preview.hidden, false);
    assert.equal(edit.focused, true);
    assert.equal(edit.attributes['aria-expanded'], 'false');
});
