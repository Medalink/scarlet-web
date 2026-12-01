// The Survey look's live land: past the sharpest tiles, the zones in view are drawn from their detail files with the
// Scarlet app's own WebGL2 renderer (live/, copied by tools/map-tiles/live-sync.mjs) and laid over the tiles, so the land
// stays sharp at 256 device px a world unit. The tiles stay underneath, and every failure leaves them as the picture.
//
//   const land = new LiveLand('/map-tiles/detail/manifest.json', sheetsManifest, { schedule });
//   view.setLimit(land.limit(look));        // 256 device px a world unit once live land can run, else the default
//   land.paint(ctx, view, look);            // after the tiles, in device px; returns how many maps it painted
//
// A map's record is { id, rect, entry, tone, state, until, fails, seen, handle }. `rect` is the map's rectangle in
// the world (sheets manifest `places`), `entry` its line of the detail manifest, `tone` the land tone range of its
// continent (sheets manifest `tones`), and `seen` the device px of the canvas it covers this frame. `state` is one of
//   (absent)   no record: the map has no detail file
//   idle       known and not in memory; with `seen` > 0 it is wanted
//   loading    one at a time: downloading, then preparing in a Worker and uploading in slices
//   ready      on the GPU; painted while `seen` > 0, freed when it is the oldest unseen one and room is needed
//   failed     until `until`, a time that grows with each failure; then it is wanted again
// The layer starts when the look is Survey, the view is at FROM_DEVICE_PX device px a world unit or more (the tiles
// are then magnified nearly twice, the most the viewer allowed before), WebGL2 and Workers exist (a browser that cannot
// make a module Worker, or whose Worker script fails to load before it answers, gives up after its first download) and
// the browser does not ask to save data, which is read once, when the layer first becomes active. The deep limit stays
// while a lost context's renderer is reopened, and destroy() is final. One timer serves the earliest retry deadline
// among the manifest and the failed maps in view, and a draw failure counts as one failure of its map. The Game look
// keeps its ready maps and its context allocated; only painting stops there.
//
// Maps paint largest first so a city lies over its zone; each map's edge band, where its contour lines bend for lack
// of ground beyond, is painted first and every map's interior after, so one map's interior covers the next one's bend.
// A place with no detail file (a city that lies inside its zone's rectangle) is a hole: its rectangle is cut from
// every map's painted strips, so the tiles show there.

import { Feed, download, unwanted } from './live-feed.js';
import { createLive } from './live/live.js';

const FROM_DEVICE_PX = 30;
const DEEP_DEVICE_PX = 256;
const BUDGET_BYTES = 128 * 2 ** 20;
const FADE_MS = 280;
const RETRY_MS = 15_000;
const RETRY_MAX_MS = 5 * 60_000;
const MANIFEST_RETRY_MS = 5 * 60_000;
const LOSSES_ALLOWED = 2;
const SLOW_LINKS = ['slow-2g', '2g'];

const meet = (a, b) => [Math.max(a[0], b[0]), Math.max(a[1], b[1]), Math.min(a[2], b[2]), Math.min(a[3], b[3])];
const whole = (b) => b[2] - b[0] >= 1 && b[3] - b[1] >= 1;
const pixels = ([left, top, right, bottom]) => [Math.ceil(left), Math.ceil(top), Math.floor(right), Math.floor(bottom)];
const area = (b) => (whole(b) ? (b[2] - b[0]) * (b[3] - b[1]) : 0);
const share = (rect) => (rect[2] - rect[0]) * (rect[3] - rect[1]);
const smooth = (t) => t * t * (3 - 2 * t);

function outside(box, hole) {
    const [left, top, right, bottom] = pixels(box);
    const [hl, ht, hr, hb] = pixels(hole);
    const out = [];
    const add = (l, t, r, b) => r - l >= 1 && b - t >= 1 && out.push([l, t, r, b]);
    if (hr - hl < 1 || hb - ht < 1) {
        add(left, top, right, bottom);
        return out;
    }
    const midTop = Math.max(top, ht);
    const midBottom = Math.min(bottom, hb);
    add(left, top, right, Math.min(bottom, ht));
    add(left, Math.max(top, hb), right, bottom);
    add(left, midTop, Math.min(right, hl), midBottom);
    add(Math.max(left, hr), midTop, right, midBottom);
    return out;
}

