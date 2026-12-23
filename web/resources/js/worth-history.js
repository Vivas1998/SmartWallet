document.querySelectorAll('[data-worth-plot]').forEach((plot) => {
    const panel = plot.closest('section');
    const chart = plot.querySelector('[data-worth-canvas]');
    const guide = plot.querySelector('[data-worth-guide]');
    const dot = guide.firstElementChild;
    const tip = plot.querySelector('[data-worth-tip]');
    const points = [...panel.querySelectorAll('[data-worth-point]')].reverse().map((row) => {
        const link = row.querySelector('a');
        return {
            url: link.href, x: Number(row.dataset.x), y: row.dataset.y,
            label: link.textContent + ' · ' + row.lastElementChild.textContent,
        };
    });
    const initial = points.findIndex((point) => point.url === chart.href);
    if (initial < 0) return;
    let active = initial;
    const preview = (index) => {
        active = Math.max(0, Math.min(points.length - 1, index));
        const point = points[active];
        chart.href = point.url;
        chart.setAttribute('aria-label', 'Ver desglose del ' + point.label);
        guide.hidden = false;
        guide.style.left = point.x + '%';
        dot.hidden = point.y === '';
        dot.style.top = point.y + '%';
        tip.textContent = point.label;
        tip.hidden = false;
        tip.style.left = point.x + '%';
        tip.style.transform = 'translateX(-' + point.x + '%)';
        tip.style.top = Number(point.y) < 40 ? '65%' : '5%';
    };
    const reset = () => {
        active = initial;
        chart.href = points[initial].url;
        chart.setAttribute('aria-label', 'Ver desglose del ' + points[initial].label);
        guide.hidden = true;
        tip.hidden = true;
    };
    const locate = (event) => {
        const rect = chart.getBoundingClientRect();
        preview(Math.round((event.clientX - rect.left) / rect.width * (points.length - 1)));
    };
    chart.addEventListener('pointermove', locate);
    chart.addEventListener('pointerdown', locate);
    chart.addEventListener('click', (event) => {
        if (event.detail > 0) locate(event);
    });
    chart.addEventListener('pointerleave', () => {
        if (!chart.matches(':focus-visible')) reset();
    });
    chart.addEventListener('focus', () => preview(active));
    chart.addEventListener('blur', reset);
    chart.addEventListener('keydown', (event) => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const positions = { ArrowLeft: active - 1, ArrowRight: active + 1, Home: 0, End: points.length - 1 };
        if (event.key === 'Escape') reset();
        if (!Object.hasOwn(positions, event.key)) return;
        event.preventDefault();
        preview(positions[event.key]);
    });
    panel.querySelector('[data-worth-hint]').hidden = false;
});
