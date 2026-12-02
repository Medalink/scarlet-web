# Local development

Everything runs in wslc containers: the app, Horizon, the scheduler, PostgreSQL 18 with TimescaleDB, and Redis.
Windows has no PHP, no Composer and no Node for this repo, and there is no Herd or Sail. Commands go through the
`bin/` wrappers, which run them in the checkout's tools container. Git Bash runs them as they are. PowerShell and cmd
run the `.cmd` beside each one, which starts the same script in Git for Windows' bash, so `bin\psql` works there too.

## Needs

- wslc: `wslc info` works (`wsl --update` in an elevated PowerShell installs it).
- PowerShell 7 (`pwsh`) for `bin/dev`.
- Free ports: 5440 (PostgreSQL), 6390 (Redis) and one web port per worktree from 8470.

## First time

```sh
bin/dev image        # builds scarlet-web-dev:latest, about 2 minutes
bin/dev bootstrap    # starts PostgreSQL and Redis, makes .env, installs dependencies,
                     # creates this worktree's database, builds the assets, runs the migrations
bin/dev start        # web, Horizon and the scheduler, each in its own container
bin/dev status       # containers, the web port and the database name
```

Then open `http://127.0.0.1:<port>` (the port `bin/dev start` prints; the first worktree usually gets 8470 to 8569
by a hash of its folder name; `bin/dev start -Port 8480` picks one). `/up` is the health check.

## Everyday commands

| Command | What it does |
| --- | --- |
| `bin/composer check` | `lint:check`, `analyse` and `deps:age`; must pass before every ship |
| `bin/composer lint` | formats with Pint |
| `bin/artisan migrate` | runs the migrations against this worktree's database |
| `bin/pnpm run build` | builds the assets into `public/build`; rebuild after changing CSS or JS |
| `bin/php scripts/dev/worktree-db.php status` | the databases of all worktrees; also `provision`, `reset`, `drop` |
| `bin/psql -d scarlet_web_wt_<folder>` | psql in this worktree's database |
| `bin/dev start`, `stop`, `down`, `remove` | start or stop `web`, `horizon`, `schedule`; `down` stops them and the tools container; `remove` deletes the containers (volumes stay) |
| `bin/dev infra up`, `infra down` | the shared PostgreSQL and Redis; `down` keeps their data |
| `bin/run <command>` | any other command in the tools container |

## Rich local data

`bin/artisan db:seed` fills the database with 198 invented characters (22 of each class, both factions, every ruleset,
levels 1 to 60) over the last 60 days: Name-Surname names from a fixed pool, recordings of their play, five accounts
with six linked characters each (the first account is the development sign-in's, so `/account` is full) and unlinked
installs for the rest. It takes about 7 minutes on a first run and needs Horizon (`bin/dev start`).

The seeder does not write the tables the pages read. It builds the session lines of each character
(`database/seeders/Population`), packs them with `scarlet-part batch`, sends them through the same actions the upload
API calls and lets the queue decode them, so rows, rollups and feats are what the decoder makes of them. Layers run in
order from `DatabaseSeeder::LAYERS`: realms, accounts and installs, recordings, the owners' choices (public, copper,
pinned feats). Every layer only creates what is missing, so a second run uploads nothing; a stored session is
skipped by its start, and everything is drawn from fixed keys (`Rng`) and `setseed`, so a rebuilt database gets the
same people. Characters of the database that are not the seeder's are never touched, and their names are never used.

Recordings name a spell, item or creature only when the shared name dictionary has no name for it, so the seed never
outvotes what real installs reported.

`bin/run env SCARLET_SEED_PER_CLASS=2 php artisan db:seed` seeds the first 18 of the same people (about a minute); the
rest join later at the full size. The class pages compare a character with 20 peers of its class in its level bracket,
so those pages stay empty below 20 per class.

The seeder never uses the character names of `e2e/fixture`, but the development account owns characters now, so run the
end-to-end lane with `node e2e/boot.mjs` or on an unseeded database.

## Checks before a ship

```sh
node e2e/run.mjs --url http://127.0.0.1:<port>      # E2E_URL works too; --only upload|api|pages|browser|renames
```