function estimateBytes(head) {
    const texels = (levels) => levels.reduce((n, l) => n + l.columns * l.rows, 0);
    return 2 * (texels(head.heights) + texels(head.depths)) + 8 * head.blur.columns * head.blur.rows + (head.roofs ? head.triangles * 132 : 0);
}

const savingData = () => {
    const link = navigator.connection;
    return link?.saveData === true || SLOW_LINKS.includes(link?.effectiveType);
};

export class LiveLand {
    constructor(url, sheets, { schedule }) {
        this.url = url;
        this.base = url.replace(/\/[^/]*$/, '');
        this.schedule = () => this.gone || schedule();
        this.places = sheets.places ?? [];
        this.tones = sheets.tones ?? {};
        this.table = { state: 'idle', until: 0 };
        this.maps = [];
        this.holes = [];
        this.cuts = [];
        this.live = undefined;
        this.feed = new Feed();
        this.loading = null;
        this.losses = 0;
        this.dead = false;
        this.gone = false;
        this.saver = undefined;
        this.timer = 0;
        this.timerAt = Infinity;
        this.error = null;
    }

    /**
     * The most device px per world unit the view may show: the deep limit once live land can run, else undefined. It
     * stays while a lost context's renderer is being reopened, and ends only when the layer is dead or gone.
     */
    limit(look) {
        return look === 'survey' && this.table.state === 'ready' && this.live !== null && !this.dead && !this.saver ? DEEP_DEVICE_PX : undefined;
    }

    /** Paints the ready maps in view over the tiles, starts what the view wants, and returns how many maps it painted. */
    paint(ctx, view, look) {
        let painted = 0;
        try {
            const near = look === 'survey' && view.s * view.dpr >= FROM_DEVICE_PX;
            if (near && !this.gone) {
                this.saver ??= savingData();
            }
            const active = near && !this.dead && !this.saver;
            this.layout(ctx.canvas, view, active);
            if (active && this.start()) {
                this.pump();
                painted = this.draw(ctx);
            }
            if (active) {
                this.arm();
            }
        } catch (error) {
            this.error = error;
        }
        ctx.globalAlpha = 1;
        ctx.canvas.dataset.live = String(painted);
        return painted;
    }

    /** Final: no new context, download, Worker or timer follows, and the layer paints nothing. */
    destroy() {
        const live = this.live;
        this.gone = true;
        this.dead = true;
        this.live = null;
        clearTimeout(this.timer);
        for (const map of this.maps) {
            map.controller?.abort();
            this.free(map);
            map.state = 'idle';
        }
        this.feed.terminate();
        live?.gl.getExtension('WEBGL_lose_context')?.loseContext();
    }

    layout(canvas, view, active) {
        const edge = (unit, centre, extent) => Math.round(((unit - centre) * view.s + extent / 2) * view.dpr);
        const place = ([u0, v0, u1, v1]) => [edge(u0 * view.W, view.cx, view.width), edge(v0 * view.H, view.cy, view.height), edge(u1 * view.W, view.cx, view.width), edge(v1 * view.H, view.cy, view.height)];
        const screen = [0, 0, canvas.width, canvas.height];
        const now = performance.now();
        this.cuts = this.holes.map(place);
        for (const map of this.maps) {
            map.full = place(map.rect);
            map.box = meet(map.full, screen);
            map.seen = active ? area(map.box) : 0;
            if (map.seen > 0) {
                map.lastSeen = now;
            }
            if (map.seen === 0 && map.state === 'loading') {
                map.controller.abort();
            }
        }
    }

    start() {
        if (this.live === undefined) {
            this.openRenderer();
        }
        if (this.dead) {
            return false;
        }
        if (this.table.state === 'idle' || (this.table.state === 'failed' && performance.now() >= this.table.until)) {
            this.openTable();
        }
        return this.table.state === 'ready' && Boolean(this.live) && !this.dead;
    }

