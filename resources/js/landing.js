import { svg, text, html, fmt } from './sc/dom.js';
import { paintArt, resizeCanvas, world } from './landing-world.js';

const RED = '#ff2d55';
const SOFT = '#ff6b8e';
const INK = '#141416';
const LIGHT = '#f0f1f3';
const MUTED = '#8a8a93';
const FLIGHT = '#9a7df2';
const QUEST = '#d9b25f';
const BLUE = '#2f9ec4';
const SESSION_MINUTES = 38;
const STRANGLETHORN = 1434;

const ROUTE = [
    [0.14, 0.82], [0.2, 0.74], [0.26, 0.68], [0.32, 0.6], [0.38, 0.55], [0.44, 0.58], [0.5, 0.5], [0.56, 0.44],
    [0.61, 0.36], [0.66, 0.4], [0.62, 0.5], [0.58, 0.58], [0.64, 0.64], [0.72, 0.6], [0.78, 0.52], [0.82, 0.42],
    [0.86, 0.3], [0.9, 0.22],
];
const AIR_FROM = 0.84;
const DEATH_AT = 0.5;
const GHOST_TO = 0.62;
const QUEST_AT = 0.8;
const LEVELS_AT = [0.18, 0.72, 0.82];
const KILLS_AT = [0.03, 0.07, 0.11, 0.15, 0.21, 0.25, 0.29, 0.33, 0.37, 0.41, 0.45, 0.48, 0.66, 0.7, 0.74, 0.77];
const TAPE = [
    [0, 'S Maren-Ashlow Lv 37 Stranglethorn Vale'],
    [0.03, 'LO 4 copper · loot window'],
    [0.18, 'L Level 38 reached'],
    [0.33, 'K Stranglethorn Vale +212 XP'],
    [0.5, 'D Killed in Stranglethorn Vale (3 hits)'],
    [0.62, 'RZ Corpse recovered · 42% HP'],
    [0.72, 'L Level 39 reached'],
    [0.8, 'Q Quest turned in +3,450 XP'],
    [0.82, 'L Level 40 · Feat Summit (Epic)'],
    [0.88, 'TF Flight path to Stormwind'],
];

function seeded(seed) {
    let state = seed;
    return () => {
        state = (state * 1664525 + 1013904223) % 4294967296;
        return state / 4294967296;
    };
}

function safe(name, run) {
    try {
        run();
    } catch (error) {
        console.error(name, error);
    }
}

function clock(fraction) {
    const seconds = Math.round(fraction * SESSION_MINUTES * 60);
    const part = (n) => String(n).padStart(2, '0');
    return `${part(Math.floor(seconds / 60))}:${part(seconds % 60)}`;
}

function at(fraction) {
    const scaled = Math.min(1, Math.max(0, fraction)) * (ROUTE.length - 1);
    const index = Math.min(ROUTE.length - 2, Math.floor(scaled));
    const mix = scaled - index;
    const [x0, y0] = ROUTE[index];
    const [x1, y1] = ROUTE[index + 1];
    return [x0 + (x1 - x0) * mix, y0 + (y1 - y0) * mix];
}

function stroke(context, from, to, width, height, style) {
    const steps = Math.max(2, Math.ceil((to - from) * 80));
    context.beginPath();
    for (let i = 0; i <= steps; i++) {
        const [x, y] = at(from + ((to - from) * i) / steps);
        if (i === 0) context.moveTo(x * width, y * height);
        else context.lineTo(x * width, y * height);
    }
    Object.assign(context, style);
    context.stroke();
}

