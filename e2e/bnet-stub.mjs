/**
 * A local stand-in for Blizzard's token endpoint and WoW Forever profile API, for the Battle.net checks. It answers
 * the invented characters below and keeps a log of every request, so a check reads what the site asked for.
 *
 *   node e2e/bnet-stub.mjs serve [port]        listens on 127.0.0.1 (port 0 picks one), prints "listening <origin>",
 *                                              and stops by itself after 30 minutes
 *   node e2e/bnet-stub.mjs ask <port> <path>   prints the answer of GET <path> from a stub on this machine
 *   node e2e/bnet-stub.mjs stop <port>         stops it
 *
 * It serves guilds at /data/wow/guild/{slug} and /data/wow/guild/{slug}/roster, whose roster version
 * /_stub/roster/{slug}/{version} sets ("v1" until then; "bad" is a body a member of which has no level).
 *
 * It also serves the images the media section points at: /assets/main.png, /assets/avatar-<version>.jpg (the version is
 * "v1" until /_stub/avatar/<version> sets another), /assets/html.jpg (not an image) and /assets/lying.png (jpeg bytes
 * under a png type).
 *
 * It serves item media at /data/wow/media/item/{id}: the icon asset of an id is /assets/<id>.jpg, and ICON_ITEMS.missing is a 404.
 *
 * It serves the achievement index and the achievements of ACHIEVEMENTS at /data/wow/achievement/{id}: a level and a skill
 * achievement of a class and a profession category, a zone of one character, and a dungeon, a raid, a rank, a reputation
 * and two other achievements, each with the category, the account-wide flag and the criteria the site reads.
 *
 * It serves Blizzard's auction index (/data/wow/ruleset/{id}/auctions/), houses and commodities (e2e/auction-fixtures.mjs),
 * stamped Last-Modified with the time /_stub/auctions/<epoch seconds> sets, and answers 304 to a matching
 * If-Modified-Since on a house. AHledger's /v1/markets and /v1/pricetable/{id} are served too, scanned at the time
 * /_stub/ledger/<epoch seconds> sets, with an ETag and 304.
 *
 * The check runs the commands through E2E_STUB_COMMAND (a JSON array, default `["node", "<repo>/e2e/bnet-stub.mjs"]`), so
 * a site that runs in a container gets a stub in the same container: on Windows
 * `["<git>/bin/bash.exe", "<repo>/bin/run", "node", "e2e/bnet-stub.mjs"]`, with E2E_ARTISAN running artisan through
 * `bin/run` as well. The log is at /_stub/log.
 */

import http from "node:http";
import { auctionCommodities, auctionHouse, auctionIndex, ledgerMarkets, ledgerTable, LEDGER_MARKETS } from "./auction-fixtures.mjs";

export const CLIENT_ID = "e2e-client";
export const CLIENT_SECRET = "e2e-secret";
export const TOKEN = "e2e-token";
const LAST_MODIFIED = "Tue, 01 Dec 2026 10:00:00 GMT";
export const GUILD_ID = 900077;
const DAY_MS = 86_400_000;
const LAST_LOGIN = Date.now() - 2 * DAY_MS;

export const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==", "base64");
export const JPG = Buffer.from("/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=", "base64");

export const ITEMS = { head: 900301, chest: 900302 };
export const TREES = [[900401, "Ember Path"], [900402, "Lantern Path"], [900403, "Ash Path"]];
const RACES = [[1, "Human"], [900501, "Hollow Folk"]];
const PROFESSIONS = [[171, "Alchemy"], [129, "First Aid"]];
const CLASSES = [[2, "Paladin"]];

const name = (value) => ({ name: value });
const link = { self: { href: "https://stub.invalid/self" } };
const character = (id, key) => ({ key: link.self, name: key, id });

export function profile(id, key, extra = {}) {
  return {
    _links: link,
    id,
    name: key,
    gender: { type: "FEMALE", ...name("Female") },
    faction: { type: "ALLIANCE", ...name("Alliance") },
    race: { id: 1, ...name("Human") },
    character_class: { id: 2, ...name("Paladin") },
    level: 60,
    achievement_points: 120,
    last_login_timestamp: LAST_LOGIN,
    ruleset: { id: 4, ...name("Forever") },
    guild: { key: link.self, id: GUILD_ID, ...name("Lantern Hall"), slug: "lantern-hall" },
    ...extra,
  };
}

