const openerOf = (dialog) => document.querySelector(`[data-dialog-open="${dialog.id}"]`);

const outside = (dialog, event) => {
    const box = dialog.getBoundingClientRect();
    return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
};

const isModal = (target) => target instanceof HTMLDialogElement && target.classList.contains('sc-dialog');

let pressedOutside = false;

document.addEventListener('pointerdown', (event) => {
    pressedOutside = isModal(event.target) && outside(event.target, event);
}, true);

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (target === null) return;
    const opener = target.closest('[data-dialog-open]');
    if (opener instanceof HTMLElement) {
        const dialog = document.getElementById(opener.dataset.dialogOpen ?? '');
        if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
        return;
    }
    if (target.closest('[data-dialog-close]')) {
        target.closest('dialog')?.close();
        return;
    }
    if (isModal(target) && pressedOutside && outside(target, event)) target.close();
    pressedOutside = false;
});

document.addEventListener('close', (event) => {
    if (event.target instanceof HTMLDialogElement) openerOf(event.target)?.focus();
}, true);
