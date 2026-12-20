import { cents, display } from './advance-money.js';

// El servidor vuelve a calcular la cobertura con el proyecto bloqueado al guardar.
document.querySelectorAll('[data-fund-payment]').forEach(box => {
    const form = box.closest('form');
    const fields = form.elements;
    const select = fields.fund_cycle_id;
    const split = box.querySelector('[data-fund-split]');
    const warning = box.querySelector('[data-fund-warning]');
    const refunds = JSON.parse(box.dataset.refunds);
    const warn = (message, invalid = false) => {
        warning.textContent = message;
        warning.hidden = !message;
        select.setCustomValidity(invalid ? message : '');
    };

    const preview = () => {
        const month = fields.occurred_on.value.slice(0, 7);
        const expense = fields.type.value === 'expense';
        box.hidden = select.disabled = !expense;
        split.hidden = true;
        warn('');
        if (!expense) return;

        for (const option of select.options) {
            if (!option.value) continue;
            const outside = month && (month < option.dataset.start || (option.dataset.end && month > option.dataset.end));
            option.hidden = Boolean(outside && !option.selected);
        }

        if (!select.value || !month) return;
        const cycle = select.selectedOptions[0].dataset;
        if (month < cycle.start || (cycle.end && month > cycle.end)) {
            return warn('Elige el ciclo que corresponde al mes del gasto.', true);
        }
        const amount = cents(fields.amount.value);
        const advance = form.querySelector('[data-advance-check]')?.checked
            ? cents(fields.advance_amount.value) : 0n;
        if (!amount || advance === null || advance > amount) return;
        const own = amount - advance;
        if (!own) return warn('Quita el fondo si adelantas el importe completo. Solo puede cubrir tu parte.', true);

        const same = select.value === box.dataset.original;
        const previous = BigInt(box.dataset.covered);
        let covered = own;
        if (same && month === box.dataset.month && own === BigInt(box.dataset.own)) {
            covered = previous;
        } else {
            const balances = JSON.parse(cycle.balances);
            let available = 0n;
            let remaining = own;
            for (const date of Object.keys({ ...balances, ...refunds, [month]: true }).sort()) {
                if (date in balances) available = BigInt(balances[date]);
                if (date < month) continue;
                if (date === month && available < covered) covered = available;
                remaining -= BigInt(refunds[date] ?? 0);
                if (available < remaining && available < covered) covered = available;
            }
            if (cycle.archived === '1' && covered > previous) covered = previous;
        }

        split.querySelector('[data-funded]').textContent = display(covered) + ' €';
        split.querySelector('[data-unfunded]').textContent = display(own - covered) + ' €';
        split.hidden = false;
        if (covered < own) warn('El fondo no cubre toda tu parte. Puedes guardar el gasto y aplicar la diferencia al presupuesto.');
    };

    form.addEventListener('input', preview);
    form.addEventListener('change', preview);
    form.querySelector('[data-advance-max]')?.addEventListener('click', preview);
    window.addEventListener('pageshow', preview);
    preview();
});