export function sections(id, key, assets = "https://render.invalid", avatar = "v1") {
  const who = character(id, key);
  const item = (slot, itemId, itemName) => ({
    item: { id: itemId },
    name: itemName,
    slot: { type: slot, ...name(slot) },
    quantity: 1,
    context: 1,
    bonus_list: [1, 2],
    quality: { type: "EPIC", ...name("Epic") },
    binding: { type: "ON_ACQUIRE" },
    armor: { value: 50, display: { display_string: "50 Armor" } },
    requirements: { level: { value: 55, display_string: "Requires Level 55" } },
    durability: { value: 90, display_string: "Durability 90 / 100" },
    stats: [{ type: { type: "STRENGTH", ...name("Strength") }, value: 20, display: { display_string: "+20 Strength" } }],
    enchantments: [{ enchantment_id: 99, display_string: "Enchanted" }],
    sockets: [{ item: { id: 5 }, socket_type: { type: "BLUE" } }],
    transmog: { item: { id: 9999 }, display_string: "Transmog" },
  });
  return {
    equipment: { _links: link, character: who, equipped_items: [item("HEAD", ITEMS.head, "Candle Cowl"), item("CHEST", ITEMS.chest, "Candle Tunic")] },
    "character-media": { _links: link, character: who, assets: [{ key: "avatar", value: `${assets}/assets/avatar-${avatar}.jpg` }, { key: "main-raw", value: `${assets}/assets/main.png` }] },
    achievements: {
      _links: link,
      character: who,
      total_quantity: 2,
      total_points: 30,
      achievements: [
        { id: 900006, achievement: { id: 900006, ...name("Level 10") }, completed_timestamp: 1_700_000_000_000 },
        { id: 900007, achievement: { id: 900007, ...name("Level 20") }, completed_timestamp: 1_700_100_000_000 },
        { id: 900008, achievement: { id: 900008, ...name("Level 30") }, criteria: { id: 900008, is_completed: false } },
      ],
    },
    "achievements/statistics": {
      _links: link,
      character: who,
      categories: [{ id: 1, ...name("Combat"), statistics: [{ id: 900100, ...name("Total kills"), quantity: 12 }, { id: 107, ...name("Creatures killed"), quantity: 3412 }, { id: 98, ...name("Quests completed"), quantity: 187 }], sub_categories: [{ id: 2, ...name("Deaths"), statistics: [{ id: 900101, ...name("Times died"), quantity: 3 }, { id: 60, ...name("Total deaths"), quantity: 29 }] }, { id: 3, ...name("Honor"), statistics: [{ id: 588, ...name("Total Honorable Kills"), quantity: 44 }, { id: 349, ...name("Flight paths taken"), quantity: 61 }] }] }],
    },
    statistics: { _links: link, character: who, health: 1200, power: 300, power_type: { id: 0, ...name("Mana") }, strength: { base: 60, effective: 80 }, melee_crit: { rating: 4, value: 2.5 } },
    professions: {
      _links: link,
      character: who,
      primaries: [{ profession: { id: 171, ...name("Alchemy") }, tiers: [{ tier: { id: 2, ...name("Classic") }, skill_points: 150, max_skill_points: 300, known_recipes: [{ id: 1, ...name("Elixir") }, { id: 2, ...name("Potion") }] }] }],
      secondaries: [],
    },
    specializations: {
      _links: link,
      character: who,
      specialization_groups: [{ is_active: true, specializations: [{ specialization: { id: TREES[0][0], ...name(TREES[0][1]) }, spent_points: 31, talents: [{ talent: { id: 77 }, talent_rank: 2 }] }] }],
    },
    reputations: { _links: link, character: who, reputations: [{ faction: { id: 900072, ...name("Stormwind") }, standing: { raw: 5000, value: 500, max: 3000, tier: 5, name: "Honored" } }, { faction: { id: 900073, ...name("Ironforge") }, standing: { raw: 42000, tier: 7, name: "Exalted" } }] },
    titles: { _links: link, character: who, titles: [{ id: 900001, ...name("Private {name}") }], active_title: { id: 900001, ...name("Private {name}") } },
    "pvp-summary": { _links: link, character: who, honorable_kills: 44 },
    "quests/completed": { _links: link, character: who, quests: [{ id: 300, ...name("Wolves") }, { id: 100, ...name("Boars") }] },
    "collections/mounts": { _links: link, mounts: [{ mount: { id: 9, ...name("Horse") } }] },
    "collections/pets": { _links: link, pets: [{ species: { id: 4, ...name("Cat") }, level: 5, quality: { type: "COMMON" } }], unlocked_battle_pet_slots: 3 },
    "collections/toys": { _links: link, toys: [{ toy: { id: 12, ...name("Ball") } }] },
  };
}