It runs on Windows with Node 24 and no packages, takes 9 to 13 seconds and exits 1 when a check fails. On Linux,
`node e2e/boot.mjs` starts the app for one run on a database, Redis prefix and port of its own, runs the lane and
drops all of it (7 to 9 seconds); `ship` runs that on medaware before a change lands. It refuses
any host that is not 127.0.0.1, localhost or [::1], because it deletes what it uploads. A checkout with no map art
(`storage/app/maps/manifest.json` missing, the ship gate) gets an invented dungeon catalog instead: `e2e/boot.mjs`
points the `maps` disk at `e2e/maps`, whose `dungeons/dungeons.json` holds three instances with frames and cuts as
numbers and no pictures (one drawn from plans on three levels, one wing, one without plans), so the four floor-plan
checks of `e2e/checks/dungeon-plans.mjs` run in the gate and not only on a PC that has built the dungeon maps.

- upload: registers two installs, signs requests, uploads the invented characters of `e2e/fixture` (two from the second
  install, which no account is linked to) and waits for Horizon to decode them.
- api: every endpoint the `/developers` page lists, the uploaded character's facts, search, 404 and 422 answers, and
  the numbers of the six professions the fixture has lines for.
- pages: every public page shows its own heading, missing pages are 404, `/account` is closed, an app links to the
  development account, the twelve profession pages show what the upload recorded, and the Warlock's class page
  (`/c/Shard-Keeper/warlock`) shows the figures worked out from its lines (`e2e/warlock-expected.mjs`), links from
  its character page with a band, and is a 404 at any other class's address.
