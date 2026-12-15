import { cents, display } from './advance-money.js';

document.querySelectorAll('[data-expense-advance]').forEach((box) => {
    const form = box.form;
    const type = form.querySelector('[data-movement-type]');
    const paid = form.elements.namedItem('amount');
    const toggle = box.querySelector('[data-advance-check]');
    const fields = box.querySelector('[data-advance-fields]');
    const removed = box.querySelector('[data-advance-remove]');
    const party = box.querySelector('[data-advance-party]');
    const nameField = box.querySelector('[data-advance-name-field]');
    const name = nameField.querySelector('input');
    const amount = form.elements.namedItem('advance_amount');
    const maximum = box.querySelector('[data-advance-max]');
    const preview = box.querySelector('[data-advance-preview]');
    const warning = box.querySelector('#advance-warning');
    const applied = BigInt(box.dataset.applied);
    const refunded = BigInt(box.dataset.refunded);
    const maxFor = total => total > refunded ? total - refunded : 0n;
    let useTotal = !amount.value || cents(amount.value) === maxFor(cents(paid.value));

    const update = () => {
        const expense = type.value === 'expense';
        const enabled = expense && toggle.checked;
        const creating = party.value === 'new';
        box.hidden = box.disabled = !expense;
        fields.hidden = !enabled;
        if (removed) removed.hidden = enabled;
        party.disabled = !enabled || toggle.disabled;
        party.required = enabled && !toggle.disabled;
        nameField.hidden = !creating;
        name.disabled = !enabled || !creating;
        name.required = !name.disabled;
        amount.disabled = !enabled;
        amount.required = enabled;
        amount.setCustomValidity('');
        if (!enabled) return;

        const total = cents(paid.value);
        const limit = maxFor(total);
        if (useTotal) amount.value = limit ? display(limit) : '';
        maximum.hidden = false;
        maximum.disabled = limit === 0n;
        const advanced = cents(amount.value);
        let message = '';
        if (!total) message = 'Introduce primero el importe total del gasto.';
        else if (!limit) message = 'El comercio ya ha devuelto todo el importe disponible.';
        else if (!advanced) message = 'Introduce un adelanto mayor que cero con hasta dos decimales.';
        else if (advanced > limit) message = 'Puedes adelantar como máximo ' + display(limit) + ' €.';
        else if (advanced < applied) message = 'Ya se han aplicado ' + display(applied) + ' €. Ese es el mínimo.';

        amount.setCustomValidity(message);
        warning.textContent = message;
        warning.hidden = !message;
        preview.hidden = !!message;
        if (message) return;

        preview.querySelector('[data-advance-paid]').textContent = display(total) + ' €';
        preview.querySelector('[data-advance-pending]').textContent = display(advanced - applied) + ' €';
        preview.querySelector('[data-advance-own]').textContent = display(total - advanced) + ' €';
    };

    type.addEventListener('change', update);
    toggle.addEventListener('change', update);
    party.addEventListener('change', update);
    paid.addEventListener('input', update);
    amount.addEventListener('input', () => { useTotal = false; update(); });
    maximum.addEventListener('click', () => { useTotal = true; update(); });
    window.addEventListener('pageshow', update);
    update();
});
