document.querySelectorAll('[data-pulse]').forEach((root) => {
    const buttons = root.querySelectorAll('[data-pulse-window]');
    const panels = root.querySelectorAll('[data-pulse-panel]');
    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            buttons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            panels.forEach((panel) => {
                panel.hidden = panel.dataset.pulsePanel !== button.dataset.pulseWindow;
            });
        });
    });
});
