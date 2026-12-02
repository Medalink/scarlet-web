import { clock, fight, offset } from './dungeon-model.js';

export const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined) {
        node.textContent = text;
    }
    return node;
};

export const setText = (node, text) => {
    if (node && node.textContent !== text) {
        node.textContent = text;
    }
};

export const staticBosses = (figures) =>
    figures.flatMap((fig, floor) =>
        [...fig.querySelectorAll('.floor-pin')].map((pin) => ({
            name: pin.getAttribute('title') ?? '', floor, x: parseFloat(pin.style.left) * 10, y: parseFloat(pin.style.top) * 10,
            t: null, at_s: null, kills: 0, wipes: 0, rate: null, fight_s: null, href: null,
        })),
    );

/** Turns a floor figure into a viewport: the picture moves under a canvas, the pins, a callout and the zoom buttons. */
export const mountView = (fig, idx) => {
    const map = fig.querySelector('.floor-map');
    const img = map.querySelector('img');
    const w = Number(img.getAttribute('width'));
    const h = Number(img.getAttribute('height'));
    map.style.aspectRatio = `${w} / ${h}`;
    Object.assign(img.style, { position: 'absolute', left: '0', top: '0', width: `${w}px`, height: `${h}px`, maxWidth: 'none', transformOrigin: '0 0' });
    const canvas = el('canvas', 'dg-canvas');
    canvas.setAttribute('aria-hidden', 'true');
    const pins = el('div', 'dg-pins');
    const callout = el('div', 'dg-callout');
    callout.hidden = true;
    const hud = el('div', 'dg-hud');
    for (const [action, label, text] of [['in', 'Zoom in', '+'], ['out', 'Zoom out', '−'], ['fit', 'Show the whole map', '⤢']]) {
        const button = el('button', '', text);
        button.type = 'button';
        button.dataset.zoom = action;
        button.setAttribute('aria-label', label);
        hud.append(button);
    }
    const legend = el('div', 'dg-legend');
    for (const [kind, text] of [['kill', 'Active kills'], ['done', 'Cleared'], ['wipe', 'Wipe']]) {
        legend.append(el('span', `dg-key ${kind}`, text));
    }
    map.append(canvas, pins, callout, hud, legend);
    return { idx, fig, map, img, canvas, pins, callout, w, h, across: Number(fig.dataset.across) || null, pinEls: new Map() };
};

export const buildPins = (views, bosses, order, on) => {
    views.forEach((v) => {
        v.pins.replaceChildren();
        v.pinEls.clear();
    });
    order.forEach((i, rank) => {
        const boss = bosses[i];
        const v = views[boss.floor];
        if (!v) {
            return;
        }
        const pin = el('button', 'dg-pin', String(rank + 1));
        pin.type = 'button';
        pin.setAttribute('aria-label', boss.name);
        pin.addEventListener('click', () => on.jump(i));
        pin.addEventListener('pointerenter', () => on.hover(i));
        pin.addEventListener('pointerleave', () => on.hover(-1));
        v.pins.append(pin);
        v.pinEls.set(i, pin);
    });
};

export const buildRail = (rail, bosses, order, duration, jump) => {
    const head = el('div', 'dg-rail-head');
    head.append(el('h3', 'dg-rail-title', 'Bosses'), el('span', 'dg-rail-count'));
    rail.replaceChildren(head);
    const list = el('ol', 'dg-rail-list');
    order.forEach((i, rank) => {
        const boss = bosses[i];
        const button = el('button', 'dg-rail-item');
        button.type = 'button';
        button.dataset.boss = String(i);
        const when = boss.t === null || duration === null ? '' : clock((boss.t / 1000) * duration);
        button.append(el('span', 'dg-rail-n', String(rank + 1)), el('span', 'dg-rail-name', boss.name), el('span', 'dg-rail-time', when));
        const facts = [boss.rate === null ? null : `${boss.rate}% kill`, boss.fight_s === null ? null : fight(boss.fight_s)].filter((f) => f !== null && f !== '–');
        const meta = el('span', 'dg-rail-facts', facts.join(' · '));
        if (boss.wipes > 0) {
            meta.append(el('span', 'dg-rail-wipe', `${facts.length > 0 ? ' · ' : ''}✕ ${boss.wipes} ${boss.wipes === 1 ? 'wipe' : 'wipes'}`));
        }
        if (meta.childNodes.length > 0) {
            button.append(meta);
        }
        button.addEventListener('click', () => jump(i));
        const item = el('li');
        item.append(button);
        list.append(item);
    });
    rail.append(list);
    rail.hidden = bosses.length === 0;
};

export const buildMiles = (miles, bosses, order, wipes, jump) => {
    miles.replaceChildren();
    const place = (node, t) => {
        node.style.left = `calc(var(--thumb) / 2 + (100% - var(--thumb)) * ${t / 1000})`;
        miles.append(node);
    };
    for (const i of order) {
        if (bosses[i].t === null) {
            continue;
        }
        const mark = el('button', 'dg-mile boss');
        mark.type = 'button';
        mark.dataset.boss = String(i);
        mark.title = `${bosses[i].name} ${offset(bosses[i].at_s)}`;
        mark.setAttribute('aria-label', `Jump to ${bosses[i].name}`);
        mark.addEventListener('click', () => jump(i));
        place(mark, bosses[i].t);
    }
    for (const wipe of wipes) {
        if (wipe.t === null) {
            continue;
        }
        const mark = el('span', 'dg-mile wipe');
        mark.title = `Wipe: ${wipe.name}`;
        place(mark, wipe.t);
    }
};
