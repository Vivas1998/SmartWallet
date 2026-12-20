document.querySelectorAll('[data-favorite-fund]').forEach(box => {
    const form = box.closest('form');
    const toggle = () => {
        box.hidden = form.elements.fund_id.disabled = form.elements.type.value !== 'expense';
    };
    form.addEventListener('change', toggle);
    window.addEventListener('pageshow', toggle);
    toggle();
});

document.querySelectorAll('[data-event-payment]').forEach(box => {
    const form = box.closest('form');
    const fields = form.elements;
    const event = fields.event_id;
    const fund = fields.fund_cycle_id;
    const suggest = box.querySelector('[data-event-suggest]');
    const info = box.querySelector('[data-event-info]');
    const tags = [...form.querySelectorAll('[name="tag_ids[]"]')];
    const original = [...event.options].find(option => option.value === fields.event_original?.value);
    let managed;

    function update() {
        const expense = fields.type.value === 'expense';
        box.hidden = event.disabled = !expense;
        const choice = expense && event.value ? event.selectedOptions[0].dataset : null;
        const tag = tags.find(input => input.value === choice?.tag);
        if (managed !== tag) {
            if (managed) {
                managed.checked = managed.dataset.manual === '1';
                managed.disabled = false;
            }
            if (tag) {
                tag.dataset.manual = tag.checked && tag.value !== original?.dataset.tag ? '1' : '0';
                tag.checked = true;
                tag.disabled = true;
            }
            managed = tag;
        }

        suggest.hidden = true;
        info.textContent = '';
        if (!choice) return;
        const date = fields.occurred_on?.value;
        const format = (value) => value.split('-').reverse().join('/');
        const period = choice.start === choice.end ? format(choice.start) : format(choice.start) + ' – ' + format(choice.end);
        const notes = ['#' + choice.label + ' · ' + period + '.'];
        if (date && (date < choice.start || date > choice.end)) {
            notes.push('La compra queda fuera de las fechas del evento y se incluirá igualmente.');
        }
        if (choice.fund && date) {
            const month = date.slice(0, 7);
            const cycle = [...(fund?.options ?? [])].find(({ dataset: data }) =>
                data.fund === choice.fund && month >= data.start && (!data.end || month <= data.end));
            if (!cycle) {
                notes.push('El fondo «' + choice.name + '» no tiene un ciclo disponible para esa fecha.');
            } else if (cycle.value !== fund.value) {
                suggest.hidden = false;
                suggest.textContent = 'Usar el fondo «' + choice.name + '»';
                suggest.value = cycle.value;
            }
        }
        info.textContent = notes.join(' ');
    }

    suggest.addEventListener('click', () => {
        if (suggest.hidden || !fund) return;
        fund.value = suggest.value;
        fund.dispatchEvent(new Event('change', { bubbles: true }));
    });
    form.addEventListener('change', update);
    form.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
});
