// Builds the dungeon floor maps the dungeon pages show, from the maps the OpenMap addon ships and, where the app has
// drawn them, from its floor plans.
//
//   node dungeons.mjs <OpenMap folder> <out folder, normally storage/app/maps/dungeons> [<the app's plan folder>]
//
// The app's plan folder holds plans.json and the plan pictures it names (<map id>.<key>.webp, 3:2). An instance of
// Data/Forever/Places.lua that has plans there is drawn from them and from no OpenMap picture: its floors are the plans
// in table order, each with `name`, `credit: null`, `yards`, `cut` and `low` (yards, from the plan's frame and heights),
// `plan: true`, the picture's own `width` and `height`, and the picture is copied byte for byte. Its boss pins come from
// the folder's bosses.json when it is there (the game's encounter journal, placed on the plans by the app's
// tools/terrain/bosses.mjs): a boss of Places.lua takes the journal place whose name is its own, else the first whose
// words its name holds ("Nekrum" in "Nekrum Gutchewer"), and is pinned on that place's plan under its Places.lua name.
// A plan's `mask` ({ cell, width, height, bits }, where it has floor, DESIGN.md "Kill places on plans") is copied into
// its floor after its grid and its decoded length are checked; a plan without one has no `mask`.
// A plan instance that Places.lua does not list is skipped and printed. An instance without plans is built as described below.
// Without the third argument every instance is.
//
// OpenMap has a picture per floor of each instance, as 12 tiles of 256 px (4 across, 3 down, the picture the first
// 1002 x 668 px of them), from three tables under Data/Forever:
//   DungeonMaps.lua     Blizzard's own dungeon maps, tiles by file id in Media/Textures/Forever/MapTile/<id>.blp
//   DungeonDrawn.lua    maps of WoW Forever's own dungeons drawn by a player who lets OpenMap use them, with a credit
//   DungeonMinimap.lua  maps laid from the game's minimap pictures, for a dungeon with neither of the others
// An instance takes the first table that has it, as OpenMap does; when a later minimap table has floors of it with
// `yards`, those follow as floors named "<floor> (minimap)", the only pictures a kill place can be placed on.
// DungeonBosses.lua gives each boss a floor and a place on that floor's picture, under the instance's map id, or
// "minimap:<map id>" for a map of the third table.
// A drawn or minimap tile is an uncompressed 24 or 32 bit TGA.
//
// Each floor is written as <out>/<instance map id>/<floor>.webp in the site's dark look: the picture's light and
// dark kept, most of its colour taken out, on the sheet's greys. <out>/dungeons.json lists every instance of
// Data/Forever/Places.lua, with its name, whether it is a raid, its level range, its wings (the entries one map id
// has there, "Dire Maul - East" being the wing East of Dire Maul) and its bosses in the game's order, and the
// floors of the ones that have pictures: name, credit, `yards` where the table has them (east, south and across of the
// picture's top-left corner, see DESIGN.md "Dungeon maps") and the boss pins. `version` changes when any picture or
// the list does, a plan picture or a number of a plan included.
//
// The pictures are Blizzard's art and a player's, so <out> stays out of git like the map tiles (storage/app/maps is
// ignored). `bin/deploy maps` carries it to the server. A page shows a dungeon's map only while dungeons.json is there.

import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join, resolve } from 'node:path';
import sharp from 'sharp';
import { decodeBlp } from './blp.mjs';

const TILE = 256;
const ACROSS = 4;
const DOWN = 3;
const WIDTH = 1002;
const HEIGHT = 668;
const GROUND = [20, 20, 22];
const LIGHT = [196, 194, 204];
const COLOUR_KEPT = 0.3;
const GAMMA = 1.25;
const ENCODE = { quality: 84, effort: 6 };

const EDGE = 17066.67;
const PLAN_RATIO_TOLERANCE = 0.02;
const PLAN_WIDTH = 2004;
const PLAN_HEIGHT = 1336;