    /** Keeps one timer on the earliest retry among the manifest and the failed maps in view, and redraws when it fires. */
    arm() {
        let at = this.table.state === 'failed' ? this.table.until : Infinity;
        for (const map of this.maps) {
            if (map.state === 'failed' && map.seen > 0) {
                at = Math.min(at, map.until);
            }
        }
        if (this.gone || this.dead || at === Infinity || (this.timer && this.timerAt <= at)) {
            return;
        }
        clearTimeout(this.timer);
        this.timerAt = at;
        this.timer = setTimeout(() => {
            this.timer = 0;
            this.schedule();
        }, Math.max(50, at - performance.now()));
    }

    openRenderer() {
        try {
            const live = typeof WebGL2RenderingContext === 'undefined' || typeof Worker === 'undefined' ? null : createLive();
            if (!live) {
                this.dead = true;
                this.live = null;
                return;
            }
            this.live = live;
            live.ready.catch(() => {
                if (live.broken() || live.lost()) {
                    this.drop(live);
                }
                this.schedule();
            });
            live.canvas.addEventListener('webglcontextlost', () => {
                this.drop(live);
                this.schedule();
            });
        } catch {
            this.dead = true;
            this.live = null;
        }
    }

    drop(live) {
        if (this.live !== live) {
            return;
        }
        for (const map of this.maps) {
            map.controller?.abort();
            this.free(map);
            map.state = 'idle';
        }
        this.live = ++this.losses > LOSSES_ALLOWED ? null : undefined;
        this.dead ||= this.live === null;
    }

    async openTable() {
        const table = this.table;
        table.state = 'loading';
        try {
            const response = await fetch(this.url);
            if (response.status !== 200) {
                throw new Error(`HTTP ${response.status}`);
            }
            const body = await response.json();
            if (body?.format !== 1 || typeof body.maps !== 'object' || body.maps === null) {
                throw new Error('not a detail manifest');
            }
            this.maps = this.places
                .filter((place) => body.maps[place.id])
                .map((place) => {
                    const entry = body.maps[place.id];
                    return { id: place.id, rect: place.rect, entry, tone: this.tones[entry.continent], state: 'idle', until: 0, fails: 0, seen: 0, lastSeen: 0, need: 0, bytes: 0, handle: null, controller: null, readyAt: 0 };
                })
                .sort((a, b) => share(b.rect) - share(a.rect));
            if (!this.maps.length) {
                throw new Error('no map in the detail manifest has a place');
            }
            this.holes = this.places.filter((place) => !body.maps[place.id]).map((place) => place.rect);
            table.state = 'ready';
        } catch {
            table.state = 'failed';
            table.until = performance.now() + MANIFEST_RETRY_MS;
        }
        this.schedule();
    }

    used() {
        return this.maps.reduce((sum, map) => sum + (map.handle ? map.bytes : 0), 0);
    }

    fits(bytes) {
        const evictable = this.maps.reduce((sum, map) => sum + (map.handle && map.seen === 0 ? map.bytes : 0), 0);
        return this.used() - evictable + bytes <= BUDGET_BYTES;
    }

    makeRoom(bytes) {
        while (this.used() + bytes > BUDGET_BYTES) {
            const oldest = this.maps.filter((m) => m.handle && m.seen === 0).sort((a, b) => a.lastSeen - b.lastSeen)[0];
            if (!oldest) {
                return false;
            }
            this.free(oldest);
            oldest.state = 'idle';
        }
        return true;
    }

    free(map) {
        const handle = map.handle;
        map.handle = null;
        map.bytes = 0;
        handle?.live.close(handle.map);
    }

    fail(map) {
        map.state = 'failed';
        map.fails++;
        map.until = performance.now() + Math.min(RETRY_MAX_MS, RETRY_MS * 2 ** (map.fails - 1));
    }