const named = (list) => list.map(([id, label]) => ({ key: link.self, id, name: label }));

export function playableIndex(kind) {
  if (kind === "race") return { _links: link, races: named(RACES) };
  if (kind === "class") return { _links: link, classes: named(CLASSES) };
  if (kind === "profession") return { _links: link, professions: named(PROFESSIONS) };
  return { _links: link, character_specializations: named(TREES) };
}

export function playableClass(id) {
  return { _links: link, id, specializations: named(TREES) };
}

export const ACHIEVEMENTS = [
  [900601, "Ember Initiate", "Reach level 10 with a warlock.", 900710, "Warlock", true],
  [900602, "Ember Adept", "Reach level 20 with a warlock.", 900710, "Warlock", true],
  [900603, "Ember Master", "Reach level 30 with a warlock.", 900710, "Warlock", true],
  [900604, "Lantern Initiate", "Reach level 10 with a paladin.", 900711, "Paladin", true],
  [900605, "Ember Pact", "Bind ten imps.", 900710, "Warlock", true, 10],
  [900611, "Alchemist Journeyman", "Reach 150 skill in Alchemy.", 900720, "Alchemy", true],
  [900612, "Alchemist Apprentice", "Reach 75 skill in Alchemy.", 900720, "Alchemy", true],
  [900621, "Ashfall Walker", "Explore Ashfall.", 900730, "Kalimdor", false],
  [900631, "Cinder Depths", "Clear Cinder Depths.", 900740, "Dungeons", true],
  [900632, "Ash King Fallen", "Defeat the Ash King.", 900741, "Raids", true],
  [900633, "Rank Three", "Reach rank 3.", 900742, "Ranks", true],
  [900634, "Hearth Friend", "Become exalted with the Hearth Court.", 900743, "Reputations", true, 42000],
  [900635, "Mug Collector", "Collect ten mugs.", 900744, "Adventure", true],
  [900636, "Boar Slayer", "Slay twelve boars.", 900744, "Adventure", false],
];

export function achievementIndex() {
  return { _links: link, achievements: ACHIEVEMENTS.map(([id, label]) => ({ key: link.self, id, name: label })) };
}

export function achievementBody(id) {
  const entry = ACHIEVEMENTS.find(([known]) => known === id);
  if (!entry) return null;
  const [, label, description, categoryId, category, wide, amount = 0] = entry;
  return {
    _links: link,
    id,
    name: label,
    description,
    category: { key: link.self, name: category, id: categoryId },
    is_account_wide: wide,
    criteria: { id: id + 100_000, amount },
  };
}

export const ICON_ITEMS = { learned: 900000801, art: 900000802, missing: 900000803 };

export function itemMedia(itemId, assets) {
  return { _links: link, assets: [{ key: "icon", value: `${assets}/assets/${itemId}.jpg`, file_data_id: itemId }], id: itemId };
}

const ROSTER_MODIFIED = { v1: LAST_MODIFIED, v2: "Wed, 02 Dec 2026 10:00:00 GMT", bad: "Thu, 03 Dec 2026 10:00:00 GMT" };