function drawReplay(state, fraction) {
    const { context, width, height } = state;
    context.clearRect(0, 0, width, height);
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.setLineDash([]);
    stroke(context, 0, Math.min(fraction, AIR_FROM, DEATH_AT), width, height, { strokeStyle: RED, lineWidth: 3 });
    if (fraction > DEATH_AT) {
        context.setLineDash([2, 6]);
        stroke(context, DEATH_AT, Math.min(fraction, GHOST_TO), width, height, { strokeStyle: 'rgba(240,241,243,0.75)', lineWidth: 2 });
        context.setLineDash([]);
    }
    if (fraction > GHOST_TO) {
        stroke(context, GHOST_TO, Math.min(fraction, AIR_FROM), width, height, { strokeStyle: RED, lineWidth: 3 });
    }
    if (fraction > AIR_FROM) {
        context.setLineDash([6, 6]);
        stroke(context, AIR_FROM, fraction, width, height, { strokeStyle: FLIGHT, lineWidth: 3 });
        context.setLineDash([]);
    }
    for (const kill of KILLS_AT) {
        if (kill > fraction) continue;
        const [x, y] = at(kill);
        context.beginPath();
        context.arc(x * width, y * height, 7, 0, Math.PI * 2);
        context.strokeStyle = SOFT;
        context.lineWidth = 1.5;
        context.stroke();
    }
    for (const level of LEVELS_AT) {
        if (level > fraction) continue;
        const [x, y] = at(level);
        context.beginPath();
        context.moveTo(x * width - 6, y * height - 2);
        context.lineTo(x * width, y * height - 9);
        context.lineTo(x * width + 6, y * height - 2);
        context.strokeStyle = LIGHT;
        context.lineWidth = 2.2;
        context.stroke();
    }
    if (fraction >= DEATH_AT) {
        const [x, y] = at(DEATH_AT);
        context.beginPath();
        context.arc(x * width, y * height, 9, 0, Math.PI * 2);
        context.fillStyle = INK;
        context.fill();
        context.strokeStyle = 'rgba(255,255,255,0.4)';
        context.lineWidth = 1.5;
        context.stroke();
        context.beginPath();
        context.moveTo(x * width, y * height - 5);
        context.lineTo(x * width, y * height + 5);
        context.moveTo(x * width - 3.5, y * height - 2);
        context.lineTo(x * width + 3.5, y * height - 2);
        context.strokeStyle = LIGHT;
        context.stroke();
    }
    if (fraction >= QUEST_AT) {
        const [x, y] = at(QUEST_AT);
        context.save();
        context.translate(x * width, y * height);
        context.rotate(Math.PI / 4);
        context.fillStyle = QUEST;
        context.fillRect(-5, -5, 10, 10);
        context.restore();
    }
    const [hx, hy] = at(fraction);
    context.beginPath();
    context.arc(hx * width, hy * height, 6, 0, Math.PI * 2);
    context.fillStyle = RED;
    context.fill();
    context.strokeStyle = INK;
    context.lineWidth = 2;
    context.stroke();
}

