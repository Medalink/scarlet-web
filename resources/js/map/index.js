// The world map viewer: one canvas over the tile pyramids of tools/map-tiles, with no map library.
//
//   import { mountMap } from './map/index.js';
//   const map = mountMap(canvas, { manifestUrl: '/map-tiles/manifest.json', layers, zones });
//
// options
//   manifestUrl   the tile manifest (required); tiles are read from the same folder, under the manifest's version
//   sheets        the manifest of the Survey look's own tiles (public/map-sheets, tools/map-tiles/sheets.mjs), with the
//                 place names; without it the Survey look is read from `manifestUrl` and no place name is drawn
//   detail        the detail manifest (/map-tiles/detail/manifest.json) of tools/map-tiles/detail.mjs; with `sheets`, the Survey
//                 look draws the zones in view live past the sharpest tiles and may zoom 8 times deeper (live-land.js,
//                 imported only when this is given; a failed import leaves the tiles)
//   layers        { heat, dots, paths, marks }: heat is { source: { layer, levels, ruleset, creature } } read from
//                 `densityUrl` a level at a time, or { grid: [columns], cells: [i, j, counter, ...] } on a grid of
//                 columns by two thirds as many rows, or { grid: [columns], remote: url } for those cells read from url
//                 after the first paint; dots [[u, v], ...]; paths [{ points: [[u, v], ...], mode }];
//                 marks [{ kind: kill|death|quest|level, u, v }, or { kind: 'place', label, u, v } for a numbered disc]
//   densityUrl    where a heat source is read (default /map/density)
//   zones         [{ id, name, u0, v0, u1, v1, href? }]: the zone rectangles, for the pointer readout, `fit(id)` and
//                 the zone names drawn on the map; a zone with an href is a link
//   reveal        { cells, marks }: draw only the heat of that many cells and that many marks, from the first, as a replay does; default all
//   look          'survey' or 'game'; default is the last one chosen on this device, else survey
//   fit           a rectangle or zone id to open on; default is the whole world
//   onPointer     ({ u, v, zone } | null) => void, as the pointer moves over the map
//   onZoneClick   (zone) => void, for a click on a zone name; default follows its href
//   onView        ({ u, v, scale, bounds }) => void, after the view moved
//   onZone        (zone | null) => void, when the zone the view is on changes: of the zones that fill two fifths of
//                 the view, the one whose rectangle the centre is deepest inside (a continent is no zone); null over
//                 the whole world
//   onLook        (look) => void
//   lookSwitch    an element to fill with the Survey / Game switch
//   chrome        false to leave out the zoom buttons and the credit line (the page then draws its own and uses the
//                 returned controls)
//   pageScrolls   true for a map that lies behind a page head: a one-finger vertical swipe scrolls the page, and so
//                 does the wheel until the map is clicked or dragged (or Ctrl or Command is held); default false,
//                 the wheel zooms
//   label         the canvas's accessible name
//   setGlow       `map.setGlow([{ u0, v0, u1, v1, level }])` lights zone rectangles over the heat, level 0 to 1; [] clears them
// returns { fit, fitWorld, zoomBy, setLayers, setGlow, setReveal, setLook, look, view, pending, destroy }

import { addLookSwitch, addZoomAndCredit, LOOKS, savedLook, saveLook } from './chrome.js';
import { attachInput, ZOOM_STEP } from './input.js';
import { Heat } from './density.js';
import { drawDots, drawGlow, drawHead, drawMarks, drawPaths, drawPlaceNames, drawZoneNames } from './layers.js';
import { loadManifest, TileSource } from './tiles.js';
import { TILE, View } from './view.js';

const DEFAULT_LOOK = 'survey';
const BACKGROUND = { survey: '#0e0e10', game: '#2b3a42' };
const LABEL = 'The world map. Drag to move, scroll or press plus and minus to zoom.';
const ANIMATION_MS = 260;
const GLIDE_MS = 85;
const GLIDE_DONE = 0.002;
const FRAME_MS = 16;
const NAME_TAP_MS = 600;
const LEVEL_FADE = 0.45;
const ZONE_FILLS = 0.4;
const CONTINENT_AREA = 0.2;
const TOWNS_FROM_WIDTH = 380;
const ALL_NAMES_FROM_WIDTH = 1000;

