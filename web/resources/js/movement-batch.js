import { confirmDiscard } from './alerts.js';

const start = document.querySelector('[data-batch-start]');
if (start) setupBatch(start);

function setupBatch(toggle) {
    const panel = document.getElementById('movement-batch');
    const selection = document.getElementById('batch-selection');
    const editor = panel.querySelector('[data-batch-editor]');
    const review = panel.querySelector('[data-batch-review]');
    const error = panel.querySelector('[data-batch-error]');
    const table = document.querySelector('[data-batch-table]');
    const pagination = document.querySelector('[data-batch-pagination]');
    const boxes = [...table.querySelectorAll('input[form="batch-selection"]')];
    const all = panel.querySelector('[data-batch-all]');
    const next = selection.querySelector('button[type="submit"]');
    let stage = 'closed';
    let pending = null;

    toggle.hidden = false;
    function selected() {
        return boxes.filter(box => box.checked).length;
    }

    function count() {
        const total = selected();
        next.disabled = !total || !!pending;
        if (!all) return;
        all.checked = total === boxes.length;
        all.indeterminate = total > 0 && !all.checked;
        panel.querySelector('[data-batch-count]').textContent = total + ' de ' + boxes.length;
        for (const box of boxes) box.closest('tr').classList.toggle('movement-table__row--selected', box.checked);
    }

    function show(step) {
        const active = step !== 'closed';
        const choosing = step === 'select';
        stage = step;
        error.hidden = true;
        panel.hidden = !active;
        panel.classList.toggle('batch--selecting', choosing);
        toggle.textContent = active ? 'Cancelar selección' : 'Seleccionar';
        toggle.setAttribute('aria-expanded', String(active));
        table.hidden = pagination.hidden = active && !choosing;
        selection.hidden = panel.querySelector('[data-batch-info]').hidden = !choosing;
        editor.hidden = step !== 'edit';
        review.hidden = step !== 'review';
        table.querySelector('[data-batch-heading]').textContent = choosing ? 'Selección' : 'Acciones';
        table.querySelectorAll('[data-batch-cell]').forEach(cell => {
            cell.dataset.label = choosing ? 'Selección' : 'Acciones';
            cell.querySelector('.batch-choice').hidden = !choosing;
            cell.querySelector('.table-actions').hidden = choosing;
        });
        if (!active) {
            pending?.abort();
            editor.replaceChildren();
            review.replaceChildren();
        }
        boxes.forEach(box => {
            box.disabled = !active;
            if (!active) box.checked = false;
        });
        count();
        const focus = !active ? toggle : choosing ? (all || selection.querySelector('button'))
            : (step === 'edit' ? editor : review).querySelector('.batch-panel__title');
        focus.focus({ preventScroll: true });
        (active ? panel : toggle).scrollIntoView({ block: 'start' });
    }

    toggle.addEventListener('click', () => show(stage === 'closed' ? 'select' : 'closed'));
    all?.addEventListener('change', () => {
        boxes.forEach(box => { box.checked = all.checked; });
        count();
    });
    table.addEventListener('change', count);
    panel.addEventListener('click', event => {
        if (event.target.closest('[data-batch-cancel]')) show('closed');
        if (event.target.closest('[data-batch-back]')) show('select');
        if (event.target.closest('[data-batch-adjust]')) show('edit');
    });

    panel.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || !selected()) return;
        const form = event.target;
        const editing = form === selection;
        const confirming = form.matches('[data-batch-confirm]');
        const data = new FormData(confirming ? form : selection);
        if (!editing && !confirming) {
            for (const [key, value] of new FormData(form)) {
                if (value === '' && (key.startsWith('changes[tags]') || key.startsWith('changes[fields]'))) continue;
                data.append(key, value);
            }
        }
        pending = new AbortController();
        const request = pending;
        error.hidden = true;
        panel.setAttribute('aria-busy', 'true');
        const lock = confirming ? 'button, input[type="checkbox"]' : '[type="submit"], [data-batch-back]';
        const controls = panel.querySelectorAll(lock);
        controls.forEach(button => { button.disabled = true; });
        toggle.disabled = confirming;
        boxes.forEach(box => { box.disabled = true; });
        if (all) all.disabled = true;
        try {
            const response = await fetch(editing || confirming ? form.action : selection.dataset.preview, {
                method: 'POST', body: data, headers: { Accept: 'application/json' }, signal: request.signal,
            });
            if (response.status === 422 || response.status === 409) {
                const details = await response.json();
                error.textContent = Object.values(details.errors).flat().join(' ');
                if (confirming && response.status === 409) {
                    form.querySelector('[type="submit"]').remove();
                    const refresh = document.createElement('button');
                    refresh.type = 'button';
                    refresh.className = 'button button--secondary button--small';
                    refresh.textContent = 'Actualizar revisión';
                    refresh.addEventListener('click', () => {
                        show('edit');
                        editor.querySelector('form').requestSubmit();
                    });
                    error.append(' ', refresh);
                }
            } else if (response.status === 403) {
                error.textContent = 'Ya no tienes permiso para editar este proyecto. Vuelve a abrir el listado.';
                if (confirming) form.querySelector('[type="submit"]').remove();
            } else if (!response.ok || response.redirected) {
                error.textContent = confirming
                    ? 'No se pudo comprobar el resultado. Actualiza el listado antes de volver a intentarlo.'
                    : 'No se pudo revisar el lote. Actualiza la página y vuelve a intentarlo.';
            } else if (confirming) {
                const receipt = await response.json();
                if (!receipt.batch) throw new Error('Falta la referencia del lote');
                show('closed');
                window.location.reload();
                return;
            } else {
                const html = await response.text();
                if (request.signal.aborted) return;
                const target = editing ? editor : review;
                target.innerHTML = html;
                if (editing) setupEditor(editor);
                show(editing ? 'edit' : 'review');
                return;
            }
        } catch {
            if (request.signal.aborted) return;
            error.textContent = confirming
                ? 'Se perdió la conexión. Puedes repetir esta confirmación sin duplicar los cambios.'
                : 'No se pudo cargar la revisión. Comprueba la conexión e inténtalo de nuevo.';
        } finally {
            pending = null;
            panel.removeAttribute('aria-busy');
            controls.forEach(button => { button.disabled = false; });
            toggle.disabled = false;
            boxes.forEach(box => { box.disabled = stage === 'closed'; });
            if (all) all.disabled = false;
            count();
        }
        error.hidden = false;
        error.focus();
        error.scrollIntoView({ block: 'center' });
    });

    // Una navegación normal puede interceptarse con el diálogo de la aplicación.
    // Para cerrar la pestaña, recargar o retroceder se usa el aviso del navegador.
    async function leave(event, navigate) {
        if (!selected() || event.defaultPrevented) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (toggle.disabled) return;
        if (await confirmDiscard('¿Descartar la selección?', 'Si continúas, perderás la selección y la propuesta de cambios.')) {
            show('closed');
            navigate();
        }
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || link.target || link.hasAttribute('download') || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.hash && url.pathname === location.pathname && url.search === location.search) return;
        leave(event, () => location.assign(link.href));
    }, true);
    document.addEventListener('submit', event => {
        if (!panel.contains(event.target)) {
            leave(event, () => event.target.requestSubmit(event.submitter ?? undefined));
        }
    }, true);
    window.addEventListener('beforeunload', event => {
        if (!selected()) return;
        event.preventDefault();
        event.returnValue = true;
    });
}

function setupEditor(editor) {
    const parent = editor.querySelector('[data-batch-category]');
    const child = editor.querySelector('[data-batch-child]');
    if (parent) {
        const children = [...child.querySelectorAll('[data-parent]')];
        function warn() {
            const clears = parent.selectedOptions[0].dataset.clears === '1' && child.value === '';
            editor.querySelector('[data-batch-warning]').hidden = !clears;
            child.options[0].textContent = clears ? 'Conservar solo las compatibles' : 'Sin cambios';
        }
        function sync() {
            const id = parent.value || child.dataset.current;
            children.forEach(option => option.remove());
            child.append(...children.filter(option => option.dataset.parent === id));
            child.value = '';
            warn();
        }
        parent.addEventListener('change', sync);
        child.addEventListener('change', warn);
        sync();
    }
    editor.querySelectorAll('[data-batch-field]').forEach(field => {
        const mode = field.querySelector('select');
        const input = field.querySelector('[data-batch-value]');
        mode.addEventListener('change', () => {
            input.hidden = input.disabled = mode.value !== 'set';
            input.required = !input.disabled;
        });
        input.addEventListener('invalid', () => { field.closest('details').open = true; });
    });
}