function replay(root) {
    const canvas = root.querySelector('[data-lp-hero-canvas]');
    const layer = root.querySelector('[data-lp-hero-art]');
    const scrub = root.querySelector('[data-lp-scrub]');
    const play = root.querySelector('[data-lp-play]');
    const readout = root.querySelector('[data-lp-clock]');
    const tape = root.querySelector('[data-lp-tape]');
    const toast = root.querySelector('[data-lp-toast]');
    const summary = root.querySelector('[data-lp-summary]');
    if (!canvas || !scrub) return;
    let pos = Number(scrub.value);
    let running = false;
    let raf = 0;
    let last = 0;
    let lastTapeCount = -1;
    let state = resizeCanvas(canvas);
    const render = () => {
        const fraction = pos / 100;
        drawReplay(state, fraction);
        if (readout) readout.textContent = clock(fraction);
        if (toast) toast.classList.toggle('on', fraction >= 0.82);
        if (summary) {
            const kills = Math.round(126 * Math.min(1, fraction / 0.94));
            const deaths = fraction >= DEATH_AT ? 1 : 0;
            const levels = LEVELS_AT.filter((level) => level <= fraction).length;
            summary.textContent = `${kills} kills · ${deaths} ${deaths === 1 ? 'death' : 'deaths'} · ${levels} ${levels === 1 ? 'level-up' : 'level-ups'}`;
        }
        if (tape) {
            const seen = TAPE.filter(([when]) => when <= fraction);
            if (seen.length !== lastTapeCount) {
                lastTapeCount = seen.length;
                const lines = seen.length ? seen.slice(-3) : [TAPE[0]];
                tape.replaceChildren(
                    html('p', null, 'scarlet.txt'),
                    ...lines.map(([when, line]) => html('p', null, `${clock(when)} ${line}`)),
                );
            }
        }
    };
    const stop = () => {
        running = false;
        if (raf) cancelAnimationFrame(raf);
        raf = 0;
        last = 0;
        if (play) play.textContent = 'Play';
    };
    const step = (now) => {
        if (!running) return;
        const delta = last ? (now - last) / 1000 : 0;
        last = now;
        pos += delta * 7;
        if (pos >= 100) pos = 0;
        scrub.value = String(pos);
        render();
        raf = requestAnimationFrame(step);
    };
    scrub.addEventListener('input', () => {
        stop();
        pos = Number(scrub.value);
        render();
    });
    if (play) {
        play.addEventListener('click', () => {
            if (running) {
                stop();
                return;
            }
            if (pos >= 92) {
                pos = 0;
                scrub.value = '0';
            }
            running = true;
            play.textContent = 'Pause';
            last = 0;
            render();
            raf = requestAnimationFrame(step);
        });
    }
    let sized = 0;
    const redraw = () => {
        if (layer) paintArt(layer, { map: STRANGLETHORN, frame: [0, 0, 1, 1] });
        state = resizeCanvas(canvas);
        render();
    };
    new ResizeObserver(() => {
        const width = canvas.clientWidth;
        if (width === sized) return;
        sized = width;
        redraw();
    }).observe(canvas);
    redraw();
}

function planner(root) {
    const plans = JSON.parse(root.dataset.lpPlanner);
    const body = root.querySelector('[data-lp-plan-rows]');
    const buttons = [...root.querySelectorAll('[data-lp-plan]')];
    for (const button of buttons) {
        button.addEventListener('click', () => {
            const plan = plans.find((one) => one.key === button.dataset.lpPlan);
            if (!plan) return;
            for (const other of buttons) {
                other.classList.toggle('on', other === button);
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            }
            body.replaceChildren(...plan.rows.map((row) => {
                const tr = document.createElement('tr');
                tr.append(...[row.activity, row.zone, row.xp, row.risk, row.gold].map((cell) => html('td', null, cell)));
                return tr;
            }));
        });
    }
}

function ledger(root) {
    const queries = JSON.parse(root.dataset.lpLedger);
    const table = root.querySelector('[data-lp-ledger-table]');
    const note = root.querySelector('[data-lp-query-text]');
    const chips = [...root.querySelectorAll('[data-lp-query]')];
    for (const chip of chips) {
        chip.addEventListener('click', () => {
            const query = queries.find((one) => one.key === chip.dataset.lpQuery);
            if (!query) return;
            for (const other of chips) other.setAttribute('aria-pressed', other === chip ? 'true' : 'false');
            note.textContent = query.query;
            const head = document.createElement('tr');
            head.append(...query.columns.map((column) => {
                const th = html('th', null, column);
                th.scope = 'col';
                return th;
            }));
            const thead = document.createElement('thead');
            thead.append(head);
            const tbody = document.createElement('tbody');
            tbody.append(...query.rows.map((row) => {
                const tr = document.createElement('tr');
                tr.append(...row.map((cell) => html('td', null, cell)));
                return tr;
            }));
            table.replaceChildren(thead, tbody);
        });
    }
}