export const GUILDS = {
  "lantern-hall": { id: GUILD_ID, name: "Lantern Hall", rosters: { v1: [["Ashen", "Quill", 6699, 60, 2, 1, 0], ["Pale", "Ember", 32, 52, 2, 1, 2], ["Tiny", "Sprout", 40, 4, 2, 1, 4], ["Wandering", "Soul", 41, 30, 2, 1, 3]], v2: [["Ashen", "Quill", 6699, 60, 2, 1, 1], ["Tiny", "Sprout", 40, 5, 2, 1, 4], ["New", "Face", 42, 12, 2, 1, 4]], bad: [["Ashen", "Quill", 6699, 60, 2, 1, 0], ["Pale", "Ember", 32, null, 2, 1, 2]] } },
  "quiet-court": { id: 900099, name: "Quiet Court", rosters: { v1: [["Lone", "Reed", 50, 33, 2, 1, 0], ["Guild", "Hopper", 15, 40, 2, 1, 1]] } },
  "ember-court": { id: 900088, name: "Ember Court", rosters: { v1: [["Ember", "Warden", 60, 41, 2, 1, 0]] } },
};

export function guild(slug, entry) {
  const faction = { type: "ALLIANCE", ...name("Alliance") };
  const art = { id: 1, media: { key: link.self, id: 1 } };
  const color = { id: 1, rgba: { r: 1, g: 2, b: 3, a: 1 } };
  return {
    _links: link,
    id: entry.id,
    name: entry.name,
    faction,
    achievement_points: 10,
    member_count: Object.values(entry.rosters).at(0).length,
    crest: { emblem: { ...art, color }, border: { ...art, color }, background: { color } },
    roster: link.self,
    achievements: link.self,
    created_timestamp: 1_700_000_000_000,
    activity: link.self,
    slug,
    ruleset: { key: link.self, ...name("Forever"), id: 4 },
    name_search: entry.name.toLowerCase(),
  };
}

export function roster(slug, entry, version) {
  const rows = entry.rosters[version] ?? entry.rosters.v1;
  return {
    _links: link,
    guild: { key: link.self, ...name(entry.name), id: entry.id, faction: { type: "ALLIANCE", ...name("Alliance") }, slug },
    members: rows.map(([first, last, id, level, classId, raceId, rank]) => ({
      character: {
        key: link.self,
        ...name(first),
        id,
        ...(level === null ? {} : { level }),
        playable_class: { key: link.self, id: classId },
        playable_race: { key: link.self, id: raceId },
        faction: { type: "ALLIANCE" },
        surname: last,
        slug: `${first}-${last}`.toLowerCase(),
      },
      rank,
    })),
  };
}

const CHARACTERS = {
  "ashen-quill": { id: 6699 },
  "pale-ember": { id: 32, guild: null },
  "dusk-marrow": { id: 10, missing: true },
  "storm-hollow": { id: 11, limited: 120 },
  "late-comer": { id: 12, missing: true },
  "odd-body": { id: 13, broken: true },
  "odd-section": { id: 14, brokenSection: "equipment" },
  "red-thorn": { id: 222, then: { id: 223, modified: "Wed, 02 Dec 2026 10:00:00 GMT" } },
  "wrong-hand": { id: 999 },
  "guild-hopper": { id: 15, guild: { key: link.self, id: 900099, ...name("Quiet Court"), slug: "quiet-court" } },
  "pvp-walker": { id: 21, ruleset: 1, guild: null },
  "plain-walker": { id: 22, ruleset: 2, guild: null },
  "role-walker": { id: 23, ruleset: 3, guild: null },
  "rppvp-walker": { id: 24, ruleset: 15, guild: null },
  "declared-walker": { id: 25, ruleset: 2, guild: null },
  "pvp-mate": { id: 26, ruleset: 1, guild: null },
  "odd-walker": { id: 27, ruleset: 77, guild: null },
};

