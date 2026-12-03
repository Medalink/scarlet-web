/**
 * The Battle.net game data commands against a local stand-in for Blizzard (e2e/bnet-stub.mjs): enroll, refresh and
 * enqueue read the invented characters through the site's own client, and the rows, sections and catalog they leave are
 * read back through psql. The check never reaches Blizzard: the site's API and token URLs are set to the stub for each
 * artisan call, and the check removes every row it made.
 *
 * artisan comes from E2E_ARTISAN like market-seed.mjs, with one addition: when its command runs artisan through `env`
 * (`["<git>/bin/bash.exe", "<repo>/bin/run", "env", "php", "artisan"]`), the settings of a call go in right after `env`,
 * which is how they reach a container; otherwise they go in the process environment. The stub runs where artisan runs,
 * through E2E_STUB_COMMAND (see e2e/bnet-stub.mjs), because a stub on the host is not reachable from a container.
 */

import { execFileSync, spawn } from "node:child_process";
import crypto from "node:crypto";
import path from "node:path";
import { runner } from "../market-seed.mjs";
import { CLIENT_ID, CLIENT_SECRET, GUILD_ID, ITEMS, JPG, PNG } from "../bnet-stub.mjs";
import { snapshotsFollowTheReads } from "./bnet-snapshots.mjs";
import { HISTORY_ACCOUNTS, HISTORY_NAMES, historyCleanup, historyMergesTheSources } from "./bnet-history.mjs";
import { cadence } from "./bnet-cadence.mjs";
import { Skip } from "../support.mjs";
import { ARMORY_ACCOUNT, armoryAnswer } from "./armory.mjs";
import { GUILD_ACCOUNT, guildPage } from "./guild-page.mjs";
import { CHARACTER_ACCOUNT, characterPage } from "./character-page.mjs";
import { PLAYER_ACCOUNT, playerPage } from "./player-page.mjs";

const REPO = path.resolve(import.meta.dirname, "..", "..");
const GUID_PREFIX = "Player-6099-";
const WALKERS = [
  ["Pvp-Walker", "00000015"],
  ["Plain-Walker", "00000016"],
  ["Role-Walker", "00000017"],
  ["Rppvp-Walker", "00000018"],
  ["Declared-Walker", "00000019"],
  ["Pvp-Mate", "0000001A"],
  ["Odd-Walker", "0000001B"],
  ["Realm-Mate", null],
];
const NAMES = ["Ashen-Quill", "Pale-Ember", "Dusk-Marrow", "Storm-Hollow", "Late-Comer", "Odd-Body", "Odd-Section", "Red-Thorn", "Wrong-Hand", "Guild-Hopper", ...WALKERS.map(([name]) => name), ...HISTORY_NAMES];
const REALM_ID = 9990001;
const HIDING_ACCOUNT = 9990004;
const ACCOUNT_IDS = [9990001, 9990002, ARMORY_ACCOUNT, HIDING_ACCOUNT, PLAYER_ACCOUNT, GUILD_ACCOUNT, CHARACTER_ACCOUNT, ...HISTORY_ACCOUNTS];
const JOB = String.raw`App\Jobs\IngestSession`;
const UNIQUE = String.raw`Illuminate\Bus\UniqueLock`;
const CACHE = String.raw`Illuminate\Contracts\Cache\Repository`;
const RESOLVER =String.raw`App\Actions\Rulesets\ResolveCharacterKind`;
const GUILD_IDS = [GUILD_ID, 900088, 900099, 900066];
const UPLOADED = [
  ["Ashen-Quill", "00001A2B"],
  ["Dusk-Marrow", "0000000A"],
  ["Storm-Hollow", "0000000B"],
  ["Odd-Body", "0000000D"],
  ["Odd-Section", "0000000E"],
  ["Red-Thorn", null],
  ["Wrong-Hand", "00000001"],
  ["Guild-Hopper", "0000000F"],
];
const LOGGED = [
  ["Pale-Ember", "00000020"],
  ["Late-Comer", "0000000C"],
];
const SECTIONS = 14;
const MEDIA = 2;

export function expect(condition, message) {
  if (!condition) throw new Error(message);
}

export function expectEqual(actual, wanted, what) {
  if (String(actual) !== String(wanted)) throw new Error(`${what}: expected ${wanted}, got ${actual}`);
}

const STUB = path.join(REPO, "e2e", "bnet-stub.mjs");
const STARTUP_MS = 30_000;

function stubCommand() {
  return process.env.E2E_STUB_COMMAND ? JSON.parse(process.env.E2E_STUB_COMMAND) : ["node", STUB];
}

export async function startStub() {
  const given = stubCommand();
  const child = spawn(given[0], [...given.slice(1), "serve"], { cwd: REPO, stdio: ["ignore", "pipe", "inherit"] });
  const origin = await new Promise((resolve, reject) => {
    let heard = "";
    const timer = setTimeout(() => reject(new Error(`the stub said nothing in ${STARTUP_MS / 1000}s`)), STARTUP_MS);
    child.once("error", reject);
    child.once("exit", (code) => reject(new Error(`the stub exited with ${code}`)));
    child.stdout.on("data", (chunk) => {
      heard += chunk;
      const match = heard.match(/listening (http:\/\/\S+)/);
      if (match) {
        clearTimeout(timer);
        resolve(match[1]);
      }
    });
  });
  const port = new URL(origin).port;
  const ask = (request) => execFileSync(given[0], [...given.slice(1), ...request], { encoding: "utf8", cwd: REPO });
  const requests = () => JSON.parse(ask(["ask", port, "/_stub/log"]));
  return {
    origin,
    requests,
    profileRequests: (key) => requests().filter((entry) => entry.path === `/profile/wow/character/${key}`),
    sectionRequests: (key) => requests().filter((entry) => entry.path.startsWith(`/profile/wow/character/${key}/`)),
    setAvatar: (version) => ask(["ask", port, `/_stub/avatar/${version}`]),
    setAuctionStamp: (epoch) => ask(["ask", port, `/_stub/auctions/${epoch}`]),
    setLedgerScan: (epoch) => ask(["ask", port, `/_stub/ledger/${epoch}`]),
    guildRequests: (slug, tail = "") => requests().filter((entry) => entry.path === `/data/wow/guild/${slug}${tail}`),
    setRoster: (slug, version) => ask(["ask", port, `/_stub/roster/${slug}/${version}`]),
    assetRequests: () => requests().filter((entry) => entry.path.startsWith("/assets/")),
    close: () => {
      try {
        ask(["stop", port]);
      } finally {
        child.kill();
      }
    },
  };
}