    pump() {
        if (this.loading) {
            return;
        }
        const now = performance.now();
        let best = null;
        for (const map of this.maps) {
            if (map.state === 'failed' && map.seen > 0 && now >= map.until) {
                map.state = 'idle';
            }
            if (map.state === 'idle' && map.seen > 0 && this.fits(map.need) && (!best || map.seen > best.seen)) {
                best = map;
            }
        }
        if (best) {
            this.load(best);
        }
    }

    async load(map) {
        const live = this.live;
        const controller = new AbortController();
        let refusal = '';
        const admit = (head) => {
            map.need = estimateBytes(head);
            refusal = map.need > BUDGET_BYTES ? 'big' : this.fits(map.need) && this.makeRoom(map.need) ? '' : 'room';
            map.bytes = refusal ? 0 : map.need;
            return !refusal;
        };
        Object.assign(map, { state: 'loading', controller });
        this.loading = map;
        try {
            const bytes = await download(map.entry, this.base, controller.signal);
            unwanted(controller.signal);
            const made = await this.feed.prepare(live, bytes, controller.signal, admit);
            unwanted(controller.signal);
            if (this.live !== live || live.lost()) {
                live.close(made);
                throw new Error('the context was lost');
            }
            Object.assign(map, { handle: { live, map: made }, state: 'ready', fails: 0, readyAt: performance.now() });
        } catch {
            this.free(map);
            if (refusal === 'big') {
                Object.assign(map, { state: 'failed', until: Infinity });
            } else if (controller.signal.aborted || refusal === 'room') {
                map.state = 'idle';
            } else if (this.live === live) {
                this.fail(map);
            }
            this.dead ||= !this.feed.usable;
        }
        map.controller = null;
        this.loading = null;
        this.schedule();
    }

    coreOf(map) {
        const { frame, ground } = map.handle.map;
        const cellsPerPixel = (frame.yWest - frame.yEast) / ground.cell / (map.full[2] - map.full[0]);
        const reach = map.handle.live.calmReach(map.handle.map, cellsPerPixel) / cellsPerPixel;
        const core = meet([map.full[0] + reach, map.full[1] + reach, map.full[2] - reach, map.full[3] - reach], map.box);
        return whole(core) ? core : null;
    }

    draw(ctx) {
        const now = performance.now();
        const shown = this.maps.filter((map) => map.state === 'ready' && map.seen > 0);
        const done = new Set();
        let fading = false;
        const passes = [[], []];
        const cut = (strips) => this.cuts.reduce((rest, hole) => rest.flatMap((strip) => outside(strip, hole)), strips);
        for (const map of shown) {
            if (map.handle.live.lost()) {
                continue;
            }
            const core = this.coreOf(map);
            passes[0].push([map, cut(core ? outside(map.box, core) : [map.box])]);
            if (core) {
                passes[1].push([map, cut([core])]);
            }
        }
        for (const pass of passes) {
            for (const [map, strips] of pass) {
                if (map.state !== 'ready') {
                    continue;
                }
                const fade = Math.min(1, (now - map.readyAt) / FADE_MS);
                fading ||= fade < 1;
                ctx.globalAlpha = smooth(fade);
                try {
                    for (const strip of strips) {
                        this.paintStrip(ctx, map, strip);
                    }
                    if (strips.length) {
                        done.add(map);
                    }
                } catch {
                    this.free(map);
                    this.fail(map);
                }
            }
        }
        if (fading) {
            this.schedule();
        }
        return [...done].filter((map) => map.handle).length;
    }

    paintStrip(ctx, map, strip) {
        const [x0, y0, x1, y1] = pixels(strip);
        if (x1 - x0 < 1 || y1 - y0 < 1) {
            return;
        }
        const [left, top, right, bottom] = map.full;
        const w = right - left;
        const h = bottom - top;
        const live = map.handle.live;
        const at = live.draw(map.handle.map, { width: x1 - x0, height: y1 - y0, u0: (x0 - left) / w, v0: (y0 - top) / h, u1: (x1 - left) / w, v1: (y1 - top) / h, tone: map.tone });
        ctx.drawImage(live.canvas, at.x, at.y, at.width, at.height, x0, y0, at.width, at.height);
    }
}
