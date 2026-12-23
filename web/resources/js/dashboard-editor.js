const editor = document.querySelector('#dashboard-editor');
if (editor?.showModal) setupDashboard(editor);

function setupDashboard(dialog) {
    const form = dialog.querySelector('form');
    const list = form.querySelector('[data-editor-list]');
    const tiles = form.querySelector('[data-editor-tiles]');
    const count = form.querySelector('[data-editor-count]');
    const empty = form.querySelector('[data-editor-empty]');
    const announcement = form.querySelector('[data-editor-announcement]');
    const footer = form.querySelector('footer');
    const save = form.querySelector('[data-editor-save]');
    const restore = form.querySelector('[data-editor-restore]');
    const rows = () => [...list.children];
    const visible = row => row.querySelector('[data-editor-visible]');
    const width = row => row.querySelector('[data-editor-width]');
    const indicatorRow = list.querySelector('[data-key="indicators"]');
    const options = indicatorRow.querySelector('[data-editor-options]');
    const indicators = [...options.querySelectorAll('[data-editor-indicator]')];
    const indicatorCount = options.querySelector('[data-editor-selected]');
    const error = indicatorRow.querySelector('[data-editor-error]');
    const original = rows();
    const defaults = [...original].sort((a, b) => a.dataset.defaultPosition - b.dataset.defaultPosition);
    const snapshot = () => [
        rows().map(row => [row.dataset.key, visible(row).checked, width(row).value]),
        indicators.map(input => input.checked),
    ];
    const initial = JSON.stringify(snapshot());
    const preset = JSON.stringify([
        defaults.map(({ dataset }) => [dataset.key, dataset.defaultVisible === '1', dataset.defaultWidth]),
        indicators.map(input => input.dataset.defaultSelected === '1'),
    ]);
    let drag = null;

    for (const element of form.querySelectorAll('[data-editor-enhanced]')) element.hidden = false;
    for (const position of form.querySelectorAll('[data-editor-position]')) position.hidden = true;

    function refresh(message = '') {
        let total = 0;
        rows().forEach((row, index) => {
            row.querySelector('[data-editor-position]').value = index + 1;
            for (const button of row.querySelectorAll('[data-editor-move]')) {
                const target = index + Number(button.dataset.editorMove);
                button.setAttribute('aria-disabled', String(target < 0 || target >= original.length));
            }
            const tile = tiles.querySelector(`[data-preview="${row.dataset.key}"]`);
            tile.hidden = !visible(row).checked;
            if (!tile.hidden) total++;
            tile.classList.toggle('summary-editor__tile--half', width(row).value === 'half');
            tiles.append(tile);
        });
        const state = JSON.stringify(snapshot());
        count.textContent = `${total} de ${original.length}`;
        empty.hidden = total !== 0;
        const selected = indicators.filter(input => input.checked).length;
        indicatorCount.textContent = '(' + selected + ')';
        const invalid = visible(indicatorRow).checked && selected === 0;
        error.hidden = !invalid;
        if (invalid) options.open = true;
        save.disabled = invalid || state === initial;
        restore.disabled = state === preset;
        announcement.textContent = message;
    }

    function cancel() {
        endDrag(false);
        form.reset();
        options.open = false;
        list.append(...original);
        refresh();
    }

    for (const link of document.querySelectorAll('[data-dashboard-open]')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            dialog.showModal();
            dialog.scrollTop = 0;
        });
    }
    for (const link of form.querySelectorAll('[data-editor-cancel]')) {
        link.addEventListener('click', event => {
            event.preventDefault();
            dialog.close();
        });
    }
    dialog.addEventListener('close', cancel);
    dialog.addEventListener('cancel', event => {
        if (!drag) return;
        event.preventDefault();
        endDrag(false);
    });
    for (const jump of form.querySelectorAll('[data-editor-jump]')) {
        jump.addEventListener('click', () => {
            const target = jump.dataset.editorJump === 'preview'
                ? form.querySelector('[data-editor-preview]')
                : list.querySelector('[data-editor-move="1"]');
            target.focus({ preventScroll: true });
            const section = jump.dataset.editorJump === 'preview' ? target.closest('aside') : list;
            section.scrollIntoView({ block: 'start' });
        });
    }
    form.addEventListener('change', () => refresh());
    restore.addEventListener('click', () => {
        list.append(...defaults);
        for (const input of indicators) input.checked = input.dataset.defaultSelected === '1';
        for (const row of defaults) {
            visible(row).checked = row.dataset.defaultVisible === '1';
            width(row).value = row.dataset.defaultWidth;
        }
        refresh('Distribución inicial preparada. Guarda los cambios para aplicarla.');
        if (save.disabled) form.querySelector('[data-editor-cancel]').focus();
        else save.focus();
    });

    function move(row, before, focus) {
        list.insertBefore(row, before);
        refresh(`${row.dataset.title}, posición ${rows().indexOf(row) + 1} de ${original.length}.`);
        focus?.focus({ preventScroll: true });
        row.scrollIntoView({ block: 'nearest' });
    }
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-editor-move]');
        if (!button || drag || button.getAttribute('aria-disabled') === 'true') return;
        const row = button.closest('[data-key]');
        move(row, button.dataset.editorMove === '-1' ? row.previousElementSibling : row.nextElementSibling.nextElementSibling, button);
    });

    // Se captura el puntero solo en el asa. El resto de la fila permite desplazar la lista en móvil.
    function destination(y) {
        return rows().find(row => {
            if (row === drag.row) return false;
            const rect = row.getBoundingClientRect();
            return y < rect.top + rect.height / 2;
        }) ?? null;
    }
    function drawDrag() {
        if (!drag) return;
        const box = dialog.getBoundingClientRect();
        if (drag.y < box.top + 52) dialog.scrollTop -= 9;
        if (drag.y > footer.getBoundingClientRect().top - 28 || drag.y > box.bottom - 50) dialog.scrollTop += 9;
        const before = destination(drag.y);
        for (const row of original) row.classList.toggle('summary-editor__row--before', row === before);
        list.classList.toggle('summary-editor__list--end', !before);
        drag.frame = requestAnimationFrame(drawDrag);
    }
    function endDrag(apply) {
        if (!drag) return;
        const { row, id, y, frame } = drag;
        const before = destination(y);
        drag = null;
        cancelAnimationFrame(frame);
        if (list.hasPointerCapture(id)) list.releasePointerCapture(id);
        list.classList.remove('summary-editor__list--end');
        row.classList.remove('summary-editor__row--dragging');
        for (const entry of original) entry.classList.remove('summary-editor__row--before');
        if (apply && frame != null) move(row, before);
    }
    list.addEventListener('pointerdown', event => {
        const handle = event.target.closest('[data-editor-handle]');
        if (!handle || drag || !event.isPrimary || event.button !== 0) return;
        event.preventDefault();
        drag = { row: handle.closest('[data-key]'), id: event.pointerId, y: event.clientY };
        list.setPointerCapture(event.pointerId);
    });
    list.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        if (drag.frame == null && Math.abs(event.clientY - drag.y) < 5) return;
        drag.y = event.clientY;
        if (drag.frame == null) {
            drag.row.classList.add('summary-editor__row--dragging');
            drawDrag();
        }
    });
    list.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        drag.y = event.clientY;
        endDrag(true);
    });
    for (const name of ['pointercancel', 'lostpointercapture']) {
        list.addEventListener(name, event => {
            if (drag?.id === event.pointerId) endDrag(false);
        });
    }
    window.addEventListener('blur', () => endDrag(false));
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            dialog.close();
            cancel();
        }
    });

    refresh();
    if (dialog.open) {
        dialog.removeAttribute('open');
        dialog.showModal();
    }
}