function serve(port) {
  const log = [];
  const characters = structuredClone(CHARACTERS);
  let avatar = "v1";
  const versions = {};
  let auctionStamp = Math.floor(Date.now() / 1000);
  let ledgerScan = auctionStamp;
  const server = http.createServer((request, response) => {
    const url = new URL(request.url, "http://stub.invalid");
    const send = (status, body, headers = {}) => {
      response.writeHead(status, { "content-type": "application/json", ...headers });
      response.end(body === null ? "" : JSON.stringify(body));
    };
    if (url.pathname === "/_stub/log") return send(200, log);
    if (url.pathname === "/_stub/stop") {
      send(200, {});
      return server.close(() => process.exit(0));
    }
    const set = url.pathname.match(/^\/_stub\/avatar\/(\w+)$/);
    if (set) {
      avatar = set[1];
      return send(200, {});
    }
    const setRoster = url.pathname.match(/^\/_stub\/roster\/([\w-]+)\/(\w+)$/);
    if (setRoster) {
      versions[setRoster[1]] = setRoster[2];
      return send(200, {});
    }
    const setStamp = url.pathname.match(/^\/_stub\/(auctions|ledger)\/(\d+)$/);
    if (setStamp) {
      if (setStamp[1] === "auctions") auctionStamp = Number(setStamp[2]);
      else ledgerScan = Number(setStamp[2]);
      return send(200, {});
    }
    log.push({ method: request.method, path: url.pathname, query: Object.fromEntries(url.searchParams), headers: request.headers });
    if (url.pathname === "/v1/markets") return send(200, ledgerMarkets());
    const table = url.pathname.match(/^\/v1\/pricetable\/(.+)$/);
    if (table) {
      if (!LEDGER_MARKETS.some((market) => market.id === table[1])) return send(404, { error: "unknown market" });
      const etag = `"scan-${ledgerScan}"`;
      if (request.headers["if-none-match"] === etag) return send(304, null, { etag });
      response.writeHead(200, { "content-type": "text/plain", etag });
      return response.end(ledgerTable(table[1], ledgerScan));
    }
    const asset = url.pathname.match(/^\/assets\/(.+)\.(png|jpg)$/);
    if (asset) {
      const image = (type, bytes) => {
        response.writeHead(200, { "content-type": type, "content-length": bytes.length });
        response.end(bytes);
      };
      if (asset[1] === "html") return image("text/html", Buffer.from("<html></html>"));
      if (asset[1] === "lying") return image("image/png", JPG);
      return asset[2] === "png" ? image("image/png", PNG) : image("image/jpeg", JPG);
    }
    if (request.method === "POST" && url.pathname === "/token") {
      const given = Buffer.from((request.headers.authorization ?? "").replace(/^Basic /, ""), "base64").toString();
      if (given !== `${CLIENT_ID}:${CLIENT_SECRET}`) return send(401, { error: "invalid_client" });
      return send(200, { access_token: TOKEN, token_type: "bearer", expires_in: 86_399 });
    }
    if (request.headers.authorization !== `Bearer ${TOKEN}`) return send(401, { code: 401, type: "BLZWEBAPI00000401" });
    const playable = url.pathname.match(/^\/data\/wow\/playable-(race|class|specialization)\/index$/);
    if (playable) return send(200, playableIndex(playable[1]));
    if (url.pathname === "/data/wow/profession/index") return send(200, playableIndex("profession"));
    const playableClassMatch = url.pathname.match(/^\/data\/wow\/playable-class\/(\d+)$/);
    if (playableClassMatch) {
      if (!CLASSES.some(([id]) => id === Number(playableClassMatch[1]))) return send(404, { code: 404, type: "BLZWEBAPI00000404" });
      return send(200, playableClass(Number(playableClassMatch[1])));
    }
    if (url.pathname === "/data/wow/achievement/index") return send(200, achievementIndex());
    const achievementMatch = url.pathname.match(/^\/data\/wow\/achievement\/(\d+)$/);
    if (achievementMatch) {
      const body = achievementBody(Number(achievementMatch[1]));
      return body === null ? send(404, { code: 404, type: "BLZWEBAPI00000404" }) : send(200, body);
    }
    const index = url.pathname.match(/^\/data\/wow\/ruleset\/\d+\/auctions\/$/);
    if (index) return send(200, auctionIndex(), { "last-modified": new Date(auctionStamp * 1000).toUTCString() });
    const houseMatch = url.pathname.match(/^\/data\/wow\/ruleset\/\d+\/auctions\/(\d+)(\/commodities)?$/);
    if (houseMatch) {
      const stamp = new Date(auctionStamp * 1000).toUTCString();
      const body = houseMatch[2] ? auctionCommodities(Number(houseMatch[1])) : auctionHouse(Number(houseMatch[1]));
      if (body === null) return send(404, { code: 404, type: "BLZWEBAPI00000404" });
      if (!houseMatch[2] && request.headers["if-modified-since"] === stamp) return send(304, null, { "last-modified": stamp });
      return send(200, body, { "last-modified": stamp });
    }
    const mediaMatch = url.pathname.match(/^\/data\/wow\/media\/item\/(\d+)$/);
    if (mediaMatch) {
      const itemId = Number(mediaMatch[1]);
      if (itemId === ICON_ITEMS.missing) return send(404, { code: 404, type: "BLZWEBAPI00000404" });
      return send(200, itemMedia(itemId, `http://${request.headers.host}`), { "last-modified": LAST_MODIFIED });
    }
    const guildMatch = url.pathname.match(/^\/data\/wow\/guild\/([^/]+)(\/roster)?$/);
    if (guildMatch) {
      const entry = GUILDS[guildMatch[1]];
      if (!entry) return send(404, { code: 404, type: "BLZWEBAPI00000404" });
      const version = versions[guildMatch[1]] ?? "v1";
      const stamp = guildMatch[2] ? ROSTER_MODIFIED[version] : LAST_MODIFIED;
      if (request.headers["if-modified-since"] === stamp) return send(304, null, { "last-modified": stamp });
      return send(200, guildMatch[2] ? roster(guildMatch[1], entry, version) : guild(guildMatch[1], entry), { "last-modified": stamp });
    }
    const match = url.pathname.match(/^\/profile\/wow\/character\/([^/]+)(?:\/(.+))?$/);
    const who = match ? characters[match[1]] : undefined;
    if (!match || !who || who.missing) return send(404, { code: 404, type: "BLZWEBAPI00000404" });
    if (who.limited) return send(429, { code: 429 }, { "retry-after": String(who.limited) });
    const modified = who.modified ?? LAST_MODIFIED;
    if (!match[2]) {
      if (who.broken) {
        const body = profile(who.id, match[1]);
        delete body.level;
        return send(200, body, { "last-modified": modified });
      }
      if (request.headers["if-modified-since"] === modified) return send(304, null, { "last-modified": modified });
      const body = profile(who.id, match[1], who.guild ? { guild: who.guild } : {});
      if (who.guild === null) delete body.guild;
      if (who.ruleset !== undefined) body.ruleset = { id: who.ruleset, ...name("Forever") };
      if (who.then) Object.assign(who, who.then, { then: undefined });
      return send(200, body, { "last-modified": modified });
    }
    const body = sections(who.id, match[1], `http://${request.headers.host}`, avatar)[match[2]];
    if (!body) return send(404, { code: 404 });
    if (who.brokenSection === match[2]) return send(200, { _links: link, unexpected: true });
    return send(200, body, { "last-modified": modified });
  });
  server.listen(port, "127.0.0.1", () => console.log(`listening http://127.0.0.1:${server.address().port}`));
  setTimeout(() => process.exit(0), 30 * 60_000).unref();
}

async function call(port, path) {
  const answer = await fetch(`http://127.0.0.1:${port}${path}`);
  return answer.text();
}

const [mode, first, second] = process.argv.slice(2);
if (process.argv[1]?.endsWith("bnet-stub.mjs")) {
  if (mode === "serve") serve(Number(first ?? 0));
  else if (mode === "ask") console.log(await call(first, second));
  else if (mode === "stop") console.log(await call(first, "/_stub/stop"));
  else {
    console.error("usage: node e2e/bnet-stub.mjs serve [port] | ask <port> <path> | stop <port>");
    process.exit(2);
  }
}
