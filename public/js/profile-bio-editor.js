document.querySelectorAll('[data-bio-editor]').forEach((section) => {
    const preview = section.querySelector('[data-bio-preview]');
    const form = section.querySelector('#bio-edit-form');
    const edit = section.querySelector('[data-bio-edit]');
    const cancel = section.querySelector('[data-bio-cancel]');
    const textarea = form.querySelector('textarea');
    edit?.addEventListener('click', () => {
        preview.hidden = true;
        form.hidden = false;
        edit.setAttribute('aria-expanded', 'true');
        textarea.focus();
    });
    cancel?.addEventListener('click', () => {
        textarea.value = preview.querySelector('p').textContent;
        form.hidden = true;
        preview.hidden = false;
        edit.setAttribute('aria-expanded', 'false');
        edit.focus();
    });
});