- owner: signs in with the development sign-in, links the install, hides the Warlock with the public switch of its
  owner bar and checks that a visitor gets a 404 for its class page and its owner does not, and reads the account's own Fishing, Cooking and camps
  pages, which show the fixture's numbers under "1 of your 4 characters" and leave out the second install's Tailoring
  crafts and campfire visit that the public pages count; after the removal the same account owns no character and its
  pages are the plain state. It also checks the remembered sign-in: the development sign-in sets an HttpOnly
  `remember_web_` cookie that lasts 30 days, that cookie alone (no session cookie) opens `/account`, `POST /logout`
  clears it so the old value signs in no more, and a visitor with no cookies still gets the edge-cache headers.
  The account pages are checked there too: the four pages and their section nav, the old `/account/settings` redirect, the privacy modal (open, Escape, focus back, Show economy changing the public page), the storage page showing only the last 24 hours of uploads (`POST /auth/development/age-uploads` makes one character's parts older) with the full history listing the rest, and the storage totals against the install's upload status.
  The server of the lane runs with `SCARLET_HISTORY_PAGE=1` (`e2e/boot.mjs` sets it; 50 by default), so the history serves one upload to a page and the check follows every Older and Newer link across the ties of one minute. A switch changed in the privacy modal sends one component and the database counts no scan of `parts` (`GET /auth/development/parts-reads`, the development sign-in only), an old `#keys` anchor lands on API keys and a real click in the modal's side margin keeps it open.
- browser: one headless Edge (chromium on Linux), never a window. Its first check reads the window handle of its
  process and stops it unless it is 0. It loads the key pages at 1280 and 390 wide and types into the search box.
- goals (owner lane): a third install uploads Vale-Reader (`e2e/goals-lines.mjs`, three sessions, one under 900 seconds), the
  page shows the Level, Skills, Reputation and Records of the app in that order, and removing the `collections` or
  `professions` group takes the Reputation or the Skills away until the group and its parts are sent again.
- renames: two installs of their own upload invented characters (`e2e/checks/renames.mjs`). One sends `Dawn-Lantern` with a
  GUID and two sessions, then `Dusk-Lantern` with the same GUID and a third: the answer asks for the third part only, the
  new name's page and session pages show all three, and the old name's page, session page and API address answer 301 to the
  new name. A sync and a manifest that still name the old name rename nothing back. The other install sends the same GUID
  under another name and gets a character of its own, a malformed GUID is ignored, and once that install sends the old
  name without a GUID the name is its character's and no longer redirects. Both installs are removed at the end.
- Last, it removes the upload.

`node e2e/boot.mjs -- node e2e/addon-counts.mjs` is a second lane, not part of the default one (about 6 minutes). It uploads an
invented character with 12 fishing sessions and the counts another addon made of them, then checks the totals
(343, 334 and 356), the same state after a group is removed and restored or the parts arrive in another order, a second
reconcile that changes nothing, and `php artisan addons:audit`. Then one small invented character per case a verdict can
get wrong (a cast at a seam between two claims, a session uploaded in halves, a claim a catch started, an `ff` claim a
`fl` claim covers in part, cancelled casts inside a session, two characters with one record, two installs an account
links) is checked against the totals its history has. Last, one invented character per case of the level, quest and run
claims of RXPGuides and ForeverDungeonJournal (docs/DESIGN.md, Addon counts, the e2e paragraph) is checked the same way;
`levels` after the file name runs only those, in about 2.5 minutes. It waits until the character has no null `reconcile_version`,
so it needs the app's job queue running, and compares hashes after that. It needs the app's database settings, which
`boot.mjs` gives its command, `psql` and the development sign-in (`SCARLET_DEV_LOGIN=true`) for the account link.

`ADDON_COUNTS_PAGES` (`scarlet.addon_counts_pages`) is true unless the environment sets it to false. When it is true the fishing
page, the account's own fishing page and the Fish caught tile of a character page add what other addons counted
(docs/DESIGN.md, Addon counts, Reading). The lane reads those three pages once the claims are reconciled: with `ADDON_COUNTS_PAGES=false` in its
environment it checks that they count Scarlet's own 343 casts and 295 catches and show nothing from addons; unset, that the table reads Scarlet 343, 295 and 316, from addons 0, 39 and 40, total 343, 334 and 356.
An invented character that uploads only a `counts` part, and so has no Scarlet row, is then read the same way: with the
flag on its pages show Scarlet 0 and from addons 65, 56 and 65, with it off they show no addon figure.
`ADDON_PAGES_DIR=<folder>` writes the pages it read there (`only-` before the name for that character), so two runs can
be compared with `diff` after the per-run tokens and the port are replaced.

`node e2e/bnet-drift.mjs` checks the Blizzard stand-in of the Battle.net lane (`e2e/bnet-stub.mjs`) against the real WoW
Forever API. Export `BATTLENET_CLIENT_ID`, `BATTLENET_CLIENT_SECRET` and `BATTLENET_REGION` (the values of the app's
`.env`) and run it with Node 24, no server and no install; without them it prints `skip:` and exits 0. It reads the
public pages of https://scarletweb.io (`DRIFT_SITE` points it elsewhere) for up to five characters of level 10 or more,
runs the stub's scenarios against the API (token, profile, every section, a render asset, a guild and its roster, an
unknown name, `If-Modified-Since`) and prints one `ok` or `drift` line each, with the key path that differs and no
character name. Exit 0 means no drift, 1 drift, 2 that Blizzard or the site could not be reached. A key the app reads
with a default and that no sampled character has is listed on its `ok` line. A run makes about 100 requests, paced at 120 ms.

`node e2e/class-rows.mjs` is a third check that needs no server and runs in under a second. It decodes the Spell-Ledger
fixture (`e2e/ledger-lines.mjs`, a rogue of the second install: seven fights, two deaths and a level-up) with the real
`scarlet-part` binary and compares the 130 rows of the six class tables (docs/ROWS.md, "The class tables") with
`e2e/ledger-expected.mjs`, which was worked out by hand from those lines. A second decode must write the same bytes.
Build the binary first (`cargo build --release` in `part/`) or pass `--bin`. After a change to `ledger-lines.mjs`, run
`node e2e/build-fixture.mjs` and change the expected rows to match.

