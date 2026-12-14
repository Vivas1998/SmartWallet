import { notifySuccess } from './alerts.js';

const catalog = document.querySelector('[data-category-order]');
if (catalog) setupOrdering(catalog);

function setupOrdering(root) {
    const toolbar = root.querySelector('[data-order-toolbar]');
    const status = toolbar.querySelector('[data-order-status]');
    const announcement = toolbar.querySelector('[data-order-announcement]');
    const save = toolbar.querySelector('[data-order-save]');
    const cancel = toolbar.querySelector('[data-order-cancel]');
    const fold = toolbar.querySelector('[data-order-fold]');
    const groups = new Map();
    const items = new Map();
    const row = item => item.querySelector('.category-item__row');
    const name = item => row(item).querySelector('.category-item__name').textContent;
    const siblings = list => [...list.children].filter(item => item.hasAttribute('data-order-id'));
    const archived = list => list.querySelector(':scope > .category-item--archived');

    for (const item of root.querySelectorAll('[data-order-id]')) {
        items.set(item.dataset.orderId, item);
        groups.set(item.dataset.orderGroup, item.parentElement);
    }

    function snapshot() {
        return Object.fromEntries([...groups].map(([key, list]) => [
            key, siblings(list).map(item => item.dataset.orderId),
        ]));
    }

    let original = snapshot();
    let dirty = false;
    let saving = false;
    let conflict = false;

    function warnBeforeLeaving(event) {
        event.preventDefault();
        event.returnValue = true;
    }

    function refresh(message = '', error = false) {
        dirty = JSON.stringify(snapshot()) !== JSON.stringify(original);
        if (dirty) window.addEventListener('beforeunload', warnBeforeLeaving);
        else window.removeEventListener('beforeunload', warnBeforeLeaving);

        status.textContent = message || (dirty ? 'Cambios sin guardar' : 'Orden de las categorías');
        toolbar.classList.toggle('category-order--dirty', dirty);
        toolbar.classList.toggle('category-order--error', error);
        save.disabled = !dirty || saving || conflict;
        cancel.disabled = !dirty || saving;
        toolbar.querySelector('[data-order-reload]').hidden = !conflict;
        fold.disabled = saving;
        for (const section of root.querySelectorAll('.category-section')) section.inert = saving;
        for (const list of groups.values()) {
            const entries = siblings(list);
            entries.forEach((item, index) => {
                const controls = row(item);
                controls.querySelector('[data-order-handle]').hidden = conflict || entries.length < 2;
                controls.querySelector('.order-actions').hidden = conflict;
                controls.querySelector('[data-order-step="-1"]').setAttribute('aria-disabled', index === 0);
                controls.querySelector('[data-order-step="1"]').setAttribute('aria-disabled', index === entries.length - 1);
            });
        }
    }

    function move(item, before) {
        const list = item.parentElement;
        list.insertBefore(item, before || archived(list));
        const entries = siblings(list);
        announcement.textContent = `${name(item)}, posición ${entries.indexOf(item) + 1} de ${entries.length}.`;
        refresh();
    }

    root.addEventListener('submit', event => {
        const button = event.submitter;
        if (!button?.matches('[data-order-step]')) return;
        event.preventDefault();
        if (saving || conflict || button.getAttribute('aria-disabled') === 'true') return;
        const item = button.closest('[data-order-id]');
        const entries = siblings(item.parentElement);
        const index = entries.indexOf(item);
        move(item, entries[index + (button.dataset.orderStep === '-1' ? -1 : 2)]);
        button.focus({ preventScroll: true });
        row(item).scrollIntoView({ block: 'nearest' });
    });

    const children = [...root.querySelectorAll('.category-item__children')];
    fold.hidden = children.length === 0;
    fold.setAttribute('aria-expanded', 'true');
    fold.addEventListener('click', () => {
        const hide = fold.getAttribute('aria-expanded') === 'true';
        for (const list of children) list.hidden = hide;
        fold.setAttribute('aria-expanded', String(!hide));
        fold.firstElementChild.textContent = hide ? 'Mostrar' : 'Plegar';
    });

    cancel.addEventListener('click', () => {
        for (const [key, ids] of Object.entries(original)) {
            const list = groups.get(key);
            const end = archived(list);
            for (const id of ids) list.insertBefore(items.get(id), end);
        }
        announcement.textContent = '';
        refresh(conflict ? 'Recarga la página para ver el catálogo actualizado.' : 'Cambios descartados.', conflict);
    });

    function syncParentOptions() {
        const select = document.querySelector('[data-category-parent]');
        const selected = select.value;
        const options = new Map([...select.options].map(option => [option.value, option]));
        for (const item of root.querySelectorAll('.category-list > [data-order-id]')) {
            const option = options.get(item.dataset.orderId);
            if (option) select.append(option);
        }
        select.value = selected;
    }

    save.addEventListener('click', async () => {
        if (!dirty || saving || conflict) return;
        const order = snapshot();
        saving = true;
        refresh('Guardando…');
        try {
            const response = await fetch(root.dataset.categoryOrder, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ original, order }),
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.saved) {
                conflict = response.status === 409;
                const errors = {
                    401: 'La sesión ha caducado. Vuelve a iniciar sesión.',
                    403: 'Ya no tienes permiso para ordenar este proyecto.',
                    409: 'Otra persona ha cambiado el catálogo. Tu propuesta sigue visible. Recarga para ver los cambios.',
                    419: 'La sesión ha caducado. Recarga la página para continuar.',
                    422: 'El orden no es válido. Revisa las categorías de cada grupo.',
                };
                throw new Error(errors[response.status] || '');
            }
            original = order;
            syncParentOptions();
            saving = false;
            refresh();
            notifySuccess('Orden de categorías guardado.');
        } catch (error) {
            saving = false;
            refresh(error instanceof TypeError || !error.message
                ? 'No se pudo confirmar el guardado. Conservamos los cambios para que puedas reintentarlo.'
                : error.message, true);
        }
    });

    enableDragging(root, toolbar, () => !saving && !conflict, move);
    toolbar.hidden = false;
    refresh();
}

