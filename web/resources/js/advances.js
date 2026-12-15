const editor = document.querySelector('[data-advance-editor]');
const toggle = document.querySelector('[data-advance-toggle]');

if (editor && toggle) {
    const cancel = editor.querySelector('[data-advance-cancel]');
    const name = editor.elements.namedItem('name');
    const setOpen = (open) => {
        editor.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.hidden = open;
    };

    setOpen(editor.hasAttribute('data-expanded'));
    cancel.hidden = false;
    toggle.addEventListener('click', () => {
        setOpen(true);
        name.focus();
    });
    const close = () => {
        editor.reset();
        setOpen(false);
        toggle.focus();
    };
    cancel.addEventListener('click', close);
    editor.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close();
    });
}
