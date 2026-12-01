// Lays out the map detail files the site hosts for the Scarlet app, from the folder the app's terrain tool writes.
//
//   node detail.mjs <detail folder> <out folder>
//
// <detail folder> holds <uiMapID>.detail and manifest.json, as `tools/terrain/detail.mjs` in scarlet-app writes them:
// a map's ground heights, water and buildings, from which the app draws the map at any zoom. The manifest lists each
// map's bytes, sha256, continent and frame.
//
// <out folder>/detail gets one <uiMapID>.<first 16 hex digits of the sha256>.bin per map and manifest.json, the same
// list with each map's `file`. A file's name changes with its bytes, so its address can be kept for good, and a reader
// that holds a map's sha256 needs the manifest alone to know whether it is current. Every file is hashed again here:
// one whose bytes are not the ones the manifest lists stops the run before anything is written.
//
// The files are the game's geometry, so they stay out of git like the map tiles. `bin/deploy maps <out folder>`
// carries them to the server, where they are served at /map-tiles/detail/ (docs/HOSTING.md, Map art).

import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

const FORMAT = 1;
const [from, to] = process.argv.slice(2);
if (!from || !to) {
    console.error('node detail.mjs <detail folder> <out folder>');
    process.exit(2);
}

const listed = JSON.parse(readFileSync(join(from, 'manifest.json'), 'utf8'));
if (listed.format !== FORMAT) {
    console.error(`detail: the manifest is format ${listed.format}, and this tool lays out format ${FORMAT}`);
    process.exit(1);
}

const maps = {};
const files = [];
for (const [id, map] of Object.entries(listed.maps)) {
    if (!/^[1-9][0-9]*$/.test(id)) {
        console.error(`detail: ${id} is not a map id`);
        process.exit(1);
    }
    const bytes = readFileSync(join(from, `${id}.detail`));
    const sha256 = createHash('sha256').update(bytes).digest('hex');
    if (sha256 !== map.sha256 || bytes.length !== map.bytes) {
        console.error(`detail: ${id}.detail is not the file the manifest lists (${bytes.length} bytes, sha256 ${sha256})`);
        process.exit(1);
    }
    const file = `${id}.${sha256.slice(0, 16)}.bin`;
    maps[id] = { ...map, file };
    files.push({ file, bytes });
}

const out = resolve(to, 'detail');
mkdirSync(out, { recursive: true });
for (const { file, bytes } of files) writeFileSync(join(out, file), bytes);
writeFileSync(join(out, 'manifest.json'), `${JSON.stringify({ format: FORMAT, maps })}\n`);

const total = files.reduce((sum, { bytes }) => sum + bytes.length, 0);
console.log(`detail: ${files.length} maps, ${(total / 1048576).toFixed(2)} MiB, in ${out}`);