function artisanCommand() {
  if (process.env.E2E_ARTISAN) return JSON.parse(process.env.E2E_ARTISAN);
  if (process.env.DB_HOST) return ["php", "artisan"];
  throw new Skip("no artisan: set E2E_ARTISAN to the command that runs artisan against the site");
}

export function artisanWith(settings, ...args) {
  const given = artisanCommand();
  const pairs = Object.entries(settings).map(([key, value]) => `${key}=${value}`);
  const at = given.indexOf("env");
  const command = at === -1 ? given : [...given.slice(0, at + 1), ...pairs, ...given.slice(at + 1)];
  const env = at === -1 ? { ...process.env, ...settings } : process.env;
  return execFileSync(command[0], [...command.slice(1), ...args], { encoding: "utf8", env, cwd: REPO });
}

const NS = String.raw`App\Support\Battlenet\\`.slice(0, -1);
const NS_MODELS = String.raw`App\Models\\`.slice(0, -1);
const MAIN = "main.png";
const AVATAR = (version) => `avatar-${version}.jpg`;
const sha1 = (text) => crypto.createHash("sha1").update(text).digest("hex");

export async function commandsReadTheProfilesAndSections(ctx) {
  const run = runner();
  const q = (statement) => run(statement).trim();
  const quoted = NAMES.map((name) => `'${name.toLowerCase()}'`).join(", ");
  const started = q("select now() - interval '1 second'");
  const clean = () => {
    run(`${historyCleanup()} delete from sessions where character_id in (select id from characters where name_key in (${quoted})); delete from install_character where character_id in (select id from characters where name_key in (${quoted})); delete from installs where account_id in (${ACCOUNT_IDS.join(", ")}); delete from accounts where id in (${ACCOUNT_IDS.join(", ")}); update characters set home_realm_id = null where home_realm_id = ${REALM_ID}; delete from realms where id = ${REALM_ID}; delete from bnet_characters where created_at >= '${started}'; delete from bnet_characters where name_key in (${quoted}); delete from characters where name_key in (${quoted}); delete from combatants where guid like '${GUID_PREFIX}%'; delete from bnet_catalog where id >= 900000; delete from bnet_guilds where battlenet_id in (${GUILD_IDS.join(", ")});`);
  };
  const stub = await startStub();
  const settings = {
    BATTLENET_CLIENT_ID: CLIENT_ID,
    BATTLENET_CLIENT_SECRET: CLIENT_SECRET,
    SCARLET_BATTLENET_API_URL: stub.origin,
    SCARLET_BATTLENET_OAUTH_URL: `${stub.origin}/token`,
    SCARLET_BATTLENET_RENDER_ORIGIN: stub.origin,
    SCARLET_BATTLENET_REGION: "us",
  };
  const artisan = (...args) => artisanWith(settings, ...args);
  const refresh = (name) => artisan("battlenet:refresh", name.toLowerCase());
  const forgetPause = () => artisanWith({}, "cache:forget", "battlenet:pause");
  const row = (name, columns) => q(`select ${columns} from bnet_characters where name_key = '${name.toLowerCase()}'`);
  const hoursAhead = (name) => row(name, "round(extract(epoch from next_at - now()) / 3600.0)::int");
  const sectionCount = (name) => q(`select count(*) from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = '${name.toLowerCase()}'`);
  const body = (name, section) => q(`select s.body::text from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = '${name.toLowerCase()}' and s.section = ${section}`);

  const php = (code) => artisanWith({}, "tinker", `--execute=${code}`).trim();
  const onDisk = (file) => php(`echo Storage::disk('renders')->exists('${file.slice(0, 2)}/${file}') ? 'yes' : 'no';`);
  const forgetRenders = () => php(`foreach (${NS_MODELS}BnetCharacter::query()->whereIn('name_key', [${quoted}])->get() as $c) { foreach ([$c->main_file, $c->avatar_file] as $f) { if ($f) { Storage::disk('renders')->delete(${NS}Render::path($f)); } } }`);

  clean();
  try {
    forgetPause();
    run(`insert into characters (name, name_key, guid) values ${UPLOADED.map(([name, tail]) => `('${name}', '${name.toLowerCase()}', ${tail === null ? "null" : `'${GUID_PREFIX}${tail}'`})`).join(", ")};`);
    run(`insert into combatants (guid, name, first_seen_at, last_seen_at) values ${LOGGED.map(([name, tail]) => `('${GUID_PREFIX}${tail}', '${name}', now(), now())`).join(", ")};`);

    artisan("battlenet:enroll");
    expectEqual(row("Ashen-Quill", "tier || ',' || expect_id"), "3,6699", "an uploaded character is an Uploader and expects the GUID's last eight digits as its id");
    expectEqual(row("Pale-Ember", "tier || ',' || expect_id"), "2,32", "a combat log player is Logged and expects its GUID's id");
    expectEqual(row("Red-Thorn", "tier || ',' || coalesce(expect_id::text, 'none')"), "3,none", "a character with no GUID expects no id");

    refresh("Ashen-Quill");
    expectEqual(row("Ashen-Quill", "battlenet_id || ',' || level || ',' || class_id || ',' || race_id || ',' || gender || ',' || faction || ',' || ruleset_id || ',' || achievement_points || ',' || misses"), "6699,60,2,1,female,alliance,4,120,0", "the profile's fields");
    expectEqual(q("select count(*) from information_schema.columns where (table_name = 'bnet_characters' and column_name in ('guild_id', 'guild_slug', 'guild_name')) or (table_name = 'characters' and column_name like 'armory%')"), 0, "the character tables hold no Armory or guild column");
    expectEqual(q(`select g.battlenet_id || ',' || g.name || ',' || g.region || ',' || coalesce(g.roster_at::text, 'none') || ',' || m.level || ',' || m.class_id || ',' || m.race_id || ',' || coalesce(m.rank::text, 'none') from bnet_guilds g join bnet_guild_members m on m.guild_id = g.id where m.name_key = 'ashen-quill'`), `${GUILD_ID},Lantern Hall,us,none,60,2,1,none`, "the profile's guild and the member row, with no rank until a roster is read");
    expect(row("Ashen-Quill", "last_modified is not null and sections_login_at = last_login_at and checked_at is not null") === "t", "a stored read keeps the Last-Modified, the login its sections follow and the time it was read");
    expectEqual(hoursAhead("Ashen-Quill"), 720, "a read puts an Uploader's next read 30 days out");
    expectEqual(sectionCount("Ashen-Quill"), SECTIONS, "an Uploader keeps every section");
    expectEqual(q("select count(*) from bnet_character_sections where body::text like '%_links%' or body::text like '%transmog%' or body::text like '%display_string%'"), 0, "no section keeps _links, a transmog or a display string");
    expectEqual(body("Ashen-Quill", 11), "[100, 300]", "completed quests are a sorted list of ids");
    expectEqual(body("Ashen-Quill", 3).includes("900008"), false, "an achievement with no completion time is left out");
    expect(JSON.parse(body("Ashen-Quill", 1)).length === 2 && JSON.parse(body("Ashen-Quill", 1))[0].item === ITEMS.head, "equipment keeps its two items");
    expect(Object.keys(JSON.parse(body("Ashen-Quill", 2))).join() === "avatar,main-raw", "the media section is a map of its URLs");
    expectEqual(q("select string_agg(kind || ':' || name, ',' order by kind, id) from bnet_catalog where id >= 900000"), "achievement:Level 10,achievement:Level 20,item:Candle Cowl,item:Candle Tunic,reputation:Stormwind,reputation:Ironforge,stat:Total kills,stat:Times died,title:Private {name}", "the catalog holds the names of achievements, equipped items, stats, reputations and titles");

    const mainUrl = `${stub.origin}/assets/${MAIN}`;
    const avatarUrl = `${stub.origin}/assets/${AVATAR("v1")}`;
    const mainFile = `${sha1(mainUrl)}.png`;
    const avatarFile = `${sha1(avatarUrl)}.jpg`;
    expectEqual(row("Ashen-Quill", "main_file || ',' || avatar_file"), `${mainFile},${avatarFile}`, "an Uploader keeps its full-body render and its avatar, each named by the sha1 of its address");
    expectEqual(`${onDisk(mainFile)},${onDisk(avatarFile)}`, "yes,yes", "both files are on the renders disk");
    expectEqual(stub.assetRequests().length, 2, "each image was asked for once");
    const served = await fetch(`${ctx.base}/game-art/renders/${mainFile}`);
    expect(served.status === 200 && served.headers.get("content-type") === "image/png" && Buffer.from(await served.arrayBuffer()).equals(PNG), "the route serves the stored bytes as a png");
    expectEqual(served.headers.get("cache-control").split(", ").sort().join(", "), "immutable, max-age=31536000, public", "a render is cached for a year");
    const avatar = await fetch(`${ctx.base}/game-art/renders/${avatarFile}`);
    expect(avatar.status === 200 && avatar.headers.get("content-type") === "image/jpeg" && Buffer.from(await avatar.arrayBuffer()).equals(JPG), "the route serves the avatar as a jpeg");
    for (const bad of ["not-a-file.png", `${mainFile.toUpperCase()}`, `${sha1("x")}.gif`, `${sha1("x")}.png`, `${mainFile}.php`, `..%2F${mainFile}`]) {
      expectEqual((await fetch(`${ctx.base}/game-art/renders/${bad}`)).status, 404, `${bad} is not a render`);
    }

    const logged = stub.requests();
    const sent = logged.filter((request) => request.path.startsWith("/profile/"));
    expect(sent.length > 0 && sent.every((request) => request.headers["battlenet-namespace"] === "profile-forever-us" && request.query.locale === "en_US" && request.headers.authorization === "Bearer e2e-token"), "every profile request carries the namespace, the locale and the bearer token");
    expectEqual(logged.filter((request) => request.path === "/token").length, 1, "the app token is asked for once and kept");
    expectEqual(stub.sectionRequests("ashen-quill").length, SECTIONS, "one request for each section");

    const sectionsBefore = stub.sectionRequests("ashen-quill").length;
    refresh("Ashen-Quill");
    const profiles = stub.profileRequests("ashen-quill");
    expect(profiles.length === 2 && profiles[1].headers["if-modified-since"] !== undefined, "the second read asks with If-Modified-Since");
    expectEqual(stub.sectionRequests("ashen-quill").length, sectionsBefore, "a 304 reads no section");
    expectEqual(sectionCount("Ashen-Quill"), SECTIONS, "a 304 keeps the sections");

    refresh("Pale-Ember");
    expectEqual(row("Pale-Ember", "coalesce(main_file, 'none') || ',' || avatar_file"), `none,${avatarFile}`, "a Logged player keeps its avatar only, and the same address is the same file");
    expectEqual(stub.assetRequests().length, 2, "an address already stored is not asked for again");
    expectEqual(sectionCount("Pale-Ember"), SECTIONS, "a Logged player keeps every section");
    expectEqual(q("select string_agg(s.section::text, ',' order by s.section) from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = 'pale-ember'"), Array.from({ length: SECTIONS }, (_, index) => index + 1).join(","), "the Logged sections are all fourteen");
    expectEqual(hoursAhead("Pale-Ember"), 720, "a read puts a Logged player's next read 30 days out");

    stub.setAvatar("v2");
    run(`update bnet_characters set sections_login_at = null where name_key = 'ashen-quill'; update bnet_character_sections set fetched_at = now() - interval '8 days' where section = ${MEDIA} and character_id in (select id from bnet_characters where name_key = 'ashen-quill')`);
    refresh("Ashen-Quill");
    const newAvatar = `${sha1(`${stub.origin}/assets/${AVATAR("v2")}`)}.jpg`;
    expectEqual(row("Ashen-Quill", "main_file || ',' || avatar_file"), `${mainFile},${newAvatar}`, "a changed address stores a new file and leaves the full-body render alone");
    expectEqual(`${onDisk(newAvatar)},${onDisk(avatarFile)}`, "yes,yes", "the replaced file stays until it is pruned");
    expectEqual(stub.assetRequests().length, 3, "only the changed address was asked for");
    const download = (name) => artisanWith(settings, "tinker", `--execute=echo app(${NS}Client::class)->download('${stub.origin}/assets/${name}', sys_get_temp_dir().'/e2e-render')->outcome->value; @unlink(sys_get_temp_dir().'/e2e-render');`).trim();
    expectEqual(download("html.jpg"), "refused", "a body that is not an image is refused");
    expectEqual(download("lying.png"), "refused", "jpeg bytes under a png type are refused");
    expectEqual(download("main.png"), "ok", "a png is stored");
    expectEqual(artisanWith(settings, "tinker", `--execute=echo app(${NS}Client::class)->download('http://elsewhere.invalid/assets/main.png', sys_get_temp_dir().'/e2e-render')->outcome->value;`).trim(), "refused", "an address outside the render origin is never asked");
    const orphan = sha1("orphan");
    php(`Storage::disk('renders')->put('${orphan.slice(0, 2)}/${orphan}.png', 'x'); Storage::disk('renders')->put('${sha1("fresh").slice(0, 2)}/${sha1("fresh")}.png', 'x'); touch(Storage::disk('renders')->path('${orphan.slice(0, 2)}/${orphan}.png'), time() - 8 * 86400); touch(Storage::disk('renders')->path('${avatarFile.slice(0, 2)}/${avatarFile}'), time() - 8 * 86400);`);
    artisanWith({}, "renders:prune");
    expectEqual(`${onDisk(`${orphan}.png`)},${onDisk(avatarFile)}`, "no,yes", "an unnamed file older than 7 days is pruned, and an old file another row still names stays");
    expectEqual(`${onDisk(`${sha1("fresh")}.png`)},${onDisk(newAvatar)},${onDisk(mainFile)}`, "yes,yes,yes", "an unnamed file under 7 days old and every named file stay");
    php(`Storage::disk('renders')->delete('${sha1("fresh").slice(0, 2)}/${sha1("fresh")}.png'); echo 'done';`);

    refresh("Dusk-Marrow");
    expectEqual(row("Dusk-Marrow", "misses"), 1, "a 404 counts a miss");
    expectEqual(hoursAhead("Dusk-Marrow"), 24, "a missing character is asked for again in a day");
    run("update bnet_characters set misses = 6 where name_key = 'dusk-marrow'");
    refresh("Dusk-Marrow");
    expectEqual(hoursAhead("Dusk-Marrow"), 168, "after seven misses it is asked for weekly");
    run("update bnet_characters set misses = 14 where name_key = 'dusk-marrow'");
    refresh("Dusk-Marrow");
    expectEqual(row("Dusk-Marrow", "misses"), 15, "an Uploader row is never dropped for its misses");

    run("update bnet_characters set misses = 14 where name_key = 'late-comer'");
    refresh("Late-Comer");
    expectEqual(q("select count(*) from bnet_characters where name_key = 'late-comer'"), 0, "a Logged row is dropped after 15 misses");

    const stormBefore = stub.profileRequests("storm-hollow").length;
    refresh("Storm-Hollow");
    expectEqual(stub.profileRequests("storm-hollow").length, stormBefore + 1, "the 429 was asked once");
    expectEqual(row("Storm-Hollow", "misses"), 0, "a slow-down leaves the misses alone");
    expectEqual(hoursAhead("Storm-Hollow"), 1, "a slow-down puts the character back an hour");
    const asked = stub.requests().length;
    refresh("Ashen-Quill");
    expectEqual(stub.requests().length, asked, "no request goes out while the pause after a 429 runs");
    expectEqual(row("Ashen-Quill", "misses"), 0, "a request held back by the pause leaves the misses alone");
    forgetPause();

    refresh("Red-Thorn");
    expectEqual(row("Red-Thorn", "battlenet_id"), 222, "a character with no GUID takes the profile's id");
    const redBefore = stub.sectionRequests("red-thorn").length;
    const redSnapshots = () => q("select count(*) from bnet_character_snapshots s join bnet_characters c on c.id = s.character_id where c.name_key = 'red-thorn'");
    expectEqual(redSnapshots(), 1, "the first read of a character wrote its snapshot");
    run("insert into bnet_character_snapshots (character_id, login_at, level, figures, created_at, updated_at) select id, now() - interval '400 days', 1, '{}'::jsonb, now(), now() from bnet_characters where name_key = 'red-thorn'");
    expectEqual(redSnapshots(), 2, "an older snapshot of the previous owner is held");
    refresh("Red-Thorn");
    expectEqual(row("Red-Thorn", "battlenet_id"), 223, "a name another character took restarts on the new id");
    expectEqual(redSnapshots(), 1, "a name another character took deletes the snapshots of the first owner and keeps the new one");
    expectEqual(stub.sectionRequests("red-thorn").length, redBefore + SECTIONS, "the new owner's sections are all read again");
    expectEqual(row("Red-Thorn", "misses"), 0, "a new owner is no miss");

    refresh("Wrong-Hand");
    expectEqual(row("Wrong-Hand", "coalesce(battlenet_id::text, 'none') || ',' || misses"), "none,1", "a profile whose id is not the GUID's counts as missing");
    expectEqual(sectionCount("Wrong-Hand"), 0, "a profile that is not the character's stores no section");

    refresh("Odd-Body");
    expectEqual(hoursAhead("Odd-Body"), 24, "a profile with no level is refused for a day");
    expectEqual(row("Odd-Body", "battlenet_id is null and level is null"), "t", "a refused profile stores nothing");
    expectEqual(sectionCount("Odd-Body"), 0, "a refused profile reads no section");

    artisanWith({}, "cache:forget", "battlenet:unreadable:equipment");
    refresh("Odd-Section");
    expectEqual(sectionCount("Odd-Section"), SECTIONS - 1, "a body that lacks its keys is not stored and the others are");
    expectEqual(q("select count(*) from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = 'odd-section' and s.section = 1"), 0, "nothing of the refused equipment body is stored");
    expectEqual(row("Odd-Section", "sections_login_at is null"), "t", "the character is read again after the refused section");
    expectEqual(hoursAhead("Odd-Section"), 24, "a refused section puts the character back a day");
    expectEqual(artisanWith({}, "tinker", "--execute=echo cache()->has('battlenet:unreadable:equipment') ? 'warned' : 'silent';").trim(), "warned", "the refused section is warned about once a day");

    snapshotsFollowTheReads({ run, q, refresh, stub });

    await guilds({ run, q, row, stub, settings, forgetPause });
    await guildPage({ ctx, run });
    await hiddenNames({ run, q, row, stub, settings, php, sectionCount });

    run("update bnet_characters set next_at = now() + interval '1 day' where name_key <> 'pale-ember'; update bnet_characters set next_at = now() - interval '1 minute' where name_key = 'pale-ember'");
    const profilesBefore = stub.profileRequests("pale-ember").length;
    artisanWith({ ...settings, QUEUE_CONNECTION: "sync" }, "battlenet:enqueue");
    expectEqual(stub.profileRequests("pale-ember").length, profilesBefore + 1, "enqueue picks the due character and its job reads it");
    expectEqual(row("Pale-Ember", "next_at > now() + interval '29 days'"), "t", "the job set the next read");

    await cadence({ run, q, row, stub, settings });

    await rulesets({ run, q, row, settings });
    await playerPage({ ctx, run, q, artisan });
    await characterPage({ ctx, run, q });
    await armoryAnswer({ ctx, run, q, refresh, php, setAvatar: stub.setAvatar });
    await historyMergesTheSources({ ctx, run, q, artisan, stub });

    const requestsBefore = stub.requests().length;
    const rowsBefore = q("select count(*) from bnet_characters");
    const guildsBefore = q("select count(*) || ',' || (select count(*) from bnet_guild_members) from bnet_guilds");
    const off = { ...settings, BATTLENET_CLIENT_ID: "" };
    for (const command of [["battlenet:enroll"], ["battlenet:enqueue"], ["battlenet:guilds"], ["battlenet:achievements"], ["battlenet:refresh", "ashen-quill"]]) artisanWith(off, ...command);
    expectEqual(stub.requests().length, requestsBefore, "without a client id no command asks Blizzard");
    expectEqual(q("select count(*) from bnet_characters"), rowsBefore, "without a client id no command changes a row");
    expectEqual(q("select count(*) || ',' || (select count(*) from bnet_guild_members) from bnet_guilds"), guildsBefore, "without a client id no command changes a guild");
  } finally {
    forgetRenders();
    clean();
    artisanWith({}, "cache:forget", "battlenet:pause");
    artisanWith({}, "cache:forget", "battlenet:token");
    stub.close();
  }
}

