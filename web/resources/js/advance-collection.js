import { cents, display } from './advance-money.js';

document.querySelectorAll('[data-collection]').forEach((form) => {
    const pending = BigInt(form.dataset.pending);
    const amount = form.elements.namedItem('amount');
    const account = form.elements.namedItem('financial_account_id');
    const date = form.elements.namedItem('occurred_on');
    const preview = form.querySelector('[data-collection-preview]');
    const warning = form.querySelector('#collection-warning');
    const maximum = form.querySelector('[data-collection-max]');

    const update = (fill = false) => {
        if (account) {
            const start = account.selectedOptions[0].dataset.start;
            date.min = start > form.dataset.start ? start : form.dataset.start;
        }
        const selected = form.querySelector('[name="income_id"]:checked');
        const available = selected ? BigInt(selected.dataset.available) : pending;
        const limit = available < pending ? available : pending;
        const ready = !!account || !!selected;
        maximum.hidden = !ready;
        if (ready && fill) amount.value = display(limit);

        const value = cents(amount.value);
        let message = '';
        if (!ready) message = 'Selecciona el ingreso que quieres vincular.';
        else if (!value) message = 'Indica un importe mayor que cero con hasta dos decimales.';
        else if (value > limit) message = 'Puedes aplicar como máximo ' + display(limit) + ' €.';

        amount.setCustomValidity(message);
        warning.textContent = message;
        warning.hidden = !message || (!ready && !amount.value);
        preview.hidden = !!message;
        if (message) return;

        preview.querySelector('[data-collected]').textContent = display(value) + ' €';
        preview.querySelector('[data-remaining]').textContent = display(pending - value) + ' €';
        preview.querySelector('[data-ordinary]').textContent = display(selected ? available - value : 0n) + ' €';
    };

    form.querySelectorAll('[name="income_id"]').forEach((radio) => {
        radio.addEventListener('change', () => update(true));
    });
    maximum.addEventListener('click', () => update(true));
    account?.addEventListener('change', () => update());
    amount.addEventListener('input', () => update());
    window.addEventListener('pageshow', () => update());
    update();
});