const [addon, out, planFolder] = process.argv.slice(2);
if (!addon || !out || basename(resolve(out)) !== 'dungeons' || resolve(addon).startsWith(resolve(out)) || (planFolder && resolve(planFolder).startsWith(resolve(out)))) {
    console.error('usage: node dungeons.mjs <OpenMap folder> <out folder named dungeons, which is replaced> [<the app\'s plan folder>]');
    process.exit(2);
}
const textures = join(addon, 'Media', 'Textures', 'Forever');
const table = (name) => readFileSync(join(addon, 'Data', 'Forever', name), 'utf8').split(/\r?\n/);

function floorsOf(file, tilePath) {
    const found = new Map();
    let instance = null;
    for (const line of table(file)) {
        const head = line.match(/^\t\[(\d+)\] = \{/);
        if (head) {
            instance = Number(head[1]);
            found.set(instance, []);
            continue;
        }
        if (/^\t\S/.test(line)) {
            instance = null;
        }
        const tiles = line.match(/tiles = \{([^}]*)\}/);
        if (!tiles || instance === null) {
            continue;
        }
        const names = tiles[1].split(',').map((t) => t.trim().replace(/^P \.\. "|"$/g, '')).filter(Boolean);
        if (names.length !== ACROSS * DOWN) {
            throw new Error(`${file}: a floor of ${instance} has ${names.length} tiles, not ${ACROSS * DOWN}`);
        }
        const rest = line.replace(tiles[0], '');
        const yards = rest.match(/\byards = \{ (-?[\d.]+), (-?[\d.]+), (-?[\d.]+) \}/);
        found.get(instance).push({
            tiles: names.map(tilePath),
            name: rest.match(/\bname = "([^"]*)"/)?.[1] ?? null,
            credit: rest.match(/\bcredit = "([^"]*)"/)?.[1] ?? null,
            yards: yards ? [Number(yards[1]), Number(yards[2]), Number(yards[3])] : null,
        });
    }
    return found;
}

function wingsOf(entries) {
    if (entries.length === 1) {
        return { name: entries[0].name, wings: [] };
    }
    const split = entries.map((entry) => entry.name.split(' - '));
    if (split.every((parts) => parts.length === 2 && parts[0] === split[0][0])) {
        return { name: split[0][0], wings: split.map((parts) => parts[1]) };
    }
    const tiers = entries.map((entry) => entry.name.match(/^(Lower|Upper) (.+)$/));
    if (tiers.every((parts) => parts && parts[2] === tiers[0][2])) {
        return { name: tiers[0][2], wings: tiers.map((parts) => parts[1]) };
    }
    return { name: entries.map((entry) => entry.name).join(' / '), wings: [] };
}

function placesOf() {
    const lines = table('Places.lua');
    const entries = new Map();
    const bosses = new Map();
    let block = null;
    for (const line of lines) {
        const head = line.match(/^\t(\w+) = \{/);
        if (head) {
            block = head[1];
            continue;
        }
        if (block === 'instances') {
            for (const found of line.matchAll(/\{ (\d+), "((?:[^"\\]|\\.)*)", (true|false), (\d+), (\d+) \}/g)) {
                const id = Number(found[1]);
                entries.set(id, [...(entries.get(id) ?? []), { name: found[2].replace(/\\(.)/g, '$1'), raid: found[3] === 'true', min: Number(found[4]), max: Number(found[5]) }]);
            }
        }
        const listed = block === 'bosses' ? line.match(/^\t\t\[(\d+)\] = \{(.*)\},?\s*$/) : null;
        if (listed) {
            bosses.set(Number(listed[1]), [...listed[2].matchAll(/"((?:[^"\\]|\\.)*)"/g)].map((name) => name[1].replace(/\\(.)/g, '$1')));
        }
    }
    const places = new Map();
    for (const [id, list] of entries) {
        if (id === 0) {
            continue;
        }
        places.set(id, {
            ...wingsOf(list),
            raid: list.some((entry) => entry.raid),
            levels: [Math.min(...list.map((entry) => entry.min)), Math.max(...list.map((entry) => entry.max))],
            bosses: bosses.get(id) ?? [],
        });
    }
    return places;
}