async function hiddenNames({ run, q, row, stub, settings, php, sectionCount }) {
  const NAME = "Ashen-Quill";
  const KEY = NAME.toLowerCase();
  const sync = { ...settings, QUEUE_CONNECTION: "sync" };
  const facts = () => php(String.raw`echo json_encode(app(App\Actions\Battlenet\ResolveCharacters::class)->handle(['${KEY}'])['${KEY}']->facts ?? []);`);
  const roster = () => php(String.raw`echo json_encode(app(App\Actions\Battlenet\ListGuildRosters::class)->handle([${GUILD_ID}]));`);
  const held = () => q(`select (select count(*) from bnet_characters where name_key = '${KEY}') || ',' || (select count(*) from bnet_guild_members where name_key = '${KEY}')`);
  const files = row(NAME, "main_file || ',' || avatar_file").split(",");
  const named = (file) => q(`select count(*) from bnet_characters where main_file = '${file}' or avatar_file = '${file}'`);
  const snapshots = () => Number(q(`select count(*) from bnet_character_snapshots s join bnet_characters c on c.id = s.character_id where c.name_key = '${KEY}'`));
  const holders = files.map(named);
  const idBefore = row(NAME, "id");

  expect(Object.keys(JSON.parse(facts())).length > 0 && roster().includes(NAME), "before hiding the armory and the guild roster hold the name");
  expectEqual(`${held()},${sectionCount(NAME) > 0}`, "1,1,true", "before hiding the name has a profile, a section and a guild member row");

  run(`insert into accounts (id) values (${HIDING_ACCOUNT}); insert into identities (account_id, provider, subject, created_at) values (${HIDING_ACCOUNT}, 'battlenet', 'e2e-hidden', now()); insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) select id, 9990, '${NAME}', '${KEY}', true, now(), 1, '{}'::jsonb from identities where subject = 'e2e-hidden'`);
  try {
    expectEqual(facts(), "[]", "a hidden name is left out of the armory answer before any purge");
    expect(!roster().includes(NAME), "a hidden name is left out of a guild roster before any purge");

    run(`update bnet_characters set next_at = now() - interval '1 minute' where name_key = '${KEY}'`);
    const asked = stub.profileRequests(KEY).length;
    artisanWith(sync, "battlenet:enqueue");
    expectEqual(stub.profileRequests(KEY).length, asked, "the scheduler never picks a hidden name");

    expectEqual(snapshots() > 0, true, "before the purge the hidden name has a snapshot");
    expect(artisanWith(settings, "battlenet:purge-hidden").includes("1 characters"), "the purge reports the deleted profile");
    expectEqual(snapshots(), 0, "the purge deletes the snapshots of the name");
    expectEqual(`${held()},${sectionCount(NAME)},${named(files[0])},${named(files[1])}`, `0,0,0,${holders[0] - 1},${holders[1] - 1}`, "the purge deletes the profile, its sections, its guild member row and its render references: each render address loses one holder");

    artisanWith(settings, "battlenet:enroll");
    expectEqual(held(), "0,0", "the enroll run gives a hidden name no row");
    run("update bnet_guilds set next_at = now() - interval '1 minute', last_modified = null where slug = 'lantern-hall'");
    artisanWith(sync, "battlenet:guilds");
    expectEqual(held(), "0,0", "a roster that lists a hidden name stores no row for it");
    expect(q("select count(*) from bnet_guild_members m join bnet_guilds g on g.id = m.guild_id where g.slug = 'lantern-hall'") > 0, "the rest of that roster is stored");
  } finally {
    run(`delete from accounts where id = ${HIDING_ACCOUNT}`);
  }

  artisanWith(settings, "battlenet:enroll");
  expectEqual(row(NAME, "count(*)"), 1, "an unhidden name is enrolled by the next enroll run");
  expect(row(NAME, "id") !== idBefore, "an unhidden name starts a new row");
  const asked = stub.profileRequests(KEY).length;
  run(`update bnet_characters set next_at = now() - interval '1 minute' where name_key = '${KEY}'`);
  artisanWith(sync, "battlenet:enqueue");
  expectEqual(stub.profileRequests(KEY).length, asked + 1, "an unhidden name is read again");
}