`node scripts/api-examples.mjs --url http://127.0.0.1:<port>` rewrites `resources/api-examples.json`, the example answers of `/developers`, from a site that holds the fixture: run `node e2e/run.mjs --url ... --leave` first, because the run removes its upload at the end otherwise. It signs in with the development sign-in, links its Battle.net identity, makes an API key on `/account/api-keys` in a headless browser (`--browser <path>`, or `BROWSER`) and sends it with every read. It refuses an answer with a character name that is not a folder of `e2e/fixture`.

Every read of `/api/v1/public` sends the lane's API key, which the lane makes after signing in with the development sign-in (`SCARLET_DEV_LOGIN=true`), which can link a development Battle.net identity (`POST /auth/development` with `as=battlenet`) expire an account's keys (`POST /auth/development/expire-keys`) and drop its Battle.net identity while keeping its keys (`POST /auth/development/drop-battlenet`), which the lane uses to check that such a key is refused. `POST /auth/development/claim` with a JSON `characters` list of `{id, name}` claims those characters for the signed-in account's development Battle.net identity, and `as=battlenet-2` is a second one, so `e2e/checks/claims.mjs` can hide a fixture player and move a claimed name between two accounts. Public API answers are cached for 30 seconds at the origin, so every read adds a random `limit` to its address and a rerun never reads the last run's answer.

The server needs Horizon running, the zone rectangles (`bin/artisan maps:load-rects`, which `boot.mjs` runs; without them no path point has a world position and the world map checks fail), `SCARLET_DEV_LOGIN=true` for the link check (skipped without it), and more than
the default rate limits for repeated runs: `SCARLET_RATE_REGISTRATION_PER_IP=100` and
`SCARLET_RATE_PUBLIC_TOKEN=600`. One run makes 3 registrations (the third is the install of a character no account is
linked to), about 30 public API requests, about 160 page requests and about 40 requests on the `throttle:account`
routes, which `SCARLET_RATE_ACCOUNT_PER_MINUTE` lifts (`e2e/boot.mjs` sets it). The farming board keeps its ranked rows
for `SCARLET_FARMING_CACHE_SECONDS` and the crafting matrix its rows for `SCARLET_CRAFTING_CACHE_SECONDS` (600 by
default each); set both to 0 on a server the market checks seed, as `boot.mjs` does.

The profession checks read rollup numbers, which arrive seconds after the upload, and the server keeps a rollup read for
60 seconds, an empty one too. So the lane waits until Horizon's `/horizon/api/jobs/pending` lists no job on three
reads before it reads a profession; that list answers only where `APP_ENV=local`. On a server where something else
keeps uploading, or a job is stuck, the wait ends after 60 seconds with a failure that says so. `e2e/fixture`'s
gathering and crafting session is written by `node e2e/build-fixture.mjs`; change the lines there, run it, and change
the numbers in `e2e/checks/professions.mjs` to match. A server without map art skips the map-art check. Each run leaves one linked install on the development account of
a `bin/dev` server, since the API has no call that removes an install.

## Old app versions

`node e2e/old-apps.mjs` drives the real companion command line of each released app against a site, one run for each pairing of an app build with the recording of an addon era. It proves that every version already installed still registers, uploads and has its data decoded. It runs on Windows only (the old command lines keep their install key in Credential Manager), against a fresh database of its own and never against a database with data to keep: it refuses any database whose name does not start with `scarlet_e2e` or `scarlet_oldapps`, any non-local address and ports 8471 and 8493.

```sh
node e2e/old-apps/build-clis.mjs --app-repo <scarlet-app checkout> --out E:/Dev/caches/old-app-uploads/clis \
  v0.4.0-beta.3 v0.4.0-beta.4 v1.0.0 v1.0.1 v1.0.2 v1.0.3 beta-head=<beta branch> main=origin/main
E2E_PSQL='["psql","-h","127.0.0.1","-p","5440","-U","postgres","-d","scarlet_oldapps_e2e","-At"]' \
  node e2e/old-apps.mjs --url http://127.0.0.1:<port> --clis E:/Dev/caches/old-app-uploads/clis --app-repo <scarlet-app checkout>
```

