const dock = document.querySelector('[data-dl-channels]');
if (dock) {
    const channels = JSON.parse(dock.dataset.dlChannels);
    const pill = document.querySelector('[data-dl-pill]');
    const cta = dock.querySelector('[data-dl-cta]');
    const meta = dock.querySelector('[data-dl-meta]');
    const links = dock.querySelector('[data-dl-links]');
    const arrow = cta ? cta.querySelector('svg') : null;
    const show = (key) => {
        const channel = channels.find((one) => one.key === key);
        if (!channel) {
            return;
        }
        dock.querySelectorAll('[data-dl-ch]').forEach((tab) => {
            const on = tab.dataset.dlCh === key;
            tab.classList.toggle('on', on);
            if (on) {
                tab.setAttribute('aria-current', 'true');
                return;
            }
            tab.removeAttribute('aria-current');
        });
        if (pill) {
            pill.textContent = channel.pill;
            pill.classList.toggle('is-beta', channel.isBeta);
        }
        if (cta) {
            cta.href = channel.href;
            cta.classList.toggle('beta', channel.isBeta);
            cta.textContent = `${channel.buttonLabel} `;
            if (arrow) {
                cta.append(arrow);
            }
        }
        if (meta) {
            meta.textContent = channel.meta;
        }
        if (links) {
            links.replaceChildren(
                ...channel.links.flatMap((link) => {
                    const a = document.createElement('a');
                    a.href = link.href;
                    a.textContent = link.label;
                    return [a, document.createTextNode(' ')];
                }),
            );
        }
    };
    dock.querySelectorAll('[data-dl-ch]').forEach((tab) =>
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            show(tab.dataset.dlCh);
        }),
    );
}

const win = document.querySelector('[data-dl-win]');
if (win) {
    const tabs = win.querySelectorAll('[data-dl-tab]');
    tabs.forEach((tab) =>
        tab.addEventListener('click', () => {
            tabs.forEach((other) => {
                const on = other === tab;
                other.classList.toggle('on', on);
                other.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            win.querySelectorAll('[data-dl-pane]').forEach((pane) => {
                pane.hidden = pane.dataset.dlPane !== tab.dataset.dlTab;
            });
        }),
    );
}

const optin = document.querySelector('[data-dl-optin]');
if (optin) {
    const state = optin.querySelector('[data-dl-optin-state]');
    const note = optin.querySelector('[data-dl-optin-note]');
    optin.addEventListener('click', () => {
        const on = optin.getAttribute('aria-checked') !== 'true';
        optin.setAttribute('aria-checked', on ? 'true' : 'false');
        if (state) {
            state.textContent = on ? 'Uploading: ON' : 'Uploading: OFF';
        }
        if (note) {
            note.textContent = on ? 'Shares only the groups you leave on' : 'Stays 100% on your PC';
        }
    });
}

const copy = document.querySelector('[data-dl-copy]');
if (copy) {
    const state = copy.querySelector('[data-dl-copy-state]');
    let timer = 0;
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(copy.dataset.dlCopy);
        } catch {
            return;
        }
        if (state) {
            state.textContent = 'Copied';
            clearTimeout(timer);
            timer = setTimeout(() => {
                state.textContent = 'Copy';
            }, 1800);
        }
    });
}
