const sidebar = document.querySelector('[data-navigation]');
if (sidebar) setupNavigation(sidebar);

function setupNavigation(sidebar) {
    const dialog = document.getElementById('navigation-dialog');
    const triggers = document.querySelectorAll('[data-open-navigation]');
    const closeButton = sidebar.querySelector('[data-close-navigation]');
    const picker = sidebar.querySelector('[data-project-switcher]');
    const popovers = sidebar.querySelectorAll('[data-popover]');
    const groups = sidebar.querySelectorAll('[data-nav-group]');
    const mobile = window.matchMedia('(max-width: 1023px)');
    const preferences = new Map();

    function key(group) {
        const mode = mobile.matches ? 'mobile' : 'desktop';
        return `smartwallet.navigation.${sidebar.dataset.navigation}.${mode}.${group.dataset.navGroup}`;
    }

    function restoreGroups() {
        for (const group of groups) {
            let saved = preferences.get(key(group));
            try {
                saved ??= localStorage.getItem(key(group));
            } catch {
                // El menú sigue funcionando si el navegador bloquea el almacenamiento.
            }
            const initial = !mobile.matches && group.dataset.navGroup === 'finance';
            group.open = !!group.querySelector('[aria-current]') || (saved == null ? initial : saved === 'open');
        }
    }

    for (const group of groups) {
        // Solo guardamos decisiones explícitas, nunca la apertura automática de la sección activa.
        group.querySelector('summary').addEventListener('click', (event) => {
            event.preventDefault();
            group.open = !group.open;
            const value = group.open ? 'open' : 'closed';
            preferences.set(key(group), value);
            try {
                localStorage.setItem(key(group), value);
            } catch {
                // Conservamos la elección durante esta visita.
            }
        });
    }

    function dismissPopovers(outside) {
        for (const popover of popovers) {
            if (!popover.contains(outside)) popover.open = false;
        }
    }

    function showCurrentLink() {
        const current = sidebar.querySelector('.sidebar__nav [aria-current]');
        if (current?.getClientRects().length) current.scrollIntoView({ block: 'nearest' });
    }

    function closeMenu() {
        dismissPopovers(null);
        if (!dialog.open) return;
        dialog.close();
        dialog.after(sidebar);
        for (const trigger of triggers) trigger.setAttribute('aria-expanded', 'false');
    }

    for (const trigger of triggers) {
        trigger.addEventListener('click', () => {
            // El mismo menú pasa al diálogo nativo, que aísla el foco y lo devuelve al cerrar.
            dialog.append(sidebar);
            dialog.showModal();
            trigger.setAttribute('aria-expanded', 'true');
            showCurrentLink();
            picker.open = trigger.dataset.openNavigation === 'projects';
            (picker.open ? picker.querySelector('summary') : closeButton).focus();
        });
    }

    closeButton.addEventListener('click', closeMenu);
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeMenu();
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeMenu();
    });
    sidebar.addEventListener('click', (event) => {
        if (event.target.closest('a') && !event.ctrlKey && !event.metaKey && !event.shiftKey) closeMenu();
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-open-navigation]')) dismissPopovers(event.target);
    });
    document.addEventListener('focusin', (event) => dismissPopovers(event.target));
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const open = sidebar.querySelector('[data-popover][open]');
        if (!open) return;
        event.preventDefault();
        open.open = false;
        open.querySelector('summary').focus();
    });
    mobile.addEventListener('change', () => {
        closeMenu();
        restoreGroups();
        showCurrentLink();
    });
    window.addEventListener('pagehide', closeMenu);
    restoreGroups();
    document.documentElement.classList.add('navigation-ready');
    showCurrentLink();
}
