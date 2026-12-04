const euros = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' });
const money = cents => euros.format(cents / 100);
function cents(value) {
    const normalized = value.includes(',') || /^\d{1,3}(\.\d{3})+$/.test(value)
        ? value.replaceAll('.', '').replace(',', '.') : value;
    return Math.round(Number(normalized) * 100);
}

document.querySelectorAll('[data-loan-form]').forEach(form => {
    const fields = form.elements;
    const output = form.querySelector('[data-estimate]');
    function refresh() {
        const origin = fields.origin?.value;
        form.querySelectorAll('[data-origin]').forEach(group => {
            group.hidden = group.dataset.origin !== origin;
            group.querySelectorAll('input').forEach(input => { input.disabled = group.hidden; });
        });
        for (const option of fields.subcategory_id.options) {
            option.hidden = option.disabled = !!option.value && option.dataset.parent !== fields.category_id.value;
            if (option.disabled && option.selected) fields.subcategory_id.value = '';
        }
        const balance = origin ? cents(fields[origin === 'new' ? 'original' : 'opening'].value) : Number(output.dataset.balance);
        const months = Number(fields.months.value);
        const rate = Number(fields.rate.value.replace(',', '.')) / 1200;
        const unchanged = months === Number(output.dataset.months) && Math.round(rate * 1200000) === Number(output.dataset.rate);
        const calculated = rate ? balance * rate / -Math.expm1(-months * Math.log1p(rate)) : balance / months;
        let payment = unchanged ? Number(output.dataset.payment) : Math.max(Math.round(balance * rate) + 1, Math.round(calculated));
        if (fields.custom_payment.value) payment = cents(fields.custom_payment.value);
        output.value = balance > 0 && months > 0 && Number.isFinite(payment) ? money(payment) : '—';
    }
    form.addEventListener('input', refresh);
    refresh();
});

document.querySelectorAll('[data-loan-payment]').forEach(form => {
    const fields = form.elements;
    const extra = fields.kind.value === 'extra';
    const output = form.querySelector('[data-payment-preview]');
    const all = form.querySelector('[data-pay-all]');
    function refresh() {
        const amount = cents(fields.amount.value);
        const fee = fields.fee.value || !extra ? cents(fields.fee.value)
            : Number(form.dataset.fixedFee) + Math.round(amount * Number(form.dataset.feeRate) / 100000);
        const cost = cents(fields.interest.value) + fee;
        const capital = extra ? amount : amount - cost;
        const mode = extra ? (fields.include_capital.checked ? 'full' : 'cost') : form.dataset.mode;
        const budget = mode === 'full' ? capital + cost : mode === 'cost' ? cost : 0;
        output.value = capital > 0 && Number.isFinite(cost)
            ? 'Cargo de ' + money(capital + cost) + ' · Capital ' + money(capital) + ' · Comisión ' + money(fee) + ' · Presupuesto ' + money(budget)
            : 'Introduce el importe y revisa el desglose antes de confirmar.';
    }
    if (all) {
        all.hidden = false;
        all.addEventListener('click', () => {
            fields.amount.value = all.dataset.payAll;
            refresh();
        });
    }
    form.addEventListener('input', refresh);
    refresh();
});