function bossesByFloor(file) {
    const found = new Map();
    let key = null;
    for (const line of table(file)) {
        const head = line.match(/^\t\[(?:(\d+)|"([^"]+)")\] = \{/);
        if (head) {
            key = head[1] ?? head[2];
            found.set(key, new Map());
            continue;
        }
        const boss = line.match(/^\t\t\["((?:[^"\\]|\\.)*)"\] = \{ (\d+), ([\d.]+), ([\d.]+) \}/);
        if (!boss || key === null) {
            continue;
        }
        const floor = Number(boss[2]);
        const onFloor = found.get(key).get(floor) ?? [];
        onFloor.push({ name: boss[1].replace(/\\(.)/g, '$1'), x: Number(boss[3]), y: Number(boss[4]) });
        found.get(key).set(floor, onFloor);
    }
    return found;
}

function tileRgb(file) {
    const data = readFileSync(file);
    const rgb = Buffer.alloc(TILE * TILE * 3);
    if (file.endsWith('.blp')) {
        const { width, height, rgba } = decodeBlp(data);
        if (width !== TILE || height !== TILE) {
            throw new Error(`${file} is ${width} x ${height}, not ${TILE} x ${TILE}`);
        }
        for (let p = 0; p < TILE * TILE; p++) {
            rgba.copy(rgb, p * 3, p * 4, p * 4 + 3);
        }
        return rgb;
    }
    const bytes = data[16] / 8;
    if (data[1] !== 0 || data[2] !== 2 || (bytes !== 3 && bytes !== 4) || data.readUInt16LE(12) !== TILE || data.readUInt16LE(14) !== TILE) {
        throw new Error(`${file} is not an uncompressed ${TILE} x ${TILE} true-colour TGA`);
    }
    const start = 18 + data[0];
    const topFirst = (data[17] & 0x20) !== 0;
    for (let y = 0; y < TILE; y++) {
        const row = topFirst ? y : TILE - 1 - y;
        for (let x = 0; x < TILE; x++) {
            const from = start + (row * TILE + x) * bytes;
            const to = (y * TILE + x) * 3;
            rgb[to] = data[from + 2];
            rgb[to + 1] = data[from + 1];
            rgb[to + 2] = data[from];
        }
    }
    return rgb;
}

async function darkPicture(tiles) {
    const sheet = Buffer.alloc(WIDTH * HEIGHT * 3);
    tiles.forEach((file, n) => {
        const tile = tileRgb(file);
        const left = (n % ACROSS) * TILE;
        const top = Math.floor(n / ACROSS) * TILE;
        for (let y = 0; y < TILE && top + y < HEIGHT; y++) {
            const width = Math.min(TILE, WIDTH - left);
            tile.copy(sheet, ((top + y) * WIDTH + left) * 3, y * TILE * 3, (y * TILE + width) * 3);
        }
    });
    for (let p = 0; p < sheet.length; p += 3) {
        const light = (0.2126 * sheet[p] + 0.7152 * sheet[p + 1] + 0.0722 * sheet[p + 2]) / 255;
        const share = light ** GAMMA;
        for (let c = 0; c < 3; c++) {
            const grey = GROUND[c] + (LIGHT[c] - GROUND[c]) * share;
            const tinted = grey * (1 + COLOUR_KEPT * (sheet[p + c] / 255 - light) / Math.max(light, 0.08));
            sheet[p + c] = Math.max(0, Math.min(255, Math.round(tinted)));
        }
    }
    return sharp(sheet, { raw: { width: WIDTH, height: HEIGHT, channels: 3 } }).webp(ENCODE).toBuffer();
}

