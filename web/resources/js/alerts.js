import Swal from 'sweetalert2/dist/sweetalert2.esm.js';

// Las alertas comparten una única ventana. Un aviso de éxito nunca debe
// cerrar una decisión pendiente, aunque termine una petición en segundo plano.
let confirming = false;
let sending = new WeakSet();
let approvedForm = null;

export function notifySuccess(message) {
    if (confirming || !message) return;

    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        iconHtml: '✓',
        titleText: message,
        showConfirmButton: false,
        showCloseButton: true,
        closeButtonAriaLabel: 'Cerrar aviso',
        timer: 4000,
        timerProgressBar: true,
        customClass: {
            container: 'wallet-notice',
            popup: 'wallet-notice__card',
            title: 'wallet-notice__title',
            icon: 'wallet-notice__icon',
            closeButton: 'wallet-notice__close',
        },
        didOpen(popup) {
            function updateTimer() {
                if (popup !== Swal.getPopup()) return;
                if (popup.matches(':hover, :focus-within')) Swal.stopTimer();
                else Swal.resumeTimer();
            }
            for (const event of ['mouseenter', 'mouseleave', 'focusin', 'focusout']) {
                popup.addEventListener(event, updateTimer);
            }
            updateTimer();
        },
    });
}

function confirmationFor(form, button) {
    if (form.matches('[data-project-transfer]')) {
        const { frequency, start_on: start, concept } = form.elements;
        if (!frequency?.value || start.value >= start.dataset.today) return null;

        return {
            title: `¿Registrar las fechas vencidas de «${concept.value.trim()}»?`,
            text: 'Se anotarán en ambos proyectos las transferencias vencidas desde el inicio de la serie. Si hay muchas, se procesarán por lotes.',
            label: 'Registrar en ambos proyectos',
            tone: 'warning',
        };
    }

    const data = button?.hasAttribute('data-confirm') ? button.dataset : form.dataset;
    if (!data.confirm) return null;
    const choice = data.confirmChoice && form.elements.namedItem(data.confirmChoice)?.selectedOptions?.[0];
    return {
        title: data.confirm,
        text: choice
            ? data.confirmMessage.replace(':selection', () => choice.textContent.trim())
            : data.confirmMessage,
        label: data.confirmLabel,
        tone: data.confirmTone || 'warning',
    };
}

export async function confirmDiscard(title, text) {
    if (confirming) return false;
    confirming = true;
    try {
        return await ask({ title, text, label: 'Descartar y continuar', tone: 'warning' });
    } finally {
        confirming = false;
    }
}

async function ask({ title, text, label, tone }) {
    const result = await Swal.fire({
        titleText: title,
        text,
        icon: tone === 'info' ? 'info' : 'warning',
        iconColor: 'var(--dialog-accent)',
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        confirmButtonText: label,
        reverseButtons: true,
        focusCancel: true,
        returnFocus: true,
        heightAuto: false,
        buttonsStyling: false,
        customClass: {
            container: 'wallet-dialog',
            popup: `wallet-dialog__card wallet-dialog__card--${tone}`,
            icon: 'wallet-dialog__icon',
            title: 'wallet-dialog__title',
            htmlContainer: 'wallet-dialog__message',
            actions: 'wallet-dialog__actions',
            cancelButton: 'button button--secondary',
            confirmButton: 'button wallet-dialog__confirm',
        },
    });
    return result.isConfirmed;
}

document.addEventListener('submit', async (event) => {
    if (event.defaultPrevented) return;
    const { target: form, submitter } = event;
    if (!form.matches('[data-confirm], [data-project-transfer]') && !form.querySelector('[data-confirm]')) return;

    if (sending.has(form) || (confirming && form !== approvedForm)) {
        event.preventDefault();
        return;
    }

    const question = form === approvedForm ? null : confirmationFor(form, submitter);
    if (!question) {
        sending.add(form);
        // El aviso de cambios sin guardar al ordenar categorías puede
        // cancelar la navegación. En ese caso hay que permitir reintentar.
        window.addEventListener('beforeunload', (leaving) => {
            if (leaving.defaultPrevented) sending.delete(form);
        }, { once: true });
        return;
    }

    event.preventDefault();
    confirming = true;
    try {
        if (!await ask(question) || !form.isConnected) return;
        // requestSubmit conserva la validación, formnovalidate y el valor del
        // botón pulsado en formularios con varias acciones (actualizar/retirar).
        approvedForm = form;
        form.requestSubmit(submitter ?? undefined);
    } finally {
        approvedForm = null;
        confirming = false;
    }
});

window.addEventListener('pageshow', () => { sending = new WeakSet(); });

const status = document.querySelector('[data-success-notice]');
if (status) {
    notifySuccess(status.textContent.trim());
    status.hidden = true;
}
