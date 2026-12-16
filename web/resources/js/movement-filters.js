document.querySelectorAll('[data-filter-editor]').forEach((form) => {
    const period = form.elements.period;

    function syncDates() {
        const range = period.selectedOptions[0].dataset.preview;
        form.querySelector('[data-period-preview]').textContent = range ? 'Si lo abres hoy · ' + range : '';
        form.querySelector('[data-period-help]').textContent = range
            ? 'El periodo se recalcula al abrir el filtro según la hora de Madrid.'
            : 'Estas fechas se mantendrán cada vez que abras el filtro.';

        form.querySelectorAll('[data-period]').forEach((field) => {
            const active = field.dataset.period === period.value;
            const input = field.querySelector('input');
            field.hidden = !active;
            input.disabled = !active;
            input.required = active;
        });
    }

    period.addEventListener('change', syncDates);
    window.addEventListener('pageshow', syncDates);
    syncDates();
});
