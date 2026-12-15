import { cents, display } from './advance-money.js';

const money = value => display(value) + ' €';

document.querySelectorAll('[data-settlement]').forEach((form) => {
    const field = name => form.elements.namedItem(name);
    const kind = form.dataset.settlement;
    const pending = BigInt(form.dataset.pending);
    const amount = field('amount');
    const date = field('occurred_on');
    const distribution = field('distribution');
    const rows = [...form.querySelectorAll('[data-part]')].map(row => ({
        row,
        limit: BigInt(row.dataset.available),
        input: row.querySelector('input'),
        automatic: row.querySelector('[data-auto]'),
        manual: row.querySelector('[data-manual]'),
        left: row.querySelector('[data-left]'),
    }));
    const budget = form.querySelector('[data-budget]');
    const category = field('category_id');
    const subcategory = field('subcategory_id');
    const warning = form.querySelector('#settlement-warning');
    const preview = form.querySelector('[data-preview]');
    const effect = form.querySelector('[data-effect]');

    const updateBudget = (value) => {
        if (!budget) return;
        const enabled = kind === 'asumir' || field('consume_budget').checked;
        budget.hidden = budget.disabled = !enabled;
        for (const option of subcategory.options) {
            const other = !!option.value && option.dataset.parent !== category.value;
            option.disabled = option.hidden = other;
            if (other && option.selected) subcategory.value = '';
        }
        let text = 'El presupuesto y las cuentas se mantienen.';
        if (enabled) {
            const [year, month] = field('budget_month').value.split('-');
            const path = category.selectedOptions[0]?.text + (subcategory.value ? ' / ' + subcategory.selectedOptions[0].text : '');
            text = value && category.value && month
                ? 'Se imputarán ' + money(value) + ' a ' + path + ' en ' + month + '/' + year + '. El saldo bancario se mantiene.'
                : 'Indica el importe, la categoría y el mes del presupuesto. El saldo bancario se mantiene.';
        }
        effect.textContent = text;
    };

    const update = () => {
        const value = cents(amount.value);
        const manual = distribution?.value === 'manual';
        let message = '';
        let applied = 0n;
        if (!value) message = 'Indica un importe positivo con hasta dos decimales.';
        if (distribution) {
            form.querySelector('[data-manual-hint]').hidden = !manual;
            for (const part of rows) {
                const eligible = part.row.dataset.start <= date.value;
                part.manual.hidden = part.input.disabled = !manual || !eligible;
                part.automatic.hidden = !part.manual.hidden;
                if (!eligible) {
                    part.automatic.textContent = 'Pago posterior';
                    part.left.textContent = 'Fuera del reparto';
                    continue;
                }
                const room = value && value > applied ? value - applied : 0n;
                const used = manual
                    ? (part.input.value.trim() ? cents(part.input.value) : 0n)
                    : (room < part.limit ? room : part.limit);
                part.automatic.textContent = value ? money(used ?? 0n) : '—';
                if (used === null || used > part.limit) {
                    part.left.textContent = 'Máximo ' + money(part.limit);
                    message ||= 'Revisa los importes de cada gasto. Respeta su pendiente y utiliza hasta dos decimales.';
                    continue;
                }
                part.left.textContent = 'Quedan ' + money(part.limit - used);
                applied += used;
            }
            if (!applied) message ||= 'Aplica al menos un adelanto disponible en la fecha elegida.';
            if (applied > value) message ||= 'El reparto supera la aportación total.';
        } else {
            applied = value ?? 0n;
            if (applied > pending) message = 'El máximo es ' + money(pending) + '.';
            if (kind === 'pay') {
                const start = field('financial_account_id').selectedOptions[0]?.dataset.start;
                date.min = start > form.dataset.start ? start : form.dataset.start;
            }
        }
        updateBudget(message ? null : value);
        amount.setCustomValidity(message);
        warning.textContent = message;
        warning.hidden = !message || (!amount.value && !applied);
        preview.hidden = !!message;
        if (message) return;

        preview.querySelector('[data-applied]').textContent = money(applied);
        preview.querySelector('[data-remaining]').textContent = money(pending - applied);
        if (kind !== 'pay') preview.querySelector('[data-due]').textContent = money(value - applied);
    };

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
});
