import { cents, display } from './advance-money.js';

const form = document.querySelector('[data-event-form]');

if (form) {
    const field = (name) => form.elements.namedItem(name);
    const preview = form.querySelector('.fund-preview');
    const limits = [...form.querySelectorAll('[data-event-limit]')];
    const today = form.dataset.today;

    function updatePreview() {
        const start = field('starts_on').value;
        const end = field('ends_on').value;
        field('ends_on').min = start || '1000-01-01';
        let state = 'Presupuesto total';
        if (start && end && start <= end) {
            state = today < start ? 'Planificado' : today > end ? 'Finalizado' : 'En curso';
        }

        preview.style.setProperty('--fund-color', field('color').value);
        for (const icon of preview.querySelectorAll('[data-event-icon]')) {
            icon.hidden = icon.dataset.eventIcon !== field('icon').value;
        }
        preview.querySelector('[data-event-name]').textContent = field('name').value.trim() || 'Tu evento';
        preview.querySelector('[data-event-state]').textContent = state;
        const total = cents(field('total_limit').value);
        preview.querySelector('[data-event-total]').textContent = total ? display(total) + ' €' : '—';

        const amounts = limits.map((input) => input.value.trim() ? cents(input.value) : 0n);
        const invalid = amounts.includes(null);
        const sum = amounts.reduce((result, value) => result + (value ?? 0n), 0n);
        const excess = !invalid && total && sum > total;
        preview.querySelector('[data-event-distribution]').textContent = invalid ? 'Revisa los importes por categoría.'
            : sum ? display(sum) + ' € en límites por categoría.' : 'Sin límites por categoría.';
        const notice = preview.querySelector('[data-event-notice]');
        notice.hidden = !excess;
        notice.textContent = excess ? 'Los límites suman ' + display(sum - total) + ' € más que el presupuesto total.' : '';
    }

    form.addEventListener('input', updatePreview);
    updatePreview();
}
