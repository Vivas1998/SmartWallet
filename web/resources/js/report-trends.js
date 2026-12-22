document.querySelectorAll('[data-report-tabs]').forEach((nav) => {
    const links = [...nav.querySelectorAll('a')];
    nav.addEventListener('keydown', (event) => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const index = links.indexOf(event.target);
        if (index < 0) return;
        const positions = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: links.length - 1 };
        if (!Object.hasOwn(positions, event.key)) return;
        event.preventDefault();
        links.at(positions[event.key] % links.length).focus();
    });
});

document.querySelectorAll('[data-report-trend]').forEach((chart) => {
    const picks = chart.querySelector('[data-trend-picks]');
    if (!picks) return;

    const buttons = [...picks.querySelectorAll('button')];
    const points = chart.querySelectorAll('[data-trend-point]');
    const previous = chart.querySelector('[data-trend-prev]');
    const next = chart.querySelector('[data-trend-next]');
    let current = buttons.findIndex((button) => button.getAttribute('aria-pressed') === 'true');

    const select = (index, focus = false) => {
        if (index < 0 || index >= buttons.length) return;
        current = index;
        buttons.forEach((button, position) => {
            const active = position === index;
            button.setAttribute('aria-pressed', String(active));
            button.tabIndex = active ? 0 : -1;
            points[position].hidden = !active;
        });
        previous.setAttribute('aria-disabled', String(index === 0));
        next.setAttribute('aria-disabled', String(index === buttons.length - 1));
        if (focus) buttons[index].focus({ preventScroll: true });
    };

    buttons.forEach((button, index) => {
        button.addEventListener('click', () => select(index));
        button.addEventListener('keydown', (event) => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            const positions = { ArrowLeft: current - 1, ArrowRight: current + 1, Home: 0, End: buttons.length - 1 };
            if (!Object.hasOwn(positions, event.key)) return;
            event.preventDefault();
            select(positions[event.key], true);
        });
    });
    previous.addEventListener('click', () => select(current - 1));
    next.addEventListener('click', () => select(current + 1));
    select(current);
    picks.hidden = false;
    chart.querySelector('[data-trend-footer]').hidden = false;
    chart.querySelector('[data-trend-hint]').hidden = false;
});