async function rulesets({ run, q, row, settings }) {
  const tinker = (code) => artisanWith(settings, "tinker", `--execute=${code}`).trim();
  const keys = WALKERS.map(([name]) => `'${name.toLowerCase()}'`).join(", ");
  const id = (name) => Number(q(`select id from characters where name_key = '${name.toLowerCase()}'`));
  const mine = new Set();
  const kind = (name) => tinker(`echo app(${RESOLVER}::class)->handle(${id(name)})?->value ?? 'none';`);
  const refreshed = (name) => {
    const queued = tinker(`Queue::fake(); Artisan::call('battlenet:refresh', ['name' => '${name.toLowerCase()}']); $jobs = Queue::pushed(${JOB}::class); $unique = new ${UNIQUE}(app(${CACHE}::class)); foreach ($jobs as $job) { $unique->release($job); } echo $jobs->map(fn ($job) => $job->characterId)->unique()->sort()->implode(',');`);
    return queued === "" ? [] : queued.split(",").map(Number).filter((characterId) => mine.has(characterId));
  };

  run(`insert into realms (id, kind, source) values (${REALM_ID}, null, 'battlenet'); insert into characters (name, name_key, guid) values ${WALKERS.map(([name, tail]) => `('${name}', '${name.toLowerCase()}', ${tail === null ? "null" : `'${GUID_PREFIX}${tail}'`})`).join(", ")}; update characters set home_realm_id = ${REALM_ID} where name_key in ('pvp-walker', 'pvp-mate', 'realm-mate'); update characters set declared_kind = 'hardcore' where name_key = 'declared-walker';`);
  for (const [name] of WALKERS) mine.add(id(name));
  run(`insert into rulesets (key, war_mode, kind) values ('unidentified', 'unknown', null), ('hardcore', 'unknown', 'hardcore') on conflict (key) do nothing; insert into sessions (character_id, session_start, ruleset_id, start_at, end_at, played_ms, lines, has_start, ended, groups, extra, decoded_at, decoder_version) select c.id, 1000, (select id from rulesets where key = case when c.name_key = 'declared-walker' then 'hardcore' else 'unidentified' end), now(), now(), 0, 0, true, true, '{}', '{}', now(), 32767 from characters c where c.name_key in (${keys}) and c.name_key not in ('role-walker', 'rppvp-walker')`);
  run(`insert into accounts (id) values (${ACCOUNT_IDS[0]}), (${ACCOUNT_IDS[1]}); insert into installs (id, public_key, account_id) values (gen_random_uuid(), decode(md5(random()::text), 'hex'), ${ACCOUNT_IDS[0]}), (gen_random_uuid(), decode(md5(random()::text), 'hex'), ${ACCOUNT_IDS[1]}); insert into install_character (install_id, character_id) select i.id, c.id from installs i, characters c where (i.account_id = ${ACCOUNT_IDS[0]} and c.name_key = 'pvp-walker') or (i.account_id = ${ACCOUNT_IDS[1]} and c.name_key = 'pvp-mate')`);
  artisanWith(settings, "battlenet:enroll");

  expectEqual(kind("Plain-Walker"), "none", "a character Blizzard has not been asked about has no kind");
  expectEqual(refreshed("Plain-Walker").join(), id("Plain-Walker"), "a Normal profile files the character's sessions under Normal");
  expectEqual(`${row("Plain-Walker", "ruleset_id")},${kind("Plain-Walker")}`, "2,normal", "Blizzard's id 2 is Normal");

  expectEqual(refreshed("Role-Walker").length, 0, "a character with no session queues nothing");
  expectEqual(`${row("Role-Walker", "ruleset_id")},${kind("Role-Walker")}`, "3,roleplay", "Blizzard's id 3 is Roleplay");
  refreshed("Rppvp-Walker");
  expectEqual(`${row("Rppvp-Walker", "ruleset_id")},${kind("Rppvp-Walker")}`, "15,roleplay-pvp", "Blizzard's id 15 is Roleplay PvP");

  expectEqual(refreshed("Declared-Walker").length, 0, "a declared kind keeps its sessions where they are");
  expectEqual(`${row("Declared-Walker", "ruleset_id")},${kind("Declared-Walker")}`, "2,hardcore", "a declaration wins over Blizzard's profile");

  expectEqual(refreshed("Odd-Walker").length, 0, "an id Blizzard has no kind for queues nothing");
  expectEqual(`${row("Odd-Walker", "ruleset_id")},${kind("Odd-Walker")}`, "77,none", "an unknown id is stored and leaves the kind unknown");

  const mateQueued = refreshed("Pvp-Mate").join();
  const mateState = q(`select (select count(*) from sessions where character_id = ${id("Pvp-Mate")}) || ',' || coalesce((select ruleset_id::text from bnet_characters where name_key = 'pvp-mate'), 'norow') || ',' || coalesce((select last_modified::text from bnet_characters where name_key = 'pvp-mate'), 'nolm')`);
  expectEqual(mateQueued, id("Pvp-Mate"), `${mateState} one voter refiles the character's own sessions only`);
  expectEqual(`${row("Pvp-Mate", "ruleset_id")},${kind("Pvp-Mate")}`, "1,pvp", "Blizzard's id 1 is PvP");
  expectEqual(q(`select coalesce(kind, 'none') from realms where id = ${REALM_ID}`), "none", "one voter does not teach the realm");
  expectEqual(kind("Realm-Mate"), "none", "a character with no profile on an unlearned realm has no kind");

  const widened = refreshed("Pvp-Walker");
  expectEqual(q(`select kind || ',' || source from realms where id = ${REALM_ID}`), "pvp,battlenet", "two voters teach the realm the kind");
  expectEqual(kind("Realm-Mate"), "pvp", "a character with no profile takes its learned realm's kind");
  expect([id("Pvp-Walker"), id("Pvp-Mate"), id("Realm-Mate")].every((characterId) => widened.includes(characterId)), `a learned realm refiles the sessions of every character on it (queued ${widened.join()} of ${[...mine].join()}; sessions ${q(`select string_agg(character_id || ':' || ruleset_id, ' ') from sessions where character_id in (${[...mine].join(",")})`)})`);

  expectEqual(refreshed("Pvp-Walker").length, 0, "a 304 refiles nothing");
  expectEqual(refreshed("Pvp-Mate").length, 0, "a second read with the same ruleset refiles nothing");

  run(`update realms set kind = null where id = ${REALM_ID}`);
  const daily = tinker(`Queue::fake(); Artisan::call('rulesets:refile'); echo Artisan::output();`);
  expectEqual(`${/(\d+) realms re-decided/.exec(daily)?.[1] ?? daily},${q(`select coalesce(kind, 'none') from realms where id = ${REALM_ID}`)}`, "1,pvp", "the daily refile re-decides a realm from rulesets stored before");
}