function maskOf(plan) {
    const mask = plan.mask ?? null;
    if (mask === null) {
        return null;
    }
    const { cell, width, height, bits } = mask;
    const wrong = (what) => new Error(`plan ${plan.file} has a mask with ${what}`);
    if (!Number.isInteger(cell) || cell < 1) {
        throw wrong(`cell ${cell}`);
    }
    if (width !== Math.ceil(PLAN_WIDTH / cell) || height !== Math.ceil(PLAN_HEIGHT / cell)) {
        throw wrong(`${width} x ${height} cells of ${cell}, not ${Math.ceil(PLAN_WIDTH / cell)} x ${Math.ceil(PLAN_HEIGHT / cell)}`);
    }
    if (typeof bits !== 'string' || !/^[A-Za-z0-9+/]*={0,2}$/.test(bits) || bits.length % 4 !== 0) {
        throw wrong('bits that are not padded base64');
    }
    const length = Buffer.from(bits, 'base64').length;
    if (length !== Math.ceil((width * height) / 8)) {
        throw wrong(`${length} bytes, not ${Math.ceil((width * height) / 8)}`);
    }
    return { cell, width, height, bits };
}

function plansOf() {
    const found = new Map();
    if (!planFolder) {
        return found;
    }
    const list = JSON.parse(readFileSync(join(planFolder, 'plans.json'), 'utf8'));
    const journal = journalOf();
    for (const [id, entry] of Object.entries(list)) {
        const floors = entry.plans.map((plan) => {
            const { xNorth, xSouth, yWest, yEast } = plan.frame;
            const across = yWest - yEast;
            if (!(across > 0) || Math.abs((xNorth - xSouth) / across - HEIGHT / WIDTH) > PLAN_RATIO_TOLERANCE || plan.width * HEIGHT !== plan.height * WIDTH) {
                throw new Error(`plan ${plan.file} is not 3:2`);
            }
            const file = join(planFolder, plan.file);
            if (!existsSync(file)) {
                throw new Error(`${file} is not in the plan folder; nothing was written`);
            }
            const picture = readFileSync(file);
            if (picture.length !== plan.bytes) {
                throw new Error(`${file} is ${picture.length} bytes, plans.json says ${plan.bytes}`);
            }
            const yards = [EDGE - yWest, EDGE - xNorth, across].map((yard) => Math.round(yard * 100) / 100);
            const mask = maskOf(plan);
            return { picture, key: plan.key, floor: { name: plan.name, credit: null, yards, cut: plan.cut, low: plan.low, plan: true, width: plan.width, height: plan.height, ...(mask ? { mask } : {}), bosses: [] } };
        });
        found.set(Number(id), { name: entry.name, floors, journal: journal[id] ?? [] });
    }
    return found;
}

function journalOf() {
    const file = join(planFolder, 'bosses.json');
    return existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : {};
}

