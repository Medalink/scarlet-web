import { routeArt } from './sc/route-art.js';
import { svg } from './sc/dom.js';

const STRANGLETHORN = { map: 1434, frame: [0, 0, 1, 1] };
const ROUTE = [
    [0.14, 0.82], [0.2, 0.74], [0.26, 0.68], [0.32, 0.6], [0.38, 0.55], [0.44, 0.58], [0.5, 0.5], [0.56, 0.44],
    [0.61, 0.36], [0.66, 0.4], [0.62, 0.5], [0.58, 0.58], [0.64, 0.64], [0.72, 0.6], [0.78, 0.52], [0.82, 0.42],
    [0.86, 0.3], [0.9, 0.22],
];
const AIR_FROM = 0.84;
const QUEST_AT = 0.8;
const KILLS_AT = [0.03, 0.07, 0.11, 0.15, 0.21, 0.25, 0.29, 0.33, 0.37, 0.41, 0.45, 0.48, 0.66, 0.7, 0.74, 0.77];
const ROUTE_W = 300;
const ROUTE_H = 200;
const STAGE_BOX_RATIO = 1.5;
const ZONE_RATIO = 1.5;
const BOX_TOP = -0.06;
const BOX_TOP_NARROW = 0.24;
const WIDE = 1024;
const BOX_RIGHT = 0.12;
const TICK_MS = 1000;
const STREAM_MS = 1800;
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');

function paintArt(layer, box, card, onDrawn) {
    layer.setAttribute('viewBox', `0 0 ${card.w} ${card.h}`);
    routeArt(layer, STRANGLETHORN, box, card)
        .then(() => {
            if (onDrawn && layer.querySelector('[data-tile]')) {
                onDrawn();
            }
        })
        .catch(() => {});
}

function stage() {
    const root = document.querySelector('.dl-stage');
    const layer = root && root.querySelector('[data-dl-art]');
    if (!layer) {
        return;
    }
    let sized = '';
    new ResizeObserver(() => {
        const w = root.clientWidth;
        const h = root.clientHeight;
        const size = `${w}x${h}`;
        if (size === sized || w === 0) {
            return;
        }
        sized = size;
        const boxH = h * STAGE_BOX_RATIO;
        const boxW = boxH * ZONE_RATIO;
        const box = { left: w - boxW * (1 - BOX_RIGHT), top: h * (w < WIDE ? BOX_TOP_NARROW : BOX_TOP), w: boxW, h: boxH };
        paintArt(layer, box, { w, h }, () => layer.classList.add('is-on'));
    }).observe(root);
}

function at(fraction) {
    const scaled = Math.min(1, Math.max(0, fraction)) * (ROUTE.length - 1);
    const index = Math.min(ROUTE.length - 2, Math.floor(scaled));
    const mix = scaled - index;
    const [x0, y0] = ROUTE[index];
    const [x1, y1] = ROUTE[index + 1];
    return [(x0 + (x1 - x0) * mix) * ROUTE_W, (y0 + (y1 - y0) * mix) * ROUTE_H];
}

function leg(from, to) {
    const steps = Math.max(2, Math.ceil((to - from) * 80));
    const points = Array.from({ length: steps + 1 }, (_, i) => at(from + ((to - from) * i) / steps));
    return points.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
}

function drawRoute(route) {
    const [qx, qy] = at(QUEST_AT);
    const [hx, hy] = at(1);
    const line = (d, attrs) => svg('path', { d, fill: 'none', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', ...attrs });
    route.replaceChildren(
        line(leg(0, AIR_FROM), { stroke: 'rgba(16,16,18,0.65)', 'stroke-width': 5.5 }),
        line(leg(AIR_FROM, 1), { stroke: 'rgba(16,16,18,0.65)', 'stroke-width': 5.5 }),
        line(leg(0, AIR_FROM), { stroke: 'var(--accent)', 'stroke-width': 2.4 }),
        line(leg(AIR_FROM, 1), { stroke: 'var(--m-flight)', 'stroke-width': 2.4, 'stroke-dasharray': '5 5' }),
        ...KILLS_AT.map((kill) => {
            const [x, y] = at(kill);
            return svg('circle', { cx: x.toFixed(1), cy: y.toFixed(1), r: 4.4, fill: 'none', stroke: 'var(--soft)', 'stroke-width': 1.2 });
        }),
        svg('rect', { x: (qx - 3.6).toFixed(1), y: (qy - 3.6).toFixed(1), width: 7.2, height: 7.2, transform: `rotate(45 ${qx.toFixed(1)} ${qy.toFixed(1)})`, fill: 'var(--s-quest)' }),
        svg('circle', { cx: hx.toFixed(1), cy: hy.toFixed(1), r: 4, fill: 'var(--accent)', stroke: 'var(--ink)', 'stroke-width': 1.6 }),
    );
}

function clockText(seconds) {
    const part = (n) => String(n).padStart(2, '0');
    return `${part(Math.floor(seconds / 60))}:${part(seconds % 60)}`;
}

function liveTape(win) {
    const live = win.querySelector('[data-dl-live]');
    const clock = win.querySelector('[data-dl-clock]');
    if (!live || !clock || reduced.matches) {
        return;
    }
    const lines = JSON.parse(live.dataset.dlTape);
    const [minutes, rest] = clock.textContent.split(':').map(Number);
    let seconds = minutes * 60 + rest;
    let next = 0;
    let timers = [];
    const append = () => {
        const row = document.createElement('p');
        row.className = 'is-new';
        row.textContent = `${clockText(seconds)} ${lines[next]}`;
        next = (next + 1) % lines.length;
        live.append(row);
        while (live.children.length > 4) {
            live.children[1].remove();
        }
    };
    const start = () => {
        if (timers.length) {
            return;
        }
        timers = [
            setInterval(() => {
                seconds += 1;
                clock.textContent = clockText(seconds);
            }, TICK_MS),
            setInterval(append, STREAM_MS),
        ];
    };
    const stop = () => {
        timers.forEach(clearInterval);
        timers = [];
    };
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    if (!document.hidden) {
        start();
    }
}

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
    const map = win.querySelector('.dl-map');
    const layer = win.querySelector('[data-dl-map-art]');
    const route = win.querySelector('[data-dl-route]');
    let trailShown = false;
    let trailSized = '';
    const paintTrail = () => {
        const card = { w: map.clientWidth, h: map.clientHeight };
        const size = `${card.w}x${card.h}`;
        if (!trailShown || size === trailSized || card.w === 0) {
            return;
        }
        trailSized = size;
        const scale = Math.min(card.w / ROUTE_W, card.h / ROUTE_H);
        const box = { w: ROUTE_W * scale, h: ROUTE_H * scale };
        paintArt(layer, { left: (card.w - box.w) / 2, top: (card.h - box.h) / 2, ...box }, card);
    };
    const showTrail = () => {
        if (trailShown || !map || !layer || !route) {
            return;
        }
        trailShown = true;
        drawRoute(route);
        paintTrail();
        new ResizeObserver(paintTrail).observe(map);
    };
    tabs.forEach((tab) =>
        tab.addEventListener('click', () => {
            tabs.forEach((other) => {
                const on = other === tab;
                other.classList.toggle('on', on);
                other.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            win.querySelectorAll('[data-dl-pane]').forEach((pane) => {
                const off = pane.dataset.dlPane !== tab.dataset.dlTab;
                pane.classList.toggle('is-off', off);
                pane.inert = off;
            });
            if (tab.dataset.dlTab === 'trail') {
                showTrail();
            }
        }),
    );
    liveTape(win);
}

stage();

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