async function guilds({ run, q, row, stub, settings, forgetPause }) {
  const artisan = (...args) => artisanWith({ ...settings, QUEUE_CONNECTION: "sync" }, ...args);
  const guild = (slug, columns) => q(`select ${columns} from bnet_guilds where slug = '${slug}'`);
  const members = (slug) => q(`select coalesce(string_agg(m.name_key, ',' order by m.name_key), '') from bnet_guild_members m join bnet_guilds g on g.id = m.guild_id where g.slug = '${slug}'`);
  const memberOf = (key, columns) => q(`select coalesce(string_agg((${columns})::text, ' ' order by g.battlenet_id), '') from bnet_guild_members m join bnet_guilds g on g.id = m.guild_id where m.name_key = '${key}'`);
  const hoursAhead = (slug) => guild(slug, "round(extract(epoch from next_at - now()) / 3600.0)::int");
  const fetch = (slug) => {
    run(`update bnet_guilds set next_at = case when slug = '${slug}' then now() - interval '1 minute' else now() + interval '2 days' end`);
    artisan("battlenet:guilds");
  };
  const addGuild = (id, slug, name) => run(`insert into bnet_guilds (battlenet_id, region, slug, name, next_at, created_at, updated_at) values (${id}, 'us', '${slug}', '${name}', now() + interval '2 days', now(), now())`);
  const addMember = (id, key, name) => run(`insert into bnet_guild_members (guild_id, name_key, name, level, class_id, race_id) select id, '${key}', '${name}', 30, 2, 1 from bnet_guilds where region = 'us' and battlenet_id = ${id}`);
  forgetPause();

  expectEqual(members("lantern-hall"), "ashen-quill,odd-section,red-thorn", "a profile makes its character a member of its guild");
  expectEqual(guild("lantern-hall", "roster_at is null and next_at <= now()"), "t", "a guild a profile named waits for its roster");

  addGuild(900088, "ember-court", "Ember Court");
  addMember(900088, "wandering-soul", "Wandering-Soul");
  fetch("lantern-hall");
  expectEqual(members("lantern-hall"), "ashen-quill,pale-ember,tiny-sprout,wandering-soul", "the roster replaces the stored members whole");
  expectEqual(memberOf("tiny-sprout", "m.level"), 4, "a member below level 10 is kept");
  expectEqual(memberOf("ashen-quill", "m.rank"), 0, "the roster gives the rank");
  expectEqual(memberOf("wandering-soul", "g.battlenet_id"), GUILD_ID, "a member who left another guild is removed from it");
  expectEqual(guild("lantern-hall", "faction || ',' || ruleset_id || ',' || member_count || ',' || (created_ts is not null) || ',' || (roster_at is not null) || ',' || misses"), "alliance,4,4,true,true,0", "the guild's own body is stored");
  expectEqual(hoursAhead("lantern-hall"), 24, "a guild with an Uploader member is read again in a day");
  expectEqual(`${stub.guildRequests("lantern-hall").length},${stub.guildRequests("lantern-hall", "/roster").length}`, "1,1", "one request for the guild and one for its roster");
  expect(stub.guildRequests("lantern-hall", "/roster").every((request) => request.headers["battlenet-namespace"] === "profile-forever-us" && request.headers.authorization === "Bearer e2e-token"), "a roster request carries the namespace and the token");

  fetch("ember-court");
  expectEqual(members("ember-court"), "ember-warden", "a guild's roster is stored under the guild whose profile named it");
  expectEqual(hoursAhead("ember-court"), 168, "a guild with no Uploader member is read again in a week");

  addMember(GUILD_ID, "guild-hopper", "Guild-Hopper");
  artisanWith(settings, "battlenet:refresh", "guild-hopper");
  expectEqual(memberOf("guild-hopper", "g.battlenet_id"), 900099, "a profile that names another guild removes the member from the old one");
  expectEqual(guild("quiet-court", "battlenet_id"), 900099, "the other guild is stored from the profile");

  run("update bnet_characters set last_modified = null where name_key = 'pale-ember'");
  artisanWith(settings, "battlenet:refresh", "pale-ember");
  expectEqual(memberOf("pale-ember", "g.battlenet_id"), "", "a profile that names no guild removes the member");

  fetch("lantern-hall");
  const rosterAsks = stub.guildRequests("lantern-hall", "/roster");
  expect(rosterAsks.length === 2 && rosterAsks[1].headers["if-modified-since"] !== undefined, "the second roster read asks with If-Modified-Since");
  expectEqual(stub.guildRequests("lantern-hall").length, 1, "a 304 reads no guild body");
  expectEqual(members("lantern-hall"), "ashen-quill,tiny-sprout,wandering-soul", "a 304 keeps the stored roster");

  stub.setRoster("lantern-hall", "v2");
  fetch("lantern-hall");
  expectEqual(members("lantern-hall"), "ashen-quill,new-face,tiny-sprout", "a changed roster replaces the old one and drops who left");
  expectEqual(`${memberOf("tiny-sprout", "m.level")},${memberOf("ashen-quill", "m.rank")}`, "5,1", "a member's level and rank follow the roster");
  expectEqual(memberOf("wandering-soul", "g.battlenet_id"), "", "a member of no roster is in no guild");

  const before = guild("lantern-hall", "roster_at || ',' || last_modified");
  artisanWith({}, "cache:forget", "battlenet:unreadable:guild roster");
  stub.setRoster("lantern-hall", "bad");
  const bodiesBefore = stub.guildRequests("lantern-hall").length;
  fetch("lantern-hall");
  expectEqual(members("lantern-hall"), "ashen-quill,new-face,tiny-sprout", "a roster body with a member that lacks a field stores nothing");
  expectEqual(memberOf("ashen-quill", "m.rank"), 1, "a refused roster leaves every rank");
  expectEqual(guild("lantern-hall", "roster_at || ',' || last_modified"), before, "a refused roster leaves the roster time and its Last-Modified");
  expectEqual(stub.guildRequests("lantern-hall").length, bodiesBefore, "a refused roster asks for no guild body");
  expectEqual(hoursAhead("lantern-hall"), 24, "a refused roster is read again in a day");
  expectEqual(artisanWith({}, "tinker", "--execute=echo cache()->has('battlenet:unreadable:guild roster') ? 'warned' : 'silent';").trim(), "warned", "a refused roster is warned about once a day");

  addGuild(900066, "gone-guild", "Gone Guild");
  fetch("gone-guild");
  expectEqual(guild("gone-guild", "misses"), 1, "a guild the API does not hold counts a miss");
  expectEqual(hoursAhead("gone-guild"), 24, "a missing guild is asked for again in a day");
  run("update bnet_guilds set misses = 14 where slug = 'gone-guild'");
  fetch("gone-guild");
  expectEqual(q("select count(*) from bnet_guilds where slug = 'gone-guild'"), 0, "a guild with no Uploader member is dropped after 15 misses");

  expect(artisanWith(settings, "battlenet:status").includes("guilds: "), "the status counts the guilds");
  run("update bnet_guilds set next_at = now() + interval '1 day'");
}