// La marca indica el hueco de destino. Mantenemos las filas quietas hasta soltar
// para que una categoría con muchas subcategorías no desplace el objetivo.
function enableDragging(root, toolbar, allowed, move) {
    let drag = null;

    function target() {
        const { item: source, list, x, y } = drag;
        const bounds = list.getBoundingClientRect();
        if (x < bounds.left - 12 || x > bounds.right + 12 || y < bounds.top - 12 || y > bounds.bottom + 12) {
            return source;
        }
        const entries = [...list.querySelectorAll(':scope > [data-order-id]')];
        return entries.find(item => {
            const rect = item.getBoundingClientRect();
            return y < rect.top + rect.height / 2;
        }) || list.querySelector(':scope > .category-item--archived');
    }

    function draw() {
        const before = target();
        drag.line.hidden = before === drag.item || before === drag.item.nextElementSibling;
        const top = before ? before.getBoundingClientRect().top : drag.list.getBoundingClientRect().bottom;
        const bounds = drag.list.getBoundingClientRect();
        Object.assign(drag.line.style, { top: top + 'px', left: bounds.left + 'px', width: bounds.width + 'px' });
        drag.label.style.top = Math.min(innerHeight - 48, drag.y + 14) + 'px';
        drag.label.style.left = Math.max(6, Math.min(innerWidth - drag.label.offsetWidth - 8, drag.x + 14)) + 'px';
    }

    function scroll() {
        const bar = toolbar.getBoundingClientRect();
        const top = bar.top <= 60 ? Math.max(0, bar.bottom) : 0;
        const bounds = drag.list.getBoundingClientRect();
        let speed = 0;
        if (drag.y < top + 45 && bounds.top < top + 20) speed = -14;
        if (drag.y > innerHeight - 55 && bounds.bottom > innerHeight - 20) speed = 14;
        if (speed) document.body.scrollBy(0, speed);
        draw();
        drag.frame = requestAnimationFrame(scroll);
    }

    function finish(commit) {
        if (!drag) return;
        const { item, line, label, frame, id } = drag;
        const before = commit && drag.started ? target() : item;
        drag = null;
        cancelAnimationFrame(frame);
        if (root.hasPointerCapture(id)) root.releasePointerCapture(id);
        line.remove();
        label.remove();
        item.classList.remove('category-item--dragging');
        if (before !== item && before !== item.nextElementSibling) move(item, before);
    }

    root.addEventListener('pointerdown', event => {
        const handle = event.target.closest('[data-order-handle]');
        if (!handle || drag || !allowed() || event.button !== 0 || !event.isPrimary) return;
        event.preventDefault();
        const item = handle.closest('[data-order-id]');
        const line = document.createElement('div');
        const label = document.createElement('div');
        line.className = 'category-order__line';
        label.className = 'category-order__ghost';
        label.textContent = item.querySelector('.category-item__name').textContent;
        label.setAttribute('aria-hidden', 'true');
        drag = { id: event.pointerId, item, list: item.parentElement, line, label, x: event.clientX, y: event.clientY };
        root.setPointerCapture(event.pointerId);
    });
    // Evita que un arrastre rápido se interprete como desplazamiento inercial
    // y que el navegador consuma el siguiente toque al detenerlo.
    for (const handle of root.querySelectorAll('[data-order-handle]')) {
        handle.addEventListener('touchmove', event => {
            if (drag && event.cancelable) event.preventDefault();
        }, { passive: false });
    }
    root.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        if (!drag.started && Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 5) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.started) {
            drag.started = true;
            drag.item.classList.add('category-item--dragging');
            document.body.append(drag.line, drag.label);
            scroll();
        }
    });
    root.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        finish(allowed());
    });
    root.addEventListener('lostpointercapture', event => {
        if (drag?.id === event.pointerId) finish(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') finish(false);
    });
    window.addEventListener('blur', () => finish(false));
}
