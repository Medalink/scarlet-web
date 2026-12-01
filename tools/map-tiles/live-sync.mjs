// Copies the Scarlet app's live Survey renderer into resources/js/map/live/, unchanged, and pins what it copied.
//
//   node live-sync.mjs <scarlet-app checkout>            copy the six modules as the checkout's HEAD commit holds them
//   node live-sync.mjs --check                           exit 1 when a copied file differs from its pin
//   node live-sync.mjs <scarlet-app checkout> --check    also exit 1 when a copied file differs from the checkout's HEAD (stale)
//
// The modules are app/ui/{detail,live,live-job,live-worker,live-prep,live-shaders}.js: the decoder of a map's detail
// file, the WebGL2 renderer, and the Worker job that prepares a map. The site runs them as the app does, so a change to
// the renderer reaches both by one copy here and none by hand. A copied file is never edited in this repo. The copy
// is the committed blob (`git show HEAD:<file>`), so the checkout's line endings do not matter, and the script stops
// when one of the six has uncommitted changes. pin.json holds the last commit of the app that changed any of them and
// the sha256 of each file as copied; `--check` compares the files in this repo with that pin and, given a checkout, with
// the blobs of its HEAD: a file that differs from the app's committed one is stale, and the check names it.

import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const target = resolve(here, '..', '..', 'resources', 'js', 'map', 'live');
const PIN = join(target, 'pin.json');
const FILES = ['detail.js', 'live.js', 'live-job.js', 'live-worker.js', 'live-prep.js', 'live-shaders.js'];
const sha256 = (bytes) => createHash('sha256').update(bytes).digest('hex');

const check = process.argv.includes('--check');
const [app] = process.argv.slice(2).filter((a) => !a.startsWith('--'));

const git = (...args) => execFileSync('git', ['-C', resolve(app), ...args], { encoding: 'buffer', maxBuffer: 1 << 26 });

if (check) {
    if (!existsSync(PIN)) {
        console.error(`${PIN} is missing`);
        process.exit(1);
    }
    const pin = JSON.parse(readFileSync(PIN, 'utf8'));
    const copied = (name) => (existsSync(join(target, name)) ? sha256(readFileSync(join(target, name))) : null);
    const committed = (name) => {
        try {
            return sha256(git('show', `HEAD:app/ui/${name}`));
        } catch {
            return null;
        }
    };
    const wrong = FILES.filter((name) => copied(name) !== pin.files[name]);
    for (const name of wrong) {
        console.error(`${name} differs from its pin (app ${pin.app})`);
    }
    const stale = app ? FILES.filter((name) => copied(name) !== committed(name)) : [];
    for (const name of stale) {
        console.error(`${name} is stale: it differs from the committed file in ${app}`);
    }
    const bad = wrong.length + stale.length;
    const against = app ? `the pin and ${app}'s HEAD` : 'the pin';
    console.log(bad ? `${wrong.length} of ${FILES.length} copied files differ from the pin${app ? `, ${stale.length} from the checkout` : ''}` : `${FILES.length} copied files match ${against} (app ${pin.app.slice(0, 10)})`);
    process.exit(bad ? 1 : 0);
}

if (!app) {
    console.error('usage: node live-sync.mjs <scarlet-app checkout> [--check]');
    process.exit(2);
}

const paths = FILES.map((name) => `app/ui/${name}`);
const dirty = git('status', '--porcelain', '--', ...paths).toString().trim();
if (dirty) {
    console.error(`uncommitted changes in the renderer files of ${app}:\n${dirty}`);
    process.exit(1);
}
const changed = git('log', '-1', '--format=%H', '--', ...paths).toString().trim();
const files = {};
mkdirSync(target, { recursive: true });
for (const name of FILES) {
    const bytes = git('show', `HEAD:app/ui/${name}`);
    writeFileSync(join(target, name), bytes);
    files[name] = sha256(bytes);
}
writeFileSync(PIN, `${JSON.stringify({ app: changed, files }, null, 4)}\n`);
console.log(`copied ${FILES.length} files, last changed in app commit ${changed.slice(0, 10)}`);