const DENSITY_URL = '/map/density';

const area = (z) => (z.u1 - z.u0) * (z.v1 - z.v0);

export function mountMap(canvas, options) {
    const ctx = canvas.getContext('2d');
    const view = new View({ width: 1002, height: 668 });
    const zones = (options.zones ?? []).map((z) => ({ ...z }));
    const tileBase = options.tileBase ?? options.manifestUrl.replace(/\/[^/]*$/, '');
    const unbind = [];

    let layers = null;
    let heat = null;
    let reveal = options.reveal ?? null;
    let glow = [];
    let look = options.look ?? savedLook() ?? DEFAULT_LOOK;
    if (!LOOKS.some((l) => l.look === look)) {
        look = DEFAULT_LOOK;
    }
    const art = { manifest: null, tiles: null };
    const sheets = { manifest: null, tiles: null };
    let land = null;
    let closed = false;
    let frame = 0;
    let animation = 0;
    let glide = null;
    let named = null;
    let onZone = null;
    let boxes = [];
    let hovered = null;
    let moved = false;
    let initial = true;
    const painters = [];

    canvas.tabIndex = 0;
    if (!canvas.hasAttribute('role')) {
        canvas.setAttribute('role', 'img');
    }
    canvas.setAttribute('aria-label', options.label ?? canvas.getAttribute('aria-label') ?? LABEL);

    const schedule = () => {
        if (!frame) {
            frame = requestAnimationFrame(draw);
        }
    };

    const setLayers = (next = {}) => {
        heat?.destroy();
        layers = { dots: next.dots ?? [], paths: next.paths ?? [], marks: next.marks ?? [] };
        heat = new Heat(next.heat, options.densityUrl ?? DENSITY_URL, schedule);
        schedule();
    };

    setLayers(options.layers);

    const central = (z, u, v) => Math.min(u - z.u0, z.u1 - u, v - z.v0, z.v1 - v) / Math.sqrt(area(z));

    const zoneAt = (u, v) => {
        const over = zones.filter((z) => central(z, u, v) >= 0);
        const inner = over.filter((z) => area(z) < CONTINENT_AREA).sort((a, b) => central(b, u, v) - central(a, u, v))[0];
        return inner ?? over.sort((a, b) => area(a) - area(b))[0] ?? null;
    };

    const rectOf = (target) => {
        if (typeof target === 'number' || typeof target === 'string') {
            return zones.find((z) => String(z.id) === String(target)) ?? null;
        }
        if (Array.isArray(target)) {
            return { u0: target[0], v0: target[1], u1: target[2], v1: target[3] };
        }
        return target;
    };

    const stop = () => {
        if (animation) {
            cancelAnimationFrame(animation);
            animation = 0;
        }
        glide = null;
    };

    const go = (target, animate = true) => {
        stop();
        if (!animate) {
            Object.assign(view, target);
            view.clamp();
            schedule();
            return;
        }
        const from = { cx: view.cx, cy: view.cy, s: view.s };
        const started = performance.now();
        const step = (now) => {
            const t = Math.min(1, (now - started) / ANIMATION_MS);
            const e = 1 - (1 - t) ** 3;
            view.cx = from.cx + (target.cx - from.cx) * e;
            view.cy = from.cy + (target.cy - from.cy) * e;
            view.s = from.s * (target.s / from.s) ** e;
            view.clamp();
            schedule();
            animation = t < 1 ? requestAnimationFrame(step) : 0;
        };
        animation = requestAnimationFrame(step);
    };

    const fit = (target, { animate = true, padding } = {}) => {
        const rect = rectOf(target);
        if (rect) {
            moved = true;
            go(view.framing(rect, padding), animate);
        }
    };

    const fitWorld = (animate = true) => go(view.worldFraming(), animate);

    const zoomBy = (factor) => {
        moved = true;
        go({ cx: view.cx, cy: view.cy, s: Math.min(view.maxScale, Math.max(view.minScale, view.s * factor)) });
    };

    const glideTo = (factor, x, y) => {
        moved = true;
        const s = Math.min(view.maxScale, Math.max(view.minScale, (glide?.s ?? view.s) * factor));
        const [u, v] = view.toWorld(x, y);
        if (glide) {
            Object.assign(glide, { s, u, v, x, y });
            return;
        }
        stop();
        glide = { s, u, v, x, y, at: 0 };
        const step = (now) => {
            const elapsed = glide.at ? Math.min(64, Math.max(1, now - glide.at)) : FRAME_MS;
            const ease = 1 - Math.exp(-elapsed / GLIDE_MS);
            glide.at = now;
            glide.s = Math.min(view.maxScale, Math.max(view.minScale, glide.s));
            view.s *= (glide.s / view.s) ** ease;
            const done = Math.abs(Math.log(glide.s / view.s)) < GLIDE_DONE;
            if (done) {
                view.s = glide.s;
            }
            view.anchor(glide.u, glide.v, glide.x, glide.y);
            schedule();
            animation = done ? 0 : requestAnimationFrame(step);
            if (done) {
                glide = null;
            }
        };
        animation = requestAnimationFrame(step);
    };

    const setLook = (next) => {
        if (!LOOKS.some((l) => l.look === next) || next === look) {
            return;
        }
        look = next;
        saveLook(look);
        painters.forEach((paint) => paint(look));
        options.onLook?.(look);
        schedule();
    };

    const resize = () => {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        canvas.width = Math.max(1, Math.round(width * dpr));
        canvas.height = Math.max(1, Math.round(height * dpr));
        const first = initial;
        view.resize(width, height, dpr);
        if (first || !moved) {
            initial = false;
            const open = options.fit && rectOf(options.fit);
            Object.assign(view, open ? view.framing(open) : view.worldFraming());
            view.clamp();
        }
        schedule();
    };

    const source = () => (look === 'survey' && options.sheets ? sheets : art);

    function drawTiles({ manifest, tiles }) {
        const { min_zoom: minZoom, max_zoom: maxZoom, world } = manifest;
        const z = view.level(minZoom, maxZoom, world.px_per_unit);
        const into = Math.min(1, (view.levelWanted(maxZoom, world.px_per_unit) - (z - 1)) / LEVEL_FADE);
        const wanted = [];
        if (z > minZoom && into < 1) {
            drawLevel(manifest, tiles, z - 1, wanted, 1);
            ctx.globalAlpha = into * into * (3 - 2 * into);
        }
        drawLevel(manifest, tiles, z, wanted, 0);
        ctx.globalAlpha = 1;
        if (tiles.has(0, 0, 0) && !tiles.image(look, 0, 0, 0)) {
            wanted.push({ z: 0, x: 0, y: 0, d: -1 });
        }
        tiles.want(look, wanted);
    }

    function drawLevel(manifest, tiles, z, wanted, later) {
        const { max_zoom: maxZoom, world } = manifest;
        const perUnit = world.px_per_unit * 2 ** (z - maxZoom);
        const span = TILE / perUnit;
        const level = manifest.levels.find((l) => l.z === z);
        const bounds = view.bounds();
        const x0 = Math.max(0, Math.floor((bounds.u0 * view.W) / span));
        const x1 = Math.min(level.cols - 1, Math.floor((bounds.u1 * view.W) / span));
        const y0 = Math.max(0, Math.floor((bounds.v0 * view.H) / span));
        const y1 = Math.min(level.rows - 1, Math.floor((bounds.v1 * view.H) / span));
        const edge = (unit, centre, extent) => Math.round(((unit - centre) * view.s + extent / 2) * view.dpr);

        for (let y = y0; y <= y1; y++) {
            for (let x = x0; x <= x1; x++) {
                if (!tiles.has(z, x, y)) {
                    continue;
                }
                const left = edge(x * span, view.cx, view.width);
                const top = edge(y * span, view.cy, view.height);
                const width = edge((x + 1) * span, view.cx, view.width) - left;
                const height = edge((y + 1) * span, view.cy, view.height) - top;
                const image = tiles.image(look, z, x, y);
                if (image) {
                    ctx.drawImage(image, left, top, width, height);
                    continue;
                }
                const du = (x + 0.5) * span - view.cx;
                const dv = (y + 0.5) * span - view.cy;
                wanted.push({ z, x, y, d: du * du + dv * dv + later * view.W * view.W });
                for (let up = 1; up <= z; up++) {
                    const parent = tiles.image(look, z - up, x >> up, y >> up);
                    if (parent) {
                        const size = TILE / 2 ** up;
                        ctx.drawImage(parent, (x - ((x >> up) << up)) * size, (y - ((y >> up) << up)) * size, size, size, left, top, width, height);
                        break;
                    }
                }
            }
        }
    }

    function drawNames() {
        for (const place of sheets.manifest?.places ?? []) {
            const [u0, v0, u1, v1] = place.rect;
            const [left, top] = view.toScreen(u0, v0);
            const [right, bottom] = view.toScreen(u1, v1);
            if (right - left >= TOWNS_FROM_WIDTH && right > 0 && bottom > 0 && left < view.width && top < view.height) {
                drawPlaceNames(ctx, view, place.names, boxes, right - left >= ALL_NAMES_FROM_WIDTH);
            }
        }
    }

    function tellZone() {
        const fills = (z) => (z.u1 - z.u0) * view.W * view.s >= view.width * ZONE_FILLS || (z.v1 - z.v0) * view.H * view.s >= view.height * ZONE_FILLS;
        const [u, v] = [view.cx / view.W, view.cy / view.H];
        const on = zones.filter((z) => area(z) < CONTINENT_AREA && central(z, u, v) >= 0 && fills(z)).sort((a, b) => central(b, u, v) - central(a, u, v))[0] ?? null;
        if (on !== onZone) {
            onZone = on;
            options.onZone?.(on);
        }
    }

    function draw() {
        frame = 0;
        view.setLimit(land?.limit(look));
        if (land) {
            canvas.dataset.zoomLimit = String(view.maxDevicePx);
        }
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.fillStyle = source().manifest?.ground ?? BACKGROUND[look];
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        if (source().tiles) {
            drawTiles(source());
            land?.paint(ctx, view, look);
        }
        ctx.setTransform(view.dpr, 0, 0, view.dpr, 0, 0);
        heat.draw(ctx, view, reveal?.cells);
        drawGlow(ctx, view, glow);
        drawDots(ctx, view, layers.dots);
        drawPaths(ctx, view, layers.paths);
        drawMarks(ctx, view, reveal ? layers.marks.slice(0, reveal.marks) : layers.marks);
        if (reveal) {
            drawHead(ctx, view, heat.head(reveal.cells));
        }
        boxes = drawZoneNames(ctx, view, zones);
        drawNames();
        tellZone();
        options.onView?.({ u: view.cx / view.W, v: view.cy / view.H, scale: view.s, bounds: view.bounds() });
    }

    const follow = (zone) => {
        if (options.onZoneClick) {
            options.onZoneClick(zone);
        } else if (zone.href) {
            window.location.assign(zone.href);
        }
    };

    const boxAt = (x, y) => boxes.find((b) => x >= b.x && x <= b.x + b.w && y >= b.y && y <= b.y + b.h)?.zone ?? null;

    const hover = (x, y) => {
        if (x === null) {
            hovered = null;
            options.onPointer?.(null);
            return;
        }
        const [u, v] = view.toWorld(x, y);
        const zone = zoneAt(u, v);
        if (u < 0 || v < 0 || u > 1 || v > 1) {
            options.onPointer?.(null);
            return;
        }
        canvas.style.cursor = boxAt(x, y)?.href ? 'pointer' : '';
        if (!hovered || hovered.zone !== zone || Math.abs(hovered.u - u) > 1e-4 || Math.abs(hovered.v - v) > 1e-4) {
            hovered = { u, v, zone };
            options.onPointer?.(hovered);
        }
    };

    unbind.push(
        attachInput(canvas, {
            start: () => {
                stop();
                moved = true;
            },
            drag: (dx, dy) => {
                view.panBy(dx, dy);
                schedule();
            },
            zoomAt: (factor, x, y) => {
                view.zoomAt(factor, x, y);
                schedule();
            },
            glideAt: glideTo,
            doubleAt: (factor, x, y) => {
                if (named && performance.now() - named.at < NAME_TAP_MS) {
                    follow(named.zone);
                    return;
                }
                glideTo(factor, x, y);
            },
            zoomCentre: (factor) => zoomBy(factor),
            fitWorld: () => fitWorld(),
            hover,
            tap: (x, y) => {
                const zone = boxAt(x, y);
                if (zone && (options.onZoneClick || zone.href)) {
                    named = { zone, at: performance.now() };
                    follow(zone);
                }
            },
        }, { pageScrolls: options.pageScrolls === true }),
    );

    const observer = new ResizeObserver(resize);
    observer.observe(canvas);
    unbind.push(() => observer.disconnect());

    if (options.chrome !== false && canvas.parentElement) {
        const chrome = addZoomAndCredit(canvas.parentElement, { zoomIn: () => zoomBy(ZOOM_STEP), zoomOut: () => zoomBy(1 / ZOOM_STEP) });
        unbind.push(chrome.remove);
        painters.push((shown) => chrome.paint(options.sheets ? shown : 'game'));
    }
    if (options.lookSwitch) {
        painters.push(addLookSwitch(options.lookSwitch, setLook));
    }
    painters.forEach((paint) => paint(look));

    loadManifest(options.manifestUrl)
        .then((loaded) => {
            if (!loaded) {
                return;
            }
            art.manifest = loaded;
            view.setWorld(loaded.world);
            if (!moved) {
                const open = options.fit && rectOf(options.fit);
                Object.assign(view, open ? view.framing(open) : view.worldFraming());
            }
            art.tiles = new TileSource(loaded, { tileBase, onLoad: schedule });
            schedule();
        })
        .catch((error) => {
            console.error(error);
            options.onError?.(error);
        });

    if (options.sheets) {
        loadManifest(options.sheets)
            .then((loaded) => {
                if (!loaded) {
                    return;
                }
                sheets.manifest = loaded;
                sheets.tiles = new TileSource(loaded, { tileBase: options.sheets.replace(/\/[^/]*$/, ''), onLoad: schedule });
                if (options.detail) {
                    import('./live-land.js')
                        .then(({ LiveLand }) => {
                            land = closed ? null : new LiveLand(options.detail, loaded, { schedule });
                            schedule();
                        })
                        .catch(() => {});
                }
                schedule();
            })
            .catch((error) => console.error(error));
    }

    resize();

    return {
        fit,
        fitWorld,
        zoomBy,
        setLayers,
        setReveal: (next) => {
            reveal = next;
            schedule();
        },
        setGlow: (next) => {
            glow = next;
            schedule();
        },
        setLook,
        get look() {
            return look;
        },
        view: () => ({ u: view.cx / view.W, v: view.cy / view.H, scale: view.s, bounds: view.bounds() }),
        pending: () => (source().tiles ? source().tiles.pending() : 1) + heat.loading,
        destroy: () => {
            closed = true;
            stop();
            heat.destroy();
            cancelAnimationFrame(frame);
            unbind.forEach((fn) => fn());
            art.tiles?.destroy();
            sheets.tiles?.destroy();
            land?.destroy();
        },
    };
}
