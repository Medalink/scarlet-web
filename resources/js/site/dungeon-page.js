const hero = document.querySelector('[data-dungeon-replay]');
const tabs = document.querySelector('[data-dungeon-tabs]');

const action = (cell, label, event, detail) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dg-link';
    button.textContent = label;
    button.addEventListener('click', () => hero.dispatchEvent(new CustomEvent(event, { detail })));
    cell.append(' ', button);
};

const decorate = (ready) => {
    document.querySelectorAll('tr[data-boss]').forEach((row) => {
        if (ready.bosses.has(row.dataset.boss)) {
            action(row.cells[0], 'Focus', 'dungeon:focus', row.dataset.boss);
        }
    });
    document.querySelectorAll('tr[data-npc]').forEach((row) => {
        if (ready.creatures.has(Number(row.dataset.npc))) {
            action(row.cells[0], 'Show on map', 'dungeon:creature', Number(row.dataset.npc));
        }
    });
};

if (hero) {
    if (hero.dungeonReady) {
        decorate(hero.dungeonReady);
    }
    hero.addEventListener('dungeon:ready', (event) => decorate(event.detail), { once: true });
}

if (tabs) {
    const buttons = [...tabs.querySelectorAll('[role="tab"]')];
    const panels = buttons.map((button) => document.getElementById(button.getAttribute('aria-controls')));
    const show = (button, focus = false) => {
        buttons.forEach((other, i) => {
            const on = other === button;
            other.setAttribute('aria-selected', String(on));
            other.classList.toggle('on', on);
            other.tabIndex = on ? 0 : -1;
            panels[i].hidden = !on;
        });
        if (focus) {
            button.focus();
        }
    };
    const choose = (button, focus = false) => {
        show(button, focus);
        window.dispatchEvent(new Event('resize'));
    };
    buttons.forEach((button, i) => {
        button.addEventListener('click', () => choose(button));
        button.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            if (step !== undefined) {
                choose(buttons[(i + step + buttons.length) % buttons.length], true);
            }
        });
    });
    const tabForHash = (hash) => {
        const id = hash.startsWith('#') ? hash.slice(1) : '';
        if (!id) {
            return -1;
        }
        return panels.findIndex((panel) => panel.id === id || panel.querySelector(`#${CSS.escape(id)}`) !== null);
    };
    const syncHash = () => {
        const idx = tabForHash(location.hash);
        if (idx >= 0) {
            choose(buttons[idx]);
        }
    };
    const wanted = tabForHash(location.hash);
    show(buttons[Math.max(0, wanted)]);
    if (wanted > 0) {
        window.addEventListener('load', () => window.dispatchEvent(new Event('resize')), { once: true });
    }
    window.addEventListener('hashchange', syncHash);

    const critters = tabs.querySelector('[data-critter-toggle]');
    if (critters) {
        const box = critters.querySelector('input');
        const apply = () => document.querySelectorAll('tr[data-critter="1"]').forEach((row) => {
            row.hidden = box.checked;
        });
        critters.hidden = false;
        box.addEventListener('change', apply);
        apply();
    }

    tabs.querySelectorAll('[data-wing-rows] tr').forEach((row) => {
        const link = row.querySelector('a');
        if (link) {
            row.classList.add('dg-pick');
            row.addEventListener('click', (event) => {
                if (!event.target.closest('a')) {
                    location.href = link.href;
                }
            });
        }
    });
}
