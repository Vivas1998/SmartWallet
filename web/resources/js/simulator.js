function toggleControls(group, visible) {
    group.hidden = !visible;
    group.querySelectorAll('input, select').forEach((field) => { field.disabled = !visible; });
}

function setupEditor(form) {
    const rows = form.querySelector('[data-rows]');
    const add = form.querySelector('[data-add]');
    const start = form.elements.start_month;
    const duration = form.elements.duration_months;
    const source = form.elements.source;
    const result = form.querySelector('#resultado');
    let previousStart = start.value + '-01';

    function updateRow(row, first, last) {
        const kind = row.querySelector('[data-kind]').value;
        const flow = !['loan', 'repayment'].includes(kind);
        const monthly = flow && row.querySelector('[data-frequency]').value === 'monthly';
        const date = row.querySelector('[data-start]');
        const end = row.querySelector('[data-end]');
        if (first && (!date.value || date.value === previousStart)) date.value = first;
        date.min = first;
        date.max = end.max = last;
        end.min = date.value || first;
        row.querySelectorAll('[data-for]').forEach((group) => {
            const type = group.dataset.for;
            toggleControls(group, type === kind || (type === 'flow' && flow) || (type === 'monthly' && monthly));
        });
    }

    function refresh() {
        form.querySelectorAll('[data-source]').forEach((group) => {
            toggleControls(group, group.dataset.source.split(' ').includes(source.value));
        });
        const valid = start.value && start.validity.valid && duration.validity.valid;
        const first = valid ? start.value + '-01' : '';
        const end = valid ? new Date(first + 'T00:00:00Z') : null;
        if (end) end.setUTCMonth(end.getUTCMonth() + Number(duration.value), 0);
        const last = end && Number.isFinite(end.getTime()) ? end.toISOString().slice(0, 10) : '';
        form.querySelector('[data-period]').textContent = last
            ? [first, last].map((day) => day.split('-').reverse().join('/')).join(' – ') : '';
        form.querySelector('[data-empty]').hidden = rows.children.length > 0;
        [...rows.children].forEach((row, i) => {
            row.querySelector('[data-number]').textContent = i + 1;
            row.querySelector('[data-remove]').setAttribute('aria-label', 'Quitar cambio ' + (i + 1));
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/^changes\[\d+\]/, 'changes[' + i + ']');
            });
            updateRow(row, first, last);
        });
        if (first) previousStart = first;
    }

    function markChanged() {
        if (!result) return;
        result.hidden = true;
        form.querySelector('[data-stale]').hidden = false;
    }

    add.addEventListener('click', () => {
        rows.append(form.querySelector('[data-template]').content.cloneNode(true));
        refresh();
        markChanged();
        rows.lastElementChild.querySelector('input').focus();
    });
    rows.addEventListener('click', (event) => {
        const row = event.target.closest('[data-remove]')?.closest('[data-row]');
        if (!row) return;
        const next = row.nextElementSibling?.querySelector('input') || add;
        row.remove();
        refresh();
        markChanged();
        next.focus();
    });
    form.addEventListener('input', (event) => {
        if (!result?.contains(event.target)) markChanged();
    });
    form.addEventListener('change', (event) => {
        if (result?.contains(event.target)) return;
        markChanged();
        refresh();
    });
    refresh();
}

document.querySelectorAll('[data-scenario]').forEach(setupEditor);
document.querySelectorAll('[data-compare]').forEach((form) => {
    const choices = [...form.elements].filter((input) => input.name === 'ids[]');
    function updateSelection() {
        const count = choices.filter((input) => input.checked).length;
        choices.forEach((input) => { input.disabled = !input.checked && count >= 3; });
        form.querySelector('button').disabled = count === 0;
        form.querySelector('[data-count]').textContent = count
            ? count + ' de 3 seleccionados' : 'Selecciona hasta tres para comparar.';
    }
    choices.forEach((input) => input.addEventListener('change', updateSelection));
    window.addEventListener('pageshow', updateSelection);
    updateSelection();
});

document.querySelectorAll('[data-breakdown]').forEach((section) => {
    const unit = section.querySelector('[data-unit]');
    const flow = section.querySelector('[data-flow]');
    function displayTable() {
        section.querySelectorAll('[data-unit-table]').forEach((table) => {
            table.hidden = table.dataset.unitTable !== unit.value;
            table.dataset.mode = flow.value;
        });
    }
    section.addEventListener('change', displayTable);
    displayTable();
});

