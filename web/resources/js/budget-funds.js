import { cents, display } from './advance-money.js';

const monthNumber = value => {
    const [year, month] = value.split('-').map(Number);
    return year * 12 + month - 1;
};

document.querySelectorAll('[data-fund-form]').forEach(form => {
    const fields = form.elements;
    const find = name => form.querySelector('[data-fund-' + name + ']');
    const children = [...fields.subcategory_id.options].slice(1);
    const quota = find('quota');
    const description = find('description');
    const notice = find('notice');

    function filterChildren() {
        const previous = fields.subcategory_id.value;
        const eligible = children.filter(option => option.dataset.parent === fields.category_id.value);
        fields.subcategory_id.replaceChildren(fields.subcategory_id.options[0], ...eligible);
        fields.subcategory_id.value = eligible.some(option => option.value === previous) ? previous : '';
        fields.subcategory_id.disabled = !eligible.length;
    }

    function preview() {
        const custom = fields.frequency.value === 'custom';
        const once = fields.frequency.value === 'once';
        find('custom').hidden = !custom;
        fields.interval_months.disabled = !custom;
        fields.interval_months.required = custom;
        find('renew').hidden = once;
        fields.auto_renew.disabled = once;
        find('name').textContent = fields.namedItem('name').value.trim() || 'Tu fondo';
        form.style.setProperty('--fund-color', fields.color.value);
        for (const icon of form.querySelectorAll('[data-fund-icon]')) {
            icon.hidden = icon.dataset.fundIcon !== fields.icon.value;
        }

        const target = cents(fields.target.value);
        const opening = cents(fields.opening.value || '0');
        const fixed = fields.monthly.value ? cents(fields.monthly.value) : null;
        const start = fields.start_month.value;
        const due = fields.due_on.value;
        fields.due_on.min = start ? start + '-01' : '';
        quota.textContent = '—';
        notice.hidden = true;
        description.textContent = 'Indica el objetivo y las fechas para calcular la cuota.';

        if (!target || opening === null || (fields.monthly.value && !fixed)) {
            if (fields.target.value) {
                description.textContent = 'Revisa los importes y utiliza hasta dos decimales.';
            }
            return;
        }
        const pending = target - opening - BigInt(form.dataset.counted);
        if (opening > target || pending < 0n) {
            description.textContent = 'El objetivo debe cubrir el dinero ya reservado y los gastos sin cubrir.';
            return;
        }
        if (!start || !due) return;
        if (due < fields.due_on.min) {
            description.textContent = 'El vencimiento es anterior al inicio del ciclo.';
            return;
        }
        if (!pending) {
            quota.textContent = '0,00 €';
            description.textContent = 'Ya has cubierto el objetivo.';
            return;
        }
        const first = Math.max(monthNumber(form.dataset.next || start), monthNumber(start));
        const count = monthNumber(due) - first + 1;
        if (!Number.isInteger(count) || count < 1) {
            description.textContent = 'No quedan meses para reservar antes del vencimiento.';
            return;
        }
        const months = BigInt(count);
        const suggested = (pending + months - 1n) / months;
        const amount = fixed ?? suggested;
        quota.textContent = display(amount > pending ? pending : amount) + ' €';
        description.textContent = display(pending) + ' € por reservar en ' + count + (count === 1 ? ' mes.' : ' meses.');
        if (amount * months < pending) {
            notice.textContent = 'Con esa cuota faltarán ' + display(pending - amount * months) + ' € al vencer. Cuota sugerida de ' + display(suggested) + ' €.';
            notice.hidden = false;
        } else if (fixed && amount * months > pending) {
            description.textContent += ' La última cuota se ajustará al pendiente.';
        }
        if (first < monthNumber(form.dataset.current)) {
            description.textContent += ' Se recuperarán las cuotas de meses anteriores con sus fechas originales.';
        }
    }

    fields.category_id.addEventListener('change', filterChildren);
    form.addEventListener('input', preview);
    form.addEventListener('change', preview);
    filterChildren();
    preview();
});
