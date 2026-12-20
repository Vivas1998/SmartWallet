import { cents, display } from './advance-money.js';

document.querySelectorAll('[data-reimbursement]').forEach((form) => {
    const total = BigInt(form.dataset.reimbursement);
    const fields = form.elements;
    const budget = form.querySelector('[data-budget]');
    const refresh = () => {
        const manual = fields.distribution.value === 'manual';
        let left = total;
        let invalid = false;
        form.querySelectorAll('[data-party]').forEach((row) => {
            const active = row.dataset.party === fields.party_id.value;
            row.hidden = !active;
            const input = row.querySelector('input');
            input.disabled = !active || !manual;
            input.parentElement.hidden = !manual;
            const auto = row.querySelector('[data-auto]');
            auto.hidden = manual;
            if (!active) return;

            const available = BigInt(row.dataset.remaining);
            const share = manual ? (input.value.trim() ? cents(input.value) : 0n) : (available < left ? available : left);
            if (share === null || share > available) invalid = true;
            if (share !== null) left -= share;
            if (!manual) auto.textContent = display(share) + ' €';
        });
        form.querySelector('[data-total]').textContent = invalid ? 'Revisa los importes y los pendientes.'
            : left > 0n ? 'Faltan por repartir ' + display(left) + ' €.'
                : left < 0n ? 'Sobran ' + display(-left) + ' € en el reparto.'
                    : 'Reparto completo · ' + display(total) + ' €';
        budget.hidden = budget.disabled = !fields.consume_budget.checked;
        fields.subcategory_id.querySelectorAll('[data-parent]').forEach((option) => {
            option.disabled = option.hidden = option.dataset.parent !== fields.category_id.value;
            if (option.disabled && option.selected) fields.subcategory_id.value = '';
        });
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
});