- `build-clis.mjs` copies `companion/` of each ref out of git, builds `scarlet.exe` and a probe that calls the routes only the app's screens use (`/installs/me`, feats, feats seen, class page) through that version's own Session, and never changes the app repo. Labels that name one commit (v1.0.2 and v1.0.3) share a build.
- The site needs Horizon, the zone rectangles and its own `scarlet-part` built from this checkout: the site refuses a group its decoder does not know (`unknown_group`), and the run stops first when it does not know one of `docs/groups.tsv`. Serve it with `php -S` from `public/` (`artisan serve` rereads `.env`) and use rate limits above what 50 runs make.
- A recording is the app repo's `e2e/scenario.mjs` at the beta head with invented names made of random letters, cut down to one addon era (`e2e/old-apps/eras.json`): lines of codes the era's `docs/FORMAT.md` does not list are dropped and longer lines are cut. The addon repo has no tags, so an era is the commit that was current when the app release of that name was cut. `node e2e/old-apps/make-eras.mjs <addon repo>` makes the file again.
- Each run exports the recording, turns uploading on for `http://127.0.0.1:<port>` (every version accepts http on 127.0.0.1, so TLS is never weakened), syncs, waits for the parts to decode and checks the install, the 2xx answers, `decoded_at`, `last_error`, each character's level and decoded sessions and the character page's level. A second sync must send nothing. Then it runs `upload status`, `link`, the probe, `remove-group loot`, `restore-group loot`, a sync and `delete-all --yes`.
- The recording of the newest era also holds three `ER` lines (the addon's own errors, `docs/FORMAT.md` of the addon repo) carrying a random token. A build whose `scarlet-part` knows no group for `ER` drops them: the run checks that the app's own export read them and that no stored part holds the token or an `ER` line. When a group for `ER` exists in `docs/groups.tsv`, that check must be limited to the builds older than it.
- Every run uploads from an install that never links an account (`link` only asks for a code, which nobody redeems), and the run checks that the install and its characters have no account.
- `--apps v1.0.3,beta-head`, `--eras 1.0.0,beta-head`, `--matched` (each app with the era of its own release only), `--concurrency 4`, `--report <file>`.

## What runs where

| Container | Image | Role |
| --- | --- | --- |
| `scarlet-web-pg` | `timescale/timescaledb-ha`, PostgreSQL 18.6, TimescaleDB 2.32.0 (community licence), toolkit 1.26.0 | the one database server; published on `127.0.0.1:5440`, user `postgres`, no password, loopback only |
| `scarlet-web-redis` | `redis` 8.10.3 | queues, cache, sessions; published on `127.0.0.1:6390` |
| `scarlet-web-wt-<folder>` | `scarlet-web-dev:latest` | tools: composer, artisan, pnpm, Pint, PHPStan |
| `scarlet-web-wt-<folder>-web` | same | `php artisan serve` on the web port |
| `scarlet-web-wt-<folder>-horizon` | same | `php artisan horizon` |
| `scarlet-web-wt-<folder>-schedule` | same | `php artisan schedule:work` |

`<folder>` is the checkout folder without a leading `scarlet-api-` or `scarlet-web-`: the checkout `scarlet-api-app`
is `app`, and the main checkout `scarlet-web` is `main`. A linked worktree whose own folder is `scarlet-web` (a
worktree of several repos keeps each repo under its name) takes the folder above it instead, so it never shares
`main`'s containers. Each worktree has its own containers, its own `vendor/` and
`node_modules/` volumes (`scarlet-web-wt-<folder>-vendor`, `-node_modules`), its own Redis, cache, Horizon and
session prefixes (`scarlet_web_wt_<folder>_...`) and its own database `scarlet_web_wt_<folder>`, a copy of
`template1` that already has TimescaleDB. The containers share the network `scarlet-web`, so the app reaches the
servers as `scarlet-web-pg:5432` and `scarlet-web-redis:6379`; `.env.example` has those names.

The image has PHP 8.5 with pdo_pgsql, redis, pcntl, posix, sodium, intl and zip, Composer, Node and pnpm. It runs
Horizon because the Linux build has pcntl and posix. The checkout is bind-mounted at `/app`; `vendor/` and
`node_modules/` live on volumes because the bind mount is slow for thousands of small files.

## Where the state lives

All of it is on E:. wslc keeps images, volumes and container layers in one disk image, `storage.vhdx`, under
`%LOCALAPPDATA%\wslc`, which is a junction to `E:\Dev\from-c\Users\<you>\AppData\Local\wslc`. Check that after a
fresh Windows install with `E:\Dev\tools\evict-c\evict-c.ps1` (report mode). The named volumes are
`scarlet-web-pg-data` (the databases), `scarlet-web-redis-data`, `scarlet-web-cache` (Composer's cache, shared) and
the two per worktree. `.env`, `storage/` and `public/build` are in the checkout. `bin/dev infra down` keeps all of
it; `wslc volume remove <name>` deletes a volume for good.

## Version numbers

`VERSION` holds the version; the build number counts commits since it last changed. To cut a version, change `VERSION`
in a ship of its own. Do not run `app:version:set` (it tags) or `app:version:install-hooks`.

`storage/app/version.json` and `storage/app/release-notes.json` are generated, ignored and read by the footer and
`/release-notes`. To fill them locally, from the checkout the containers can read the `.git` of:

```sh
bin/artisan app:version --strict
bin/artisan app:release-notes:backfill --all --output=storage/app/release-notes.json
bin/artisan app:release-notes:publish --from-file=storage/app/release-notes.json
```

In a `ws` worktree the `.git` file names a Windows path the container cannot read, so `--strict` fails (without it the
numbers are zero and the commit is `unknown`). Point git at a bare copy of the history instead: `git init --bare
<folder>`, `git fetch <worktree> +HEAD:refs/heads/main` into it, and run the commands with `GIT_DIR` set to that folder
as seen from the container. Commit first: the snapshot is the committed history, and the import refuses a snapshot
from another build.

## Dependencies

The rule: every package and image is the newest release that has been public for at least 7 days.

- pnpm enforces it (`minimumReleaseAge: 10080` in `pnpm-workspace.yaml`).
- Composer has no such setting. `composer.json` pins every direct dependency to an exact version, and its `conflict`
  list holds `>=x.y.z` for each transitive package whose newest release was younger than 7 days when it was added.
  When `scripts/deps-age` reports a package, add a `conflict` line for the reported version, run
  `bin/composer update`, and remove the line once that version is old enough.
- A package from a `vcs` repository in `composer.json` is not on Packagist. `scripts/deps-age` reads its release time
  from the `time` the lock file records for the tag, so the 7-day rule covers it too.
- Images: `docker/pins.tsv` and the `FROM` lines of `docker/dev.Dockerfile` name each image as `name:tag@sha256:digest`
  with the date it was pushed. Compare tags with Docker Hub's `tag_last_pushed`.
- `bin/composer deps:age` (or `bin/php scripts/deps-age`) checks `composer.lock`, `pnpm-lock.yaml`,
  `tools/map-tiles/pnpm-lock.yaml`, `part/Cargo.lock` when it exists and the images, asks Packagist, npm, crates.io and Docker Hub, and caches the answers under
  `storage/deps-age/`. It fails on a package younger than 7 days, and on a registry that does not answer.

Two things the Dockerfile installs without a lockfile: pnpm 12.21.0 (2026-11-13) and phpredis 6.3.0 (2025-11-06).

## Database extensions

The migration `2026_11_20_000000_enable_database_extensions` enables `timescaledb`, `timescaledb_toolkit` and
`pg_trgm`. The image creates the first two in `template1`, so every new database already has them and the migration
only records the fact. A continuous aggregate cannot be created inside a transaction: its migration sets
`public $withinTransaction = false`.

## Map tiles

The world map's art is not in git. `tools/map-tiles` reads an installed copy of the OpenMap addon and writes the
tile pyramid of docs/DESIGN.md, Maps. It runs on the dev PC with Node 24 and pnpm, not in the containers, and
needs about 2 GB of free memory.

```sh
cd tools/map-tiles
pnpm install --frozen-lockfile
node build.mjs "<WoW folder>/_forever_/Interface/AddOns/OpenMap"     # about 20 seconds
```

It writes `storage/app/maps/<version>/{game,survey}/<z>/<x>/<y>.webp` and `manifest.json` (also copied to
`storage/app/maps/manifest.json`, the file the site reads to find the current version). `<version>` is a hash of the
art and the tool's settings, so a URL never changes its bytes. `--out <folder>` writes elsewhere; `--force` builds a
version that is already there. For OpenMap v0.8.11 that is 1,106 tiles per look in zoom 0 to 6 and about 13 MiB.

The `maps` disk is `storage/app/maps` by default. The containers bind-mount the checkout at `/app`, so the folder is
already there and nothing is mounted or copied. `MAPS_ROOT` points the disk at another folder inside the container.
The site serves `/map-tiles/manifest.json` (cached 5 minutes) and `/map-tiles/{version}/{look}/{z}/{x}/{y}.webp`
(cached a year, `immutable`); `/design/map-viewer` shows the viewer over invented data in the local environment.
In production the disk is object storage: `MAPS_DISK_DRIVER=s3` with `MAPS_ACCESS_KEY_ID`, `MAPS_SECRET_ACCESS_KEY`,
`MAPS_REGION`, `MAPS_BUCKET`, `MAPS_ENDPOINT` and `MAPS_USE_PATH_STYLE_ENDPOINT`, and `league/flysystem-aws-s3-v3`
in composer, which is not installed yet. Upload the folder that `node build.mjs` wrote.

The zone rectangles are `docs/map-rects.tsv`, derived from the game's map tables with the same arithmetic OpenMap
uses (`node rects.mjs <folder of the UiMap and UiMapAssignment tables as CSV>`). `bin/artisan maps:load-rects` loads
the file into `map_rects`; it can run again at any time. `node check-rects.mjs <OpenMap folder> <tables folder>
<events.csv>...` compares the table with recorded flight points and border crossings.

## Map sheets

The Survey look's tiles are in git, under `public/map-sheets` (docs/DESIGN.md, Maps, Sheets). To remake them after
the app's sheets, the world drawing, OpenMap's land masks, the label tables or `docs/map-rects.tsv` change:

```sh
cd <scarlet-app checkout>
node --max-old-space-size=24000 tools/terrain/sheets.mjs <files dir> <out dir> 947 --width 16032 --format png --tones <out dir>/tones.json

cd <scarlet-web checkout>/tools/map-tiles
pnpm install --frozen-lockfile
node sheets.mjs <scarlet-app checkout>/app/maps-dark "<WoW folder>/_forever_/Interface/AddOns/OpenMap" <folder of <uiMapID>.labels.json> <out dir>/<world drawing>.png --tones <out dir>/tones.json
```

`--tones` on the app's tool writes the land tone range of each continent's frame in the drawing, and `sheets.mjs
--tones` copies it into `manifest.json` as `tones`. The live land (docs/DESIGN.md, Maps, Live land) reads it to tone a
detail map like the tiles around it. Without `--tones` the manifest has none and each map uses its own range. `tones` is
not part of the version, so the tiles keep their addresses.

The first command is the app's terrain tool drawing the whole world as one PNG (16032 by 10688 px, 64 MB; about 70 s
and 10 GB of memory; `<files dir>` is the folder of the game's own files). The drawing is the deepest level and is not
committed. The second builds the pyramid in about 12 s and under 1 GB of memory, and replaces the folder (`--out
<folder>` writes elsewhere): the tiles are under a version, a hash of everything that went in, the drawing's bytes
included, so a new build is a new set of addresses, and two builds of the same input are byte-identical. The sheets
folder holds `<uiMapID>.webp` (the sheets) and `<uiMapID>-around.webp` (the land around a map); only the first kind is
read, and of those only the world's sheet, Ironforge, Undercity and Zephras Isle, since every other zone is in the
drawing. The label tables are the files the app's `tools/map-labels.mjs` writes next to its maps. Change `RECIPE` in
`sheets.mjs` whenever a change to the tool alters the tiles without changing a constant it hashes. The result is 1,025
tiles, 10.1 MiB.

## Map detail files

The Scarlet app draws a map at any zoom from a detail file: the map's ground heights, water and buildings. The app's
terrain tool builds them (`tools/terrain/detail.mjs` in scarlet-app writes `<uiMapID>.detail` and `manifest.json`), and
the site hosts them. To lay a build out for the site and publish it:

```sh
node tools/map-tiles/detail.mjs <detail folder> <out folder>
bin/deploy maps <out folder>
```

The first writes `<out folder>/detail/<uiMapID>.<16 hex digits>.bin` and `detail/manifest.json`, and stops before it
writes anything when a file is not the one the manifest lists. It needs no packages. Use an out folder of its own, so
the publish adds the detail files and nothing else. The files are the game's geometry: never commit them
(docs/HOSTING.md, Map art).

To see the live land on a local site, copy that `detail/` folder (the manifest and the `.bin` files) into
`storage/app/maps/`, so the files are at `storage/app/maps/detail/`. The site serves `/map-tiles/detail/manifest.json`
and `/map-tiles/detail/<file>.bin` from the `maps` disk; with no folder the manifest answers `204` and `/map` keeps the
tiles. `bin/pnpm build` builds the page's script and the Worker (`public/build`); the local site serves that build, so
build again after a change to a script. On `/map`, choose the Survey look and zoom in past the sharpest tiles; the
canvas's `data-live` attribute is the number of maps painted live.

The renderer under `resources/js/map/live/` is copied from the app, never edited here:

```sh
node tools/map-tiles/live-sync.mjs <scarlet-app checkout>           # copies the six modules and writes pin.json
node tools/map-tiles/live-sync.mjs --check                          # exits 1 when a copied file differs from its pin
node tools/map-tiles/live-sync.mjs <scarlet-app checkout> --check   # also exits 1, naming the file, when a copy differs from the checkout's committed one (stale)
```

Run the first after the app's renderer changes, and commit the copied files with `pin.json`. The end-to-end checks of
the live land (`e2e/checks/map-live.mjs`) answer the manifest and one file from an invented detail file,
`e2e/map-detail/1429.bin`, through the browser's request interception; they need WebGL2 and skip without it.

## Dungeon maps

A dungeon's page (`/zones/-<instance id>`) shows the dungeon's floor maps: the pictures the OpenMap addon ships,
in the site's dark look, with OpenMap's boss pins. They are Blizzard's art and a player's, so they are not in git.
To make them:

```sh
cd tools/map-tiles
pnpm install --frozen-lockfile
node dungeons.mjs "<WoW folder>/_forever_/Interface/AddOns/OpenMap" ../../storage/app/maps/dungeons
node dungeons.mjs "<WoW folder>/_forever_/Interface/AddOns/OpenMap" ../../storage/app/maps/dungeons "<the app's plan folder>"
```

The second form adds the floor plans Scarlet drew (the app's `maps-dark/instances` folder: `plans.json` and one picture a
plan). An instance with plans is drawn from them instead of the OpenMap pictures, with each plan's cut and low heights,
and a plan for an instance the OpenMap folder does not have is skipped and printed. It takes a few seconds and writes 71
floors of 34 instances, 34 of them plans, about 4 MiB, with `dungeons.json`; without the plan folder it writes 81 floors
of 34 instances. The site reads that
list at most once in five minutes and serves the pictures at `/dungeon-maps/<instance id>/<floor>.webp`. Without
the folder a dungeon's page has no map section. `bin/deploy maps storage/app/maps` carries it to the server (docs/HOSTING.md, Map art).

## Troubleshooting

- `The image scarlet-web-dev:latest does not exist`: run `bin/dev image`.
- A container does not resolve `scarlet-web-pg`: `bin/dev infra up` creates the network and the servers.
- PostgreSQL does not answer on `127.0.0.1:5440`: `wslc logs scarlet-web-pg`.
- Start over for this worktree: `bin/dev remove`, `wslc volume remove scarlet-web-wt-<folder>-vendor
  scarlet-web-wt-<folder>-node_modules`, `bin/php scripts/dev/worktree-db.php drop`, then `bin/dev bootstrap`.
