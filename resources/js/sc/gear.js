function setOpen(slot, open) {
    slot.classList.toggle('open', open);
    slot.querySelector('.gear-ico')?.setAttribute('aria-expanded', String(open));
}

document.addEventListener('click', (event) => {
    const slot = event.target.closest?.('.gear-ico[aria-expanded]')?.closest('.gear-slot');
    document.querySelectorAll('.gear-slot.open').forEach((other) => {
        if (other !== slot) setOpen(other, false);
    });
    if (!slot) return;
    slot.classList.remove('quiet');
    setOpen(slot, !slot.classList.contains('open'));
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
        event.target.closest?.('.gear-ico[aria-expanded]')?.closest('.gear-slot')?.classList.remove('quiet');
        return;
    }
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.gear-slot.open, .gear-slot:hover, .gear-slot:focus-within').forEach((slot) => {
        setOpen(slot, false);
        slot.classList.add('quiet');
    });
});

const leave = (event) => {
    const slot = event.target.closest?.('.gear-slot.quiet');
    if (slot && !slot.contains(event.relatedTarget)) slot.classList.remove('quiet');
};
document.addEventListener('mouseout', leave);
document.addEventListener('focusout', leave);
