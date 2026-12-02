/**
 * A local stand-in for Blizzard's token endpoint and WoW Forever profile API, for the Battle.net checks. It answers
 * the invented characters below and keeps a log of every request, so a check reads what the site asked for.
 *
 *   node e2e/bnet-stub.mjs serve [port]        listens on 127.0.0.1 (port 0 picks one), prints "listening <origin>",
 *                                              and stops by itself after 15 minutes
 *   node e2e/bnet-stub.mjs ask <port> <path>   prints the answer of GET <path> from a stub on this machine
 *   node e2e/bnet-stub.mjs stop <port>         stops it
 *
 * It also serves the images the media section points at: /assets/main.png, /assets/avatar-<version>.jpg (the version is
 * "v1" until /_stub/avatar/<version> sets another), /assets/html.jpg (not an image) and /assets/lying.png (jpeg bytes
 * under a png type).
 *
 * The check runs the commands through E2E_STUB_COMMAND (a JSON array, default `["node", "<repo>/e2e/bnet-stub.mjs"]`), so
 * a site that runs in a container gets a stub in the same container: on Windows
 * `["<git>/bin/bash.exe", "<repo>/bin/run", "node", "e2e/bnet-stub.mjs"]`, with E2E_ARTISAN running artisan through
 * `bin/run` as well. The log is at /_stub/log.
 */

import http from "node:http";

export const CLIENT_ID = "e2e-client";
export const CLIENT_SECRET = "e2e-secret";
export const TOKEN = "e2e-token";
const LAST_MODIFIED = "Tue, 01 Dec 2026 10:00:00 GMT";
const DAY_MS = 86_400_000;
const LAST_LOGIN = Date.now() - 2 * DAY_MS;

export const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==", "base64");
export const JPG = Buffer.from("/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=", "base64");

const name = (value) => ({ name: value });
const link = { self: { href: "https://stub.invalid/self" } };
const character = (id, key) => ({ key: link.self, name: key, id, realm: { id: 1, slug: "stub" } });

export function profile(id, key, extra = {}) {
  return {
    _links: link,
    id,
    name: key,
    gender: { type: "FEMALE", ...name("Female") },
    faction: { type: "ALLIANCE", ...name("Alliance") },
    race: { id: 1, ...name("Human") },
    character_class: { id: 2, ...name("Paladin") },
    active_spec: { id: 3 },
    realm: { id: 1, slug: "stub" },
    level: 60,
    achievement_points: 120,
    last_login_timestamp: LAST_LOGIN,
    ruleset: { id: 4, ...name("Forever") },
    guild: { id: 77, ...name("Lantern Hall"), slug: "lantern-hall" },
    equipment: link,
    ...extra,
  };
}

export function sections(id, key, assets = "https://render.invalid", avatar = "v1") {
  const who = character(id, key);
  const item = (slot, itemId) => ({
    item: { id: itemId },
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
    equipment: { _links: link, character: who, equipped_items: [item("HEAD", 1001), item("CHEST", 1002)] },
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
      categories: [{ id: 1, ...name("Combat"), statistics: [{ id: 900100, ...name("Total kills"), quantity: 12 }], sub_categories: [{ id: 2, ...name("Deaths"), statistics: [{ id: 900101, ...name("Times died"), quantity: 3 }] }] }],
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
      specialization_groups: [{ is_active: true, specializations: [{ specialization: { id: 5, ...name("Holy") }, spent_points: 31, talents: [{ talent: { id: 77 }, talent_rank: 2 }] }] }],
    },
    reputations: { _links: link, character: who, reputations: [{ faction: { id: 900072, ...name("Stormwind") }, standing: { raw: 5000, value: 500, max: 3000, tier: 5, name: "Honored" } }] },
    titles: { _links: link, character: who, titles: [{ id: 900001, ...name("Private") }], active_title: { id: 900001, ...name("Private") } },
    "pvp-summary": { _links: link, character: who, honorable_kills: 44 },
    "quests/completed": { _links: link, character: who, quests: [{ id: 300, ...name("Wolves") }, { id: 100, ...name("Boars") }] },
    "collections/mounts": { _links: link, mounts: [{ mount: { id: 9, ...name("Horse") } }] },
    "collections/pets": { _links: link, pets: [{ species: { id: 4, ...name("Cat") }, level: 5, quality: { type: "COMMON" } }], unlocked_battle_pet_slots: 3 },
    "collections/toys": { _links: link, toys: [{ toy: { id: 12, ...name("Ball") } }] },
  };
}

const CHARACTERS = {
  "ashen-quill": { id: 6699 },
  "pale-ember": { id: 32 },
  "dusk-marrow": { id: 10, missing: true },
  "storm-hollow": { id: 11, limited: 120 },
  "late-comer": { id: 12, missing: true },
  "odd-body": { id: 13, broken: true },
  "odd-section": { id: 14, brokenSection: "equipment" },
  "red-thorn": { id: 222, then: { id: 223, modified: "Wed, 02 Dec 2026 10:00:00 GMT" } },
  "wrong-hand": { id: 999 },
};

function serve(port) {
  const log = [];
  const characters = structuredClone(CHARACTERS);
  let avatar = "v1";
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
    log.push({ method: request.method, path: url.pathname, query: Object.fromEntries(url.searchParams), headers: request.headers });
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
      const body = profile(who.id, match[1]);
      if (who.then) Object.assign(who, who.then, { then: undefined });
      return send(200, body, { "last-modified": modified });
    }
    const body = sections(who.id, match[1], `http://${request.headers.host}`, avatar)[match[2]];
    if (!body) return send(404, { code: 404 });
    if (who.brokenSection === match[2]) return send(200, { _links: link, unexpected: true });
    return send(200, body, { "last-modified": modified });
  });
  server.listen(port, "127.0.0.1", () => console.log(`listening http://127.0.0.1:${server.address().port}`));
  setTimeout(() => process.exit(0), 15 * 60_000).unref();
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
