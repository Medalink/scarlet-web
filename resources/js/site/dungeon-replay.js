// A dungeon's map plays the progression of its runs: the party's route, the kills as they fall, the bosses and wipes.
// One state object drives the camera, the canvas, the pins, the rail and the timeline through one projection.
import { MAX_ZOOM, clampCam, drawPlot, drawScene, project, sprite, toImage } from './dungeon-draw.js';
import { along, clock, offset, orderOf, recent, reached, routeFor, statusOf } from './dungeon-model.js';
import { buildMiles, buildPins, buildRail, mountView, setText, staticBosses } from './dungeon-ui.js';

const SWEEP_MS = 9500;
const FOCUS_ZOOM = 2.05;
const DAMP = 0.0075;
const SPEEDS = [0.5, 1, 2];
const OVERVIEW = { cx: 0.5, cy: 0.5, zoom: 1 };
const FIT_PAD = 0.06;

const setup = (hero) => {
    const dungeon = hero.dataset.dungeon ?? '';
    const figures = [...hero.querySelectorAll('.floor')];
    const status = hero.querySelector('[data-places-status]');
    const pick = hero.querySelector('[data-places-creature]');
    const plot = hero.querySelector('.floor-plot');
    const live = hero.querySelector('[data-live]');
    const scrub = hero.querySelector('[data-scrub]');
    const rail = hero.querySelector('[data-rail]');
    const focusButton = hero.querySelector('[data-focus]');
    const slider = hero.querySelector('[data-slider]');
    const miles = hero.querySelector('[data-miles]');
    const fill = hero.querySelector('[data-fill]');
    const playButton = hero.querySelector('[data-play]');
    const speedButton = hero.querySelector('[data-speed]');
    const style = getComputedStyle(hero);
    const color = (name) => style.getPropertyValue(name).trim();
    const colors = {
        heat: sprite(color('--accent')), beacon: sprite(color('--soft')), accent: color('--accent'), route: color('--s-4'),
        ahead: 'rgba(255,255,255,0.4)', wipe: '#e0a526', fg: color('--fg'),
    };
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

    const data = { floors: [], plot: [], cell: 100, replay: null };
    let bosses = staticBosses(figures);
    let wipes = [];
    let order = orderOf(bosses);
    let routes = [];
    let duration = null;
    let timed = false;
    const s = {
        playing: false, failed: false, scrubbing: false, t: calm ? 1 : 0, speed: 1, follow: !calm, floor: 0, showKills: true, showRoute: true, showWipes: true,
        creatureId: null, cam: { ...OVERVIEW }, targetCam: { ...OVERVIEW }, hoverBossIdx: -1, activeBossIdx: -1,
    };
    let frameId = 0;
    let last = 0;
    let visibleCells = [];

    const views = figures.map(mountView);
    hero.classList.add('is-live');
    if (views.length === 0) {
        Object.assign(s, { playing: false, t: 1, follow: false });
    }

    const active = () => views[s.floor];
    const size = (v) => ({ vw: v.map.clientWidth, vh: v.map.clientHeight });
    const viewOf = (v, cam = s.cam) => {
        const { vw, vh } = size(v);
        return project(vw, vh, v.w, v.h, cam);
    };

    const cellsOf = (floor) => (data.floors[floor] ?? []).filter((cell) => s.creatureId === null || cell[0] === s.creatureId);
    const refreshCells = () => {
        visibleCells = views.map((v) => cellsOf(v.idx));
        routes = views.map((v) => routeFor(v.idx, bosses, data.floors[v.idx] ?? []));
    };

    const overview = () => {
        const v = active();
        const points = [...(data.floors[s.floor] ?? []), ...bosses.filter((boss) => boss.floor === s.floor).map((boss) => [null, boss.x, boss.y])];
        if (!v || points.length === 0) {
            return { ...OVERVIEW };
        }
        const xs = points.map((point) => point[1] / 1000);
        const ys = points.map((point) => point[2] / 1000);
        const [left, right] = [Math.max(0, Math.min(...xs) - FIT_PAD), Math.min(1, Math.max(...xs) + FIT_PAD)];
        const [top, bottom] = [Math.max(0, Math.min(...ys) - FIT_PAD), Math.min(1, Math.max(...ys) + FIT_PAD)];
        const { vw, vh } = size(v);
        const whole = project(vw, vh, v.w, v.h, OVERVIEW);
        const across = (right - left) * v.w * whole.scale;
        const down = (bottom - top) * v.h * whole.scale;
        const zoom = Math.min(FOCUS_ZOOM, vw / Math.max(across, 1), vh / Math.max(down, 1));
        return clampCam({ cx: (left + right) / 2, cy: (top + bottom) / 2, zoom });
    };

    const targetFor = () => {
        const pos = along(routes[s.floor] ?? [], s.t * 1000);
        return pos === null ? overview() : clampCam({ cx: pos[0], cy: pos[1], zoom: FOCUS_ZOOM });
    };

    const kick = () => {
        if (frameId === 0 && !document.hidden) {
            frameId = requestAnimationFrame(frame);
        }
    };

    const setFollow = (on) => {
        s.follow = on;
        focusButton?.setAttribute('aria-pressed', String(on));
        kick();
    };

    const setFloor = (floor, snap = false) => {
        if (floor === s.floor || !views[floor]) {
            return;
        }
        s.floor = floor;
        figures.forEach((fig, i) => {
            fig.hidden = i !== floor;
        });
        hero.querySelectorAll('.sc-seg button[data-floor]').forEach((button) => button.setAttribute('aria-pressed', String(Number(button.dataset.floor) === floor)));
        if (!s.follow) {
            s.targetCam = overview();
        }
        if (snap) {
            s.cam = { ...(s.follow ? targetFor() : s.targetCam) };
        }
        kick();
    };

    const jump = (i) => {
        const boss = bosses[i];
        if (!boss) {
            return;
        }
        setFloor(boss.floor, true);
        s.playing = false;
        if (boss.t !== null) {
            s.t = boss.t / 1000;
            setFollow(true);
        } else {
            setFollow(false);
            s.targetCam = clampCam({ cx: boss.x / 1000, cy: boss.y / 1000, zoom: FOCUS_ZOOM });
        }
        kick();
    };

    const rebuildBosses = () => {
        order = orderOf(bosses);
        buildPins(views, bosses, order, { jump, hover: (i) => { s.hoverBossIdx = i; kick(); } });
        if (rail) {
            buildRail(rail, bosses, order, duration, jump);
            hero.classList.toggle('has-rail', bosses.length > 0);
        }
    };

    const restart = () => {
        s.t = 0;
        s.playing = true;
        setFollow(true);
        s.cam = { ...targetFor() };
        kick();
    };

    const finish = () => {
        s.t = 1;
        s.playing = false;
        s.follow = false;
        focusButton?.setAttribute('aria-pressed', 'false');
        s.targetCam = overview();
    };

    const killsDrawn = () => {
        const edge = s.t * 1000;
        const seen = (cell) => cell[4] === null || cell[4] === undefined || cell[4] <= edge;
        return [...(visibleCells[s.floor] ?? []), ...data.plot.filter((cell) => s.creatureId === null || cell[0] === s.creatureId)].filter(seen).reduce((sum, cell) => sum + cell[3], 0);
    };

    const readout = () => {
        const edge = s.t * 1000;
        const done = reached(bosses, order, edge);
        const kills = killsDrawn();
        setText(hero.querySelector('[data-live-clock]'), duration === null ? '' : clock(s.t * duration));
        setText(hero.querySelector('[data-live-status]'), statusOf(dungeon, bosses, order, wipes, s.t));
        setText(hero.querySelector('[data-live-kills]'), `${kills.toLocaleString('en-US')} kills`);
        setText(hero.querySelector('[data-live-bosses]'), `${done.length} / ${bosses.length} bosses`);
        const timeText = duration === null ? `${Math.round(s.t * 100)}%` : `${clock(s.t * duration)} / ${clock(duration)}`;
        setText(hero.querySelector('[data-time]'), timeText);
        setText(playButton, s.playing ? 'Pause' : s.t >= 1 ? 'Replay' : 'Play');
        playButton?.setAttribute('aria-label', s.playing ? 'Pause' : s.t >= 1 ? 'Replay' : 'Play');
        if (slider) {
            if (!s.scrubbing) {
                slider.value = String(Math.round(s.t * 1000));
            }
            slider.setAttribute('aria-valuetext', timeText);
        }
        s.activeBossIdx = done.length > 0 ? done[done.length - 1] : -1;
        rail?.querySelectorAll('.dg-rail-item').forEach((button) => {
            const i = Number(button.dataset.boss);
            button.classList.toggle('done', done.includes(i));
            button.classList.toggle('now', i === s.activeBossIdx && s.t < 1);
        });
        setText(rail?.querySelector('.dg-rail-count'), `${done.length} / ${bosses.length}`);
        miles?.querySelectorAll('.dg-mile.boss').forEach((mark) => mark.classList.toggle('passed', done.includes(Number(mark.dataset.boss))));
        fill?.style.setProperty('--at', String(s.t));
        return { kills };
    };

    const placeOverlay = (v, view) => {
        v.img.style.transform = `translate(${view.tx}px, ${view.ty}px) scale(${view.scale})`;
        const edge = s.t * 1000;
        for (const [i, pin] of v.pinEls) {
            const boss = bosses[i];
            const x = view.tx + (boss.x / 1000) * v.w * view.scale;
            const y = view.ty + (boss.y / 1000) * v.h * view.scale;
            pin.style.transform = `translate(${x}px, ${y}px) translate(-50%, -50%)`;
            pin.classList.toggle('done', boss.t !== null && boss.t <= edge);
            pin.classList.toggle('now', i === s.activeBossIdx && s.t < 1);
        }
        const shown = s.hoverBossIdx >= 0 && bosses[s.hoverBossIdx]?.floor === v.idx ? s.hoverBossIdx : recent(bosses, s.t);
        const boss = shown >= 0 && bosses[shown].floor === v.idx ? bosses[shown] : null;
        v.callout.hidden = boss === null;
        if (boss === null) {
            return;
        }
        const parts = [boss.name, boss.at_s === null ? null : offset(boss.at_s), boss.rate === null ? null : `${boss.rate}%`].filter(Boolean);
        setText(v.callout, parts.join(' · '));
        const { vw } = size(v);
        const x = view.tx + (boss.x / 1000) * v.w * view.scale;
        const y = view.ty + (boss.y / 1000) * v.h * view.scale;
        const width = v.callout.offsetWidth;
        v.callout.style.transform = `translate(${Math.min(Math.max(4, x - width / 2), Math.max(4, vw - width - 4))}px, ${Math.max(4, y - 44)}px)`;
    };

    const render = (now) => {
        const v = active();
        const { kills } = readout();
        if (v) {
            v.map.classList.toggle('zoomed', !s.follow && s.cam.zoom > 1.02);
            const view = viewOf(v);
            placeOverlay(v, view);
            const pxPerYard = v.across ? (v.w * view.scale) / v.across : 0;
            const radius = Math.max(8, (data.cell / 10) * 0.9 * pxPerYard);
            const beacon = along(routes[s.floor] ?? [], s.t * 1000);
            drawScene(v.canvas, {
                view, kills: visibleCells[s.floor] ?? [], route: routes[s.floor] ?? [], wipes: wipes.filter((w) => w.floor === s.floor),
                t: s.t, now, colors, radius, playing: s.playing, layers: { kills: s.showKills, route: s.showRoute, wipes: s.showWipes },
                beacon: s.playing || s.t < 1 ? (s.showRoute ? beacon : null) : null,
            });
        }
        const bare = v && !v.across && data.plot.length === 0 && (data.floors[s.floor] ?? null) === null && hero.dataset.loaded === '1';
        setText(status, s.failed ? 'Kill places did not load.' : !s.showKills ? '' : bare ? 'This picture has no scale, so no kill places are drawn on it.' : hero.dataset.loaded === '1' ? `${kills.toLocaleString('en-US')} kills drawn` : '');
    };

    const syncFollowFloor = () => {
        if (!s.follow || order.length === 0) {
            return;
        }
        const seen = reached(bosses, order, s.t * 1000);
        const floor = bosses[seen.length > 0 ? seen[seen.length - 1] : order[0]].floor;
        setFloor(floor, true);
    };

    function frame(ts) {
        frameId = 0;
        const dt = last === 0 ? 16 : Math.min(64, ts - last);
        last = ts;
        if (s.playing) {
            s.t = Math.min(1, s.t + (dt / SWEEP_MS) * s.speed);
            if (s.t >= 1) {
                finish();
            }
            syncFollowFloor();
        }
        if (s.follow) {
            s.targetCam = targetFor();
        }
        const k = 1 - Math.exp(-dt * DAMP);
        let moving = false;
        for (const key of ['cx', 'cy', 'zoom']) {
            const gap = s.targetCam[key] - s.cam[key];
            if (Math.abs(gap) > 0.0005) {
                s.cam[key] += gap * k;
                moving = true;
            } else {
                s.cam[key] = s.targetCam[key];
            }
        }
        render(ts);
        if ((s.playing || moving) && !document.hidden) {
            frameId = requestAnimationFrame(frame);
            return;
        }
        last = 0;
    }

    const manual = (cam) => {
        setFollow(false);
        s.cam = clampCam(cam);
        s.targetCam = { ...s.cam };
        kick();
    };

    const zoomAt = (v, factor, sx, sy) => {
        const view = viewOf(v);
        const [px, py] = toImage(view, sx, sy);
        const zoom = Math.min(MAX_ZOOM, Math.max(1, s.cam.zoom * factor));
        const scale = view.scale * (zoom / s.cam.zoom);
        const { vw, vh } = size(v);
        manual({ cx: px + (vw / 2 - sx) / (v.w * scale), cy: py + (vh / 2 - sy) / (v.h * scale), zoom });
    };

    for (const v of views) {
        let drag = null;
        v.map.addEventListener('pointerdown', (event) => {
            if (event.target.closest('.dg-pin, .dg-hud')) {
                return;
            }
            drag = { x: event.clientX, y: event.clientY, following: s.follow };
            v.map.setPointerCapture(event.pointerId);
            v.map.classList.add('grab');
        });
        v.map.addEventListener('pointermove', (event) => {
            if (drag === null) {
                return;
            }
            const view = viewOf(v);
            const [dx, dy] = [event.clientX - drag.x, event.clientY - drag.y];
            drag = { ...drag, x: event.clientX, y: event.clientY };
            manual({ cx: s.cam.cx - dx / (v.w * view.scale), cy: s.cam.cy - dy / (v.h * view.scale), zoom: s.cam.zoom });
        });
        const release = () => {
            drag = null;
            v.map.classList.remove('grab');
        };
        v.map.addEventListener('pointerup', release);
        v.map.addEventListener('pointercancel', () => {
            if (drag?.following) {
                setFollow(true);
            }
            release();
        });
        v.map.addEventListener('wheel', (event) => {
            if (!event.ctrlKey && !event.metaKey) {
                return;
            }
            event.preventDefault();
            const box = v.map.getBoundingClientRect();
            zoomAt(v, event.deltaY < 0 ? 1.18 : 1 / 1.18, event.clientX - box.left, event.clientY - box.top);
        }, { passive: false });
        v.map.querySelector('.dg-hud').addEventListener('click', (event) => {
            const action = event.target.closest('button')?.dataset.zoom;
            const { vw, vh } = size(v);
            if (action === 'fit') {
                manual(overview());
                return;
            }
            if (action) {
                zoomAt(v, action === 'in' ? 1.4 : 1 / 1.4, vw / 2, vh / 2);
            }
        });
        new ResizeObserver(kick).observe(v.map);
    }

    hero.querySelectorAll('.sc-seg button[data-floor]').forEach((button) => button.addEventListener('click', () => {
        setFollow(false);
        setFloor(Number(button.dataset.floor), true);
    }));
    focusButton?.addEventListener('click', () => setFollow(!s.follow));
    playButton?.addEventListener('click', () => {
        if (s.t >= 1) {
            restart();
            return;
        }
        s.playing = !s.playing;
        kick();
    });
    hero.querySelector('[data-restart]')?.addEventListener('click', restart);
    speedButton?.addEventListener('click', () => {
        s.speed = SPEEDS[(SPEEDS.indexOf(s.speed) + 1) % SPEEDS.length];
        speedButton.textContent = `${s.speed}×`;
        speedButton.setAttribute('aria-label', `Speed ${s.speed}×`);
    });
    slider?.addEventListener('pointerdown', () => { s.scrubbing = true; });
    const endScrub = () => { s.scrubbing = false; };
    slider?.addEventListener('pointerup', endScrub);
    slider?.addEventListener('pointercancel', endScrub);
    slider?.addEventListener('input', () => {
        s.t = Number(slider.value) / 1000;
        s.playing = false;
        syncFollowFloor();
        kick();
    });
    for (const [name, key] of [['kills', 'showKills'], ['route', 'showRoute'], ['wipes', 'showWipes']]) {
        hero.querySelector(`[data-layer="${name}"]`)?.addEventListener('change', (event) => {
            s[key] = event.target.checked;
            kick();
        });
    }
    pick?.addEventListener('change', () => {
        s.creatureId = pick.value === '' ? null : Number(pick.value);
        refreshCells();
        drawLoose();
        kick();
    });
    document.addEventListener('visibilitychange', () => {
        last = 0;
        kick();
    });
    hero.addEventListener('dungeon:focus', (event) => {
        const i = bosses.findIndex((boss) => boss.name === event.detail);
        if (i >= 0) {
            jump(i);
            hero.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
        }
    });
    hero.addEventListener('dungeon:creature', (event) => {
        if (pick) {
            pick.value = String(event.detail);
            pick.dispatchEvent(new Event('change'));
        }
        hero.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
    });

    const drawLoose = () => {
        const canvas = plot?.querySelector('canvas');
        if (!canvas) {
            return;
        }
        const loose = s.showKills ? data.plot.filter((cell) => s.creatureId === null || cell[0] === s.creatureId) : [];
        plot.hidden = loose.length === 0;
        drawPlot(canvas, loose, data.cell, colors.accent);
    };
    if (plot) {
        new ResizeObserver(drawLoose).observe(plot.querySelector('canvas'));
        hero.querySelector('[data-layer="kills"]')?.addEventListener('change', drawLoose);
    }

    rebuildBosses();
    refreshCells();
    s.cam = { ...(s.follow ? targetFor() : overview()) };
    s.targetCam = { ...s.cam };
    kick();

    const load = async () => {
        let body;
        try {
            const response = await fetch(hero.dataset.places, { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            body = await response.json();
        } catch {
            s.failed = true;
            s.playing = false;
            s.t = 1;
            kick();
            return;
        }
        Object.assign(data, { floors: body.floors ?? [], plot: body.plot ?? [], cell: body.cell ?? 100, replay: body.replay ?? null });
        const known = data.replay?.bosses ?? [];
        if (known.length > 0) {
            bosses = known;
        }
        wipes = data.replay?.wipes ?? [];
        duration = data.replay?.duration ?? null;
        const stamped = [...data.floors.flatMap((cells) => cells ?? []), ...data.plot].some((cell) => cell[4] !== null && cell[4] !== undefined);
        timed = stamped || bosses.some((boss) => boss.t !== null);
        hero.dataset.loaded = '1';
        rebuildBosses();
        refreshCells();
        if (timed && scrub) {
            scrub.hidden = false;
            if (live) {
                live.hidden = false;
            }
            focusButton?.removeAttribute('hidden');
            buildMiles(miles, bosses, order, wipes, jump);
        }
        if (!timed || calm) {
            s.t = 1;
            s.playing = false;
            s.follow = false;
            focusButton?.setAttribute('aria-pressed', 'false');
        }
        if (timed && !calm && views.length > 0) {
            s.t = 0;
            s.playing = true;
            setFollow(true);
        }
        if (s.follow && order.length > 0) {
            setFloor(bosses[order[0]].floor, true);
        }
        s.cam = { ...(s.follow ? targetFor() : overview()) };
        s.targetCam = { ...s.cam };
        drawLoose();
        hero.dungeonReady = { bosses: new Set(bosses.map((boss) => boss.name)), creatures: new Set(data.floors.flatMap((cells) => (cells ?? []).map((cell) => cell[0])).concat(data.plot.map((cell) => cell[0]))) };
        hero.dispatchEvent(new CustomEvent('dungeon:ready', { detail: hero.dungeonReady }));
        kick();
    };
    load();
};

document.querySelectorAll('[data-dungeon-replay]').forEach(setup);