function axes(canvas, width, height, pad, yTicks, yLabel, xTicks, xLabel) {
    for (const value of yTicks) {
        const y = height - pad.bottom - (value / yTicks[yTicks.length - 1]) * (height - pad.top - pad.bottom);
        canvas.append(svg('rect', { x: pad.left, y, width: width - pad.left - pad.right, height: 1, fill: value ? 'rgba(255,255,255,0.06)' : 'rgba(255,255,255,0.14)' }));
        canvas.append(text({ x: pad.left - 7, y: y + 4, 'text-anchor': 'end', fill: MUTED, 'font-size': 12 }, yLabel(value)));
    }
    for (const [fraction, label] of xTicks) {
        canvas.append(text({ x: pad.left + fraction * (width - pad.left - pad.right), y: height - 8, 'text-anchor': 'middle', fill: MUTED, 'font-size': 12 }, xLabel(label)));
    }
}

function race(element) {
    const spec = JSON.parse(element.dataset.lpRace);
    const width = Math.max(280, element.clientWidth || 520);
    const height = 240;
    const pad = { left: 36, right: 14, top: 12, bottom: 30 };
    const canvas = svg('svg', { viewBox: `0 0 ${width} ${height}`, width: '100%', class: 'sc-svg' });
    axes(canvas, width, height, pad, [0, 10, 20, 30, 40], (v) => String(v), [[0, 0], [0.25, 25], [0.5, 50], [0.75, 75], [1, 100]], (v) => `${v}h`);
    for (const one of spec.series) {
        const count = one.points.length;
        const coords = one.points.map((level, index) => [
            pad.left + (index / (count - 1)) * (width - pad.left - pad.right),
            height - pad.bottom - (level / spec.levels) * (height - pad.top - pad.bottom),
        ]);
        canvas.append(svg('polyline', { points: coords.map((c) => c.join(',')).join(' '), fill: 'none', stroke: one.color, 'stroke-width': 2.4, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
        const [ex, ey] = coords[count - 1];
        canvas.append(svg('circle', { cx: ex, cy: ey, r: 4, fill: one.color }));
    }
    element.replaceChildren(canvas);
}

function xp(element) {
    const levels = JSON.parse(element.dataset.lpXp);
    const readout = element.parentElement.querySelector('[data-lp-xp-out]');
    const width = Math.max(300, element.clientWidth || 900);
    const height = 260;
    const pad = { left: 46, right: 8, top: 10, bottom: 28 };
    const totals = levels.map((row) => row.reduce((a, b) => a + b, 0));
    const top = Math.ceil(Math.max(...totals) / 4000) * 4000;
    const canvas = svg('svg', { viewBox: `0 0 ${width} ${height}`, width: '100%', class: 'sc-svg', tabindex: 0, role: 'application', 'aria-label': `Experience by level, 1 to ${levels.length}. Use left and right arrow keys to inspect a level.` });
    axes(canvas, width, height, pad, [0, top / 4, top / 2, (top * 3) / 4, top], (v) => `${fmt(v / 1000)}k`, [[0, 1], [0.25, 10], [0.5, 20], [0.75, 30], [1, levels.length]], (v) => String(v));
    const slot = (width - pad.left - pad.right) / levels.length;
    const colors = [RED, QUEST, BLUE];
    const names = ['Kills', 'Quests', 'Exploration and other'];
    let active = levels.length - 1;
    const groups = levels.map((row, index) => {
        const group = svg('g', { tabindex: -1 });
        let base = height - pad.bottom;
        row.forEach((value, part) => {
            const size = (value / top) * (height - pad.top - pad.bottom);
            base -= size;
            group.append(svg('rect', { x: pad.left + index * slot + 1, y: base, width: Math.max(1, slot - 2), height: size, fill: colors[part] }));
        });
        return group;
    });
    const select = (index) => {
        active = Math.max(0, Math.min(levels.length - 1, index));
        groups.forEach((group, i) => group.setAttribute('opacity', i === active ? 1 : 0.45));
        const row = levels[active];
        readout.textContent = `Level ${active + 1}: ${fmt(totals[active])} XP · ${row.map((value, part) => `${names[part]} ${fmt(value)}`).join(' · ')}`;
    };
    groups.forEach((group, index) => {
        for (const event of ['pointerenter', 'click']) group.addEventListener(event, () => select(index));
        canvas.append(group);
    });
    canvas.addEventListener('focus', () => select(active));
    canvas.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight') {
            event.preventDefault();
            select(active + 1);
        }
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            select(active - 1);
        }
    });
    element.replaceChildren(canvas);
}

