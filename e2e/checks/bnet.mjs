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
import path from "node:path";
import { runner } from "../market-seed.mjs";
import { CLIENT_ID, CLIENT_SECRET } from "../bnet-stub.mjs";
import { Skip } from "../support.mjs";

const REPO = path.resolve(import.meta.dirname, "..", "..");
const GUID_PREFIX = "Player-6099-";
const NAMES = ["Ashen-Quill", "Pale-Ember", "Dusk-Marrow", "Storm-Hollow", "Late-Comer", "Odd-Body", "Odd-Section", "Red-Thorn", "Wrong-Hand"];
const UPLOADED = [
  ["Ashen-Quill", "00001A2B"],
  ["Dusk-Marrow", "0000000A"],
  ["Storm-Hollow", "0000000B"],
  ["Odd-Body", "0000000D"],
  ["Odd-Section", "0000000E"],
  ["Red-Thorn", null],
  ["Wrong-Hand", "00000001"],
];
const LOGGED = [
  ["Pale-Ember", "00000020"],
  ["Late-Comer", "0000000C"],
];
const SECTIONS = 14;
const LOGGED_SECTIONS = 3;

function expect(condition, message) {
  if (!condition) throw new Error(message);
}

function expectEqual(actual, wanted, what) {
  if (String(actual) !== String(wanted)) throw new Error(`${what}: expected ${wanted}, got ${actual}`);
}

const STUB = path.join(REPO, "e2e", "bnet-stub.mjs");
const STARTUP_MS = 30_000;

function stubCommand() {
  return process.env.E2E_STUB_COMMAND ? JSON.parse(process.env.E2E_STUB_COMMAND) : ["node", STUB];
}

async function startStub() {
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

function artisanWith(settings, ...args) {
  const given = artisanCommand();
  const pairs = Object.entries(settings).map(([key, value]) => `${key}=${value}`);
  const at = given.indexOf("env");
  const command = at === -1 ? given : [...given.slice(0, at + 1), ...pairs, ...given.slice(at + 1)];
  const env = at === -1 ? { ...process.env, ...settings } : process.env;
  return execFileSync(command[0], [...command.slice(1), ...args], { encoding: "utf8", env, cwd: REPO });
}

export async function commandsReadTheProfilesAndSections() {
  const run = runner();
  const q = (statement) => run(statement).trim();
  const quoted = NAMES.map((name) => `'${name.toLowerCase()}'`).join(", ");
  const started = q("select now() - interval '1 second'");
  const clean = () => {
    run(`delete from bnet_characters where created_at >= '${started}'; delete from bnet_characters where name_key in (${quoted}); delete from characters where name_key in (${quoted}); delete from combatants where guid like '${GUID_PREFIX}%'; delete from bnet_catalog where id >= 900000;`);
  };
  const stub = await startStub();
  const settings = {
    BATTLENET_CLIENT_ID: CLIENT_ID,
    BATTLENET_CLIENT_SECRET: CLIENT_SECRET,
    SCARLET_BATTLENET_API_URL: stub.origin,
    SCARLET_BATTLENET_OAUTH_URL: `${stub.origin}/token`,
    SCARLET_BATTLENET_REGION: "us",
  };
  const artisan = (...args) => artisanWith(settings, ...args);
  const refresh = (name) => artisan("battlenet:refresh", name.toLowerCase());
  const forgetPause = () => artisanWith({}, "cache:forget", "battlenet:pause");
  const row = (name, columns) => q(`select ${columns} from bnet_characters where name_key = '${name.toLowerCase()}'`);
  const hoursAhead = (name) => row(name, "round(extract(epoch from next_at - now()) / 3600.0)::int");
  const sectionCount = (name) => q(`select count(*) from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = '${name.toLowerCase()}'`);
  const body = (name, section) => q(`select s.body::text from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = '${name.toLowerCase()}' and s.section = ${section}`);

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
    expectEqual(row("Ashen-Quill", "guild_id || ',' || guild_slug || ',' || guild_name"), "77,lantern-hall,Lantern Hall", "the guild on the character row");
    expect(row("Ashen-Quill", "last_modified is not null and sections_login_at = last_login_at and checked_at is not null") === "t", "a stored read keeps the Last-Modified, the login its sections follow and the time it was read");
    expectEqual(hoursAhead("Ashen-Quill"), 24, "an Uploader who logged in lately is read again in a day");
    expectEqual(sectionCount("Ashen-Quill"), SECTIONS, "an Uploader keeps every section");
    expectEqual(q("select count(*) from bnet_character_sections where body::text like '%_links%' or body::text like '%transmog%' or body::text like '%display_string%'"), 0, "no section keeps _links, a transmog or a display string");
    expectEqual(body("Ashen-Quill", 11), "[100, 300]", "completed quests are a sorted list of ids");
    expectEqual(body("Ashen-Quill", 3).includes("900008"), false, "an achievement with no completion time is left out");
    expect(JSON.parse(body("Ashen-Quill", 1)).length === 2 && JSON.parse(body("Ashen-Quill", 1))[0].item === 1001, "equipment keeps its two items");
    expect(Object.keys(JSON.parse(body("Ashen-Quill", 2))).join() === "avatar,main-raw", "the media section is a map of its URLs");
    expectEqual(q("select string_agg(kind || ':' || name, ',' order by kind, id) from bnet_catalog where id >= 900000"), "achievement:Level 10,achievement:Level 20,reputation:Stormwind,stat:Total kills,stat:Times died,title:Private", "the catalog holds the names of achievements, stats, reputations and titles");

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
    expectEqual(sectionCount("Pale-Ember"), LOGGED_SECTIONS, "a Logged player keeps only equipment, media and specializations");
    expectEqual(q("select string_agg(s.section::text, ',' order by s.section) from bnet_character_sections s join bnet_characters c on c.id = s.character_id where c.name_key = 'pale-ember'"), "1,2,7", "the Logged sections");
    expectEqual(hoursAhead("Pale-Ember"), 168, "a Logged player is read again in a week");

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
    refresh("Red-Thorn");
    expectEqual(row("Red-Thorn", "battlenet_id"), 223, "a name another character took restarts on the new id");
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

    run("update bnet_characters set next_at = now() + interval '1 day' where name_key <> 'pale-ember'; update bnet_characters set next_at = now() - interval '1 minute' where name_key = 'pale-ember'");
    const profilesBefore = stub.profileRequests("pale-ember").length;
    artisanWith({ ...settings, QUEUE_CONNECTION: "sync" }, "battlenet:enqueue");
    expectEqual(stub.profileRequests("pale-ember").length, profilesBefore + 1, "enqueue picks the due character and its job reads it");
    expectEqual(row("Pale-Ember", "next_at > now() + interval '23 hours'"), "t", "the job set the next read");

    const requestsBefore = stub.requests().length;
    const rowsBefore = q("select count(*) from bnet_characters");
    const off = { ...settings, BATTLENET_CLIENT_ID: "" };
    for (const command of [["battlenet:enroll"], ["battlenet:enqueue"], ["battlenet:refresh", "ashen-quill"]]) artisanWith(off, ...command);
    expectEqual(stub.requests().length, requestsBefore, "without a client id no command asks Blizzard");
    expectEqual(q("select count(*) from bnet_characters"), rowsBefore, "without a client id no command changes a row");
  } finally {
    clean();
    artisanWith({}, "cache:forget", "battlenet:pause");
    artisanWith({}, "cache:forget", "battlenet:token");
    stub.close();
  }
}
