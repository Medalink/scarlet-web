import { svg } from './dom.js';

const SHEETS = '/map-sheets';
const TILE = 256;
const MOST_TILES = 40;
const SEAM = 0.6;

let manifest = null;

function sheets() {
    manifest ??= fetch(`${SHEETS}/manifest.json`, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : null))
        .catch(() => null);
    return manifest;
}

function inWorld(art, places) {
    if (art.map === undefined) {
        return art.frame;
    }
    const zone = places.find((place) => place.id === art.map);
    if (!zone) {
        return null;
    }
    const [x0, y0, x1, y1] = art.frame;
    const [u0, v0, u1, v1] = zone.rect;
    return [u0 + x0 * (u1 - u0), v0 + y0 * (v1 - v0), u0 + x1 * (u1 - u0), v0 + y1 * (v1 - v0)];
}

function present(manifest, z, x, y) {
    const runs = manifest.tiles[z]?.[y] ?? [];
    for (let i = 0; i < runs.length; i += 2) {
        if (x >= runs[i] && x < runs[i] + runs[i + 1]) {
            return true;
        }
    }
    return false;
}

/**
 * Draws the Survey sheet behind a route into `layer`: the part of the world `art` names, as the tiles of the finest level
 * that needs at most 40 of them, fitted to `box` (left, top, w, h in the card's units). `art.frame` is [u0, v0, u1, v1]
 * as fractions of the zone `art.map` when it has one, else of the world. The tiles reach the edges of the `card` (width
 * and height in the same units), not only the frame's. Nothing is drawn when the site has no sheets.
 */
export async function routeArt(layer, art, box, card) {
    const loaded = await sheets();
    const frame = loaded && inWorld(art, loaded.places);
    if (!frame) {
        return;
    }
    const [u0, v0, u1, v1] = frame;
    const du = u1 - u0;
    const dv = v1 - v0;
    const shown = {
        left: u0 - (box.left / box.w) * du,
        right: u0 + ((card.w - box.left) / box.w) * du,
        top: v0 - (box.top / box.h) * dv,
        bottom: v0 + ((card.h - box.top) / box.h) * dv,
    };
    const level = [...loaded.levels].reverse().find((l) => {
        const first = Math.max(0, Math.floor((shown.left * l.width) / TILE));
        const last = Math.min(l.cols - 1, Math.floor((shown.right * l.width) / TILE));
        const top = Math.max(0, Math.floor((shown.top * l.height) / TILE));
        const bottom = Math.min(l.rows - 1, Math.floor((shown.bottom * l.height) / TILE));
        return (last - first + 1) * (bottom - top + 1) <= MOST_TILES;
    }) ?? loaded.levels[0];
    const tiles = [svg('rect', { x: -9999, y: -9999, width: 20000, height: 20000, fill: loaded.ground })];
    for (let y = Math.max(0, Math.floor((shown.top * level.height) / TILE)); y <= Math.min(level.rows - 1, Math.floor((shown.bottom * level.height) / TILE)); y++) {
        for (let x = Math.max(0, Math.floor((shown.left * level.width) / TILE)); x <= Math.min(level.cols - 1, Math.floor((shown.right * level.width) / TILE)); x++) {
            if (!present(loaded, level.z, x, y)) {
                continue;
            }
            const wide = Math.min(TILE, level.width - x * TILE);
            const high = Math.min(TILE, level.height - y * TILE);
            tiles.push(svg('image', {
                href: `${SHEETS}/${loaded.version}/survey/${level.z}/${x}/${y}.webp`,
                x: box.left + (((x * TILE) / level.width - u0) / du) * box.w,
                y: box.top + (((y * TILE) / level.height - v0) / dv) * box.h,
                width: (wide / level.width / du) * box.w + SEAM,
                height: (high / level.height / dv) * box.h + SEAM,
                preserveAspectRatio: 'none',
                'data-tile': '',
            }));
        }
    }
    layer.replaceChildren(...tiles);
}