function curveDemo(element) {
    const width = Math.max(280, element.clientWidth || 520);
    const height = 240;
    const pad = { left: 40, right: 14, top: 12, bottom: 30 };
    const canvas = svg('svg', { viewBox: `0 0 ${width} ${height}`, width: '100%', class: 'sc-svg' });
    axes(canvas, width, height, pad, [0, 50, 100, 150, 200], (v) => `${v}h`, [[0, 1], [0.25, 15], [0.5, 30], [0.75, 45], [1, 60]], (v) => String(v));
    const band = (scale) => Array.from({ length: 60 }, (_, i) => [
        pad.left + (i / 59) * (width - pad.left - pad.right),
        height - pad.bottom - Math.min(1, (scale * (i / 59) ** 2.4 * 190) / 200) * (height - pad.top - pad.bottom),
    ]);
    const upper = band(1.15);
    const lower = band(0.62);
    canvas.append(svg('polygon', { points: [...upper, ...[...lower].reverse()].map((p) => p.join(',')).join(' '), fill: 'rgba(255,255,255,0.14)' }));
    canvas.append(svg('polyline', { points: band(0.62).map((p) => p.join(',')).join(' '), fill: 'none', stroke: LIGHT, 'stroke-width': 2 }));
    canvas.append(svg('polyline', { points: band(0.9).map((p) => p.join(',')).join(' '), fill: 'none', stroke: RED, 'stroke-width': 2.4 }));
    element.replaceChildren(canvas);
}

function deathsDemo(element) {
    const width = Math.max(280, element.clientWidth || 520);
    const height = 200;
    const pad = { left: 36, right: 14, top: 12, bottom: 30 };
    const canvas = svg('svg', { viewBox: `0 0 ${width} ${height}`, width: '100%', class: 'sc-svg' });
    axes(canvas, width, height, pad, [0, 0.1, 0.2, 0.3], (v) => v.toFixed(1), [[0, 1], [0.25, 15], [0.5, 30], [0.75, 45], [1, 60]], (v) => String(v));
    const random = seeded(7);
    const slot = (width - pad.left - pad.right) / 60;
    for (let level = 0; level < 60; level++) {
        const spike = [8, 20, 34, 47].some((peak) => Math.abs(level - peak) < 2) ? 0.12 : 0;
        const value = Math.min(0.3, 0.03 + random() * 0.06 + spike);
        const size = (value / 0.3) * (height - pad.top - pad.bottom);
        canvas.append(svg('rect', { x: pad.left + level * slot + 1, y: height - pad.bottom - size, width: Math.max(1, slot - 2), height: size, fill: 'rgba(255,45,85,0.55)' }));
    }
    element.replaceChildren(canvas);
}

function boot() {
    document.querySelectorAll('[data-lp-replay]').forEach((root) => safe('replay', () => replay(root)));
    document.querySelectorAll('[data-lp-planner]').forEach((root) => safe('planner', () => planner(root)));
    document.querySelectorAll('[data-lp-ledger]').forEach((root) => safe('ledger', () => ledger(root)));
    document.querySelectorAll('[data-lp-race]').forEach((element) => safe('race', () => race(element)));
    document.querySelectorAll('[data-lp-xp]').forEach((element) => safe('xp', () => xp(element)));
    document.querySelectorAll('[data-lp-curve-demo]').forEach((element) => safe('curve', () => curveDemo(element)));
    document.querySelectorAll('[data-lp-deaths-demo]').forEach((element) => safe('deaths', () => deathsDemo(element)));
    document.querySelectorAll('[data-lp-world]').forEach((root) => safe('world', () => world(root)));
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