// El gráfico usa los mismos cierres que la tabla. Los importes exactos conservan los céntimos como enteros.
function formatted(cents) {
    if (!cents) return '—';
    const digits = cents.replace('-', '').padStart(3, '0');
    const units = digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (cents.startsWith('-') ? '-' : '') + units + ',' + digits.slice(-2) + ' €';
}

function setupChart(section) {
    const rows = section.nextElementSibling.querySelectorAll('[data-key][data-series]');
    const points = [...rows].map((row) => row.dataset);
    const months = [...new Set(points.map((point) => point.key))];
    const label = (key) => key.split('-').reverse().join('/');
    const svg = section.querySelector('[data-plot]');
    const metric = section.querySelector('[data-metric]');
    const cursor = section.querySelector('[data-cursor]');
    const series = [...section.querySelectorAll('[data-plan]')].map((card) => ({
        card, points: points.filter((point) => point.series === card.dataset.plan),
    }));
    const x = (index) => months.length === 1 ? 500 : 1000 * index / (months.length - 1);
    const base = (point) => metric.value === 'savings' ? point.without : point.opening;
    const projected = (point) => point[metric.value];
    const draw = (tag, attrs) => {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
        svg.append(node);
        return node;
    };
    let line;

    function selectMonth() {
        const index = Number(cursor.value);
        const month = months[index];
        line.setAttribute('x1', x(index));
        line.setAttribute('x2', x(index));
        section.querySelector('[data-month]').textContent = label(month);
        cursor.setAttribute('aria-valuetext', label(month));
        series.forEach(({ card, points }) => {
            const point = points.find((item) => item.key === month);
            card.querySelector('[data-value]').textContent = point ? formatted(projected(point)) : '—';
            card.querySelector('[data-base]').textContent = point
                ? 'Sin cambios ' + formatted(base(point)) : 'Fuera del periodo';
        });
    }

    function render() {
        svg.replaceChildren();
        const values = points.flatMap((point) => [base(point), projected(point)]).filter(Boolean).map(Number);
        const high = Math.max(0, ...values);
        const low = Math.min(0, ...values);
        const y = (value) => high === low ? 100 : 195 - 190 * (Number(value) - low) / (high - low);
        const scale = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2, notation: 'compact' });
        section.querySelector('[data-high]').textContent = scale.format(high / 100) + ' €';
        section.querySelector('[data-low]').textContent = low === high ? '' : scale.format(low / 100) + ' €';
        draw('line', { x1: 0, x2: 1000, y1: y(0), y2: y(0), class: 'simulator__axis' });
        const drawn = new Map();
        for (const get of [projected, base]) {
            series.forEach(({ card, points }) => {
                const coords = points.filter(get).map((point) => [x(months.indexOf(point.key)), y(get(point))]);
                if (!coords.length) return;
                const path = coords.join(' ');
                if (get === base && drawn.has(path)) {
                    drawn.get(path).setAttribute('class', 'simulator__common');
                    return;
                }
                const style = { class: 'simulator__series--' + (Number(card.dataset.plan) + 1), 'stroke-dasharray': get === base ? '5 5' : 'none' };
                const shape = coords.length === 1
                    ? draw('circle', { ...style, cx: coords[0][0], cy: coords[0][1], r: get === base ? 8 : 4 })
                    : draw('polyline', { ...style, points: path });
                if (get === base) drawn.set(path, shape);
            });
        }
        line = draw('line', { y1: 0, y2: 200, class: 'simulator__cursor' });
        selectMonth();
    }

    cursor.max = months.length - 1;
    cursor.value = cursor.max;
    cursor.disabled = months.length === 1;
    if (months.length > 1) {
        section.querySelector('[data-first]').textContent = label(months[0]);
        section.querySelector('[data-last]').textContent = label(months.at(-1));
    }
    metric.addEventListener('change', render);
    cursor.addEventListener('input', selectMonth);
    svg.addEventListener('click', (event) => {
        const box = svg.getBoundingClientRect();
        cursor.value = Math.round((event.clientX - box.left) / box.width * Number(cursor.max));
        selectMonth();
    });
    render();
}

document.querySelectorAll('[data-evolution]').forEach(setupChart);