const words = (name) => name.toLowerCase().replace(/’/g, "'").replace(/[^a-z0-9' ]+/g, ' ').split(/\s+/).filter(Boolean);
const wordsIn = (whole, part) => part.length > 0 && whole.some((_, i) => part.every((word, k) => whole[i + k] === word));

function journalPins(journal, bosses, key) {
    const pins = [];
    for (const name of bosses) {
        const want = words(name);
        const spot = journal.find((j) => words(j.name).join(' ') === want.join(' ')) ?? journal.find((j) => wordsIn(want, words(j.name)));
        if (spot?.plan === key) {
            pins.push({ name, x: spot.x / 1000, y: spot.y / 1000 });
        }
    }
    return pins;
}

async function main() {
    const sources = [
        { key: (id) => String(id), floors: floorsOf('DungeonMaps.lua', (id) => join(textures, 'MapTile', `${id}.blp`)) },
        { key: (id) => String(id), floors: floorsOf('DungeonDrawn.lua', (stem) => join(textures, 'MapDungeonDrawn', `${stem}.tga`)) },
        { key: (id) => `minimap:${id}`, floors: floorsOf('DungeonMinimap.lua', (stem) => join(textures, 'MapDungeonMinimap', `${stem}.tga`)) },
    ];
    const bosses = bossesByFloor('DungeonBosses.lua');
    const places = placesOf();
    const allPlans = plansOf();
    const skipped = [...allPlans.keys()].filter((id) => !places.has(id));
    const plans = new Map([...allPlans].filter(([id]) => places.has(id)));
    const pictured = [...new Set(sources.flatMap((source) => [...source.floors.keys()]))].filter((id) => !plans.has(id));
    const instances = [...new Set([...pictured, ...places.keys()])].sort((a, b) => a - b);
    const minimap = sources[2];
    const sourceOf = (id) => sources.find((source) => source.floors.has(id));
    const pictures = (id) => {
        const source = sourceOf(id);
        if (!source) {
            return [];
        }
        const own = source.floors.get(id).map((floor, n) => ({ ...floor, pins: bosses.get(source.key(id))?.get(n + 1) ?? [] }));
        if (source === minimap) {
            return own;
        }
        const placed = (minimap.floors.get(id) ?? []).map((floor, n) => ({ ...floor, name: `${floor.name ?? `Floor ${n + 1}`} (minimap)`, pins: bosses.get(minimap.key(id))?.get(n + 1) ?? [] }));
        return [...own, ...placed.filter((floor) => floor.yards)];
    };
    const missing = pictured.flatMap(pictures).flatMap((floor) => floor.tiles).find((file) => !existsSync(file));
    if (missing) {
        throw new Error(`${missing} is not in the addon; nothing was written`);
    }
    rmSync(out, { recursive: true, force: true });
    const maps = {};
    const hash = createHash('sha256');
    let count = 0;
    let bytes = 0;
    for (const id of instances) {
        const floors = [];
        const list = plans.has(id) ? [] : pictures(id);
        const drawn = plans.get(id)?.floors ?? [];
        if (list.length + drawn.length > 0) {
            mkdirSync(join(out, String(id)), { recursive: true });
        }
        for (const [n, { picture, key, floor }] of drawn.entries()) {
            writeFileSync(join(out, String(id), `${n + 1}.webp`), picture);
            hash.update(picture);
            bytes += picture.length;
            count++;
            floors.push({ ...floor, bosses: journalPins(plans.get(id).journal, places.get(id)?.bosses ?? [], key) });
        }
        for (const [n, floor] of list.entries()) {
            const picture = await darkPicture(floor.tiles);
            writeFileSync(join(out, String(id), `${n + 1}.webp`), picture);
            hash.update(picture);
            bytes += picture.length;
            count++;
            floors.push({ name: floor.name, credit: floor.credit, ...(floor.yards ? { yards: floor.yards } : {}), bosses: floor.pins });
        }
        const place = places.get(id);
        maps[id] = { name: place?.name ?? null, raid: place?.raid ?? false, levels: place?.levels ?? null, wings: place?.wings ?? [], bosses: place?.bosses ?? [], floors };
    }
    hash.update(JSON.stringify(maps));
    const version = hash.digest('hex').slice(0, 10);
    writeFileSync(join(out, 'dungeons.json'), JSON.stringify({ version, width: WIDTH, height: HEIGHT, maps }));
    const planFloors = [...plans.values()].reduce((sum, plan) => sum + plan.floors.length, 0);
    console.log(`${instances.length} instances, ${count} floors, ${(bytes / 1048576).toFixed(1)} MiB, version ${version}`);
    console.log(`${plans.size} instances drawn from plans (${planFloors} floors), ${skipped.length} plan instances skipped${skipped.length > 0 ? ` (not in Places.lua: ${skipped.join(', ')})` : ''}`);
}

await main();
