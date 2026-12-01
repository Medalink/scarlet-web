import { artisan, runner, withMarketPrices } from "../market-seed.mjs";
import { expectError, expectJson, expectStatus } from "../support.mjs";

const MARKET = "GET /api/v1/installs/me/market";
const WORLD = "GET /api/v1/installs/me/world";
const MARKET_KEY = "market-table";

const [GOLDEN, THIN, VENDORED, VENDOR_ONLY, NOTHING] = [900000011, 900000012, 900000013, 900000014, 900000015];
const [CRAFT, CRAFT_PLAIN, CRAFT_NO_OUTPUT] = [900000021, 900000022, 900000023];

const MARKET_FIXTURE = {
  prices: [
    { item: GOLDEN, day: 0, market: 0, median: 200, sold: 40 },
    { item: GOLDEN, day: -1, market: 1, median: 300, sold: 25 },
    { item: THIN, day: -2, market: 0, median: 80 },
    { item: VENDORED, day: 0, market: 0, median: 30, sold: 0 },
  ],
  items: [
    { item: THIN, sell: 5, bind: 0, quality: 1 },
    { item: VENDORED, sell: 50, bind: 0, quality: 1 },
    { item: VENDOR_ONLY, sell: 7, bind: 0, quality: 1 },
    { item: NOTHING, sell: 0, bind: 0, quality: 1 },
  ],
};

async function withKitchen(body) {
  const run = runner();
  const clean = () => run(`delete from recipe_reagents where recipe_spell_id > 900000000; delete from recipes where recipe_spell_id > 900000000; delete from vendor_prices where item_id > 900000000;`);
  clean();
  try {
    run(
      `insert into recipes (recipe_spell_id, output_item_id, min_quantity) values (${CRAFT}, ${GOLDEN}, 2), (${CRAFT_PLAIN}, ${THIN}, null), (${CRAFT_NO_OUTPUT}, null, 1);` +
        `insert into recipe_reagents (recipe_spell_id, item_id, quantity) values (${CRAFT}, ${THIN}, 3), (${CRAFT}, ${VENDOR_ONLY}, 1), (${CRAFT_NO_OUTPUT}, ${THIN}, 1);` +
        `insert into vendor_prices (item_id, copper, seen_at) values (${VENDOR_ONLY}, 4, now());`,
    );
    return await body();
  } finally {
    clean();
  }
}

/**
 * The market table the app writes `Market.lua` from: every item with a figure as `[item, market, sold x10, vendor
 * sell, vendor buy]` with the item-values rule for `market`, a sold figure summed over the markets and `null` when no
 * market has one, and every recipe that has an output item. A second read with the tag, or with its weak form, is a
 * 304. A price pull builds and keeps the table and the seeded rows make none, so the check forgets the kept table
 * around its reads and the first read builds it.
 */
export async function installReadsTheMarketTable(ctx) {
  artisan("cache:forget", MARKET_KEY);
  try {
    await readMarketTable(ctx);
  } finally {
    artisan("cache:forget", MARKET_KEY);
  }
}

async function readMarketTable(ctx) {
  await withMarketPrices(MARKET_FIXTURE, () =>
    withKitchen(async () => {
      const first = expectStatus(await ctx.client.market(), 200, MARKET);
      const answer = expectJson(first, MARKET);
      const problems = [];
      if (answer.credit?.name !== "AHledger" || !/^https:\/\//.test(answer.credit?.url ?? "")) problems.push(`credit ${JSON.stringify(answer.credit)}`);
      if (!/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(answer.scanned_at ?? "")) problems.push(`scanned_at ${JSON.stringify(answer.scanned_at)}`);
      const rows = new Map((answer.items ?? []).map((row) => [row[0], row]));
      const wanted = new Map([
        [GOLDEN, [GOLDEN, 250, 65, 0, 0]],
        [THIN, [THIN, 80, null, 5, 0]],
        [VENDORED, [VENDORED, 0, 0, 50, 0]],
        [VENDOR_ONLY, [VENDOR_ONLY, 0, null, 7, 4]],
      ]);
      for (const [item, row] of wanted) {
        if (JSON.stringify(rows.get(item)) !== JSON.stringify(row)) problems.push(`item ${item}: expected ${JSON.stringify(row)}, saw ${JSON.stringify(rows.get(item))}`);
      }
      if (rows.has(NOTHING)) problems.push("an item with no figure is listed");
      const ids = (answer.items ?? []).map((row) => row[0]);
      if (ids.some((id, index) => index > 0 && id <= ids[index - 1])) problems.push("items are not in item id order");
      for (const row of answer.items ?? []) {
        const whole = [row[0], row[1], row[3], row[4]].every((value) => Number.isInteger(value) && value >= 0);
        if (row.length !== 5 || !whole || !(row[2] === null || (Number.isInteger(row[2]) && row[2] >= 0))) problems.push(`row ${JSON.stringify(row)} is not [id, copper, sold or null, copper, copper]`);
      }
      const recipes = new Map((answer.recipes ?? []).map((row) => [row[0], row]));
      const made = recipes.get(CRAFT);
      if (JSON.stringify(made) !== JSON.stringify([CRAFT, GOLDEN, 2, [[THIN, 3], [VENDOR_ONLY, 1]]])) problems.push(`recipe ${CRAFT}: saw ${JSON.stringify(made)}`);
      if (JSON.stringify(recipes.get(CRAFT_PLAIN)) !== JSON.stringify([CRAFT_PLAIN, THIN, 1, []])) problems.push(`recipe ${CRAFT_PLAIN}: saw ${JSON.stringify(recipes.get(CRAFT_PLAIN))}`);
      if (recipes.has(CRAFT_NO_OUTPUT)) problems.push("a recipe with no output item is listed");

      const values = expectJson(expectStatus(await ctx.client.itemValues([GOLDEN, THIN, VENDORED, VENDOR_ONLY].join(",")), 200, "GET /api/v1/installs/me/item-values"), "item-values").values;
      for (const entry of values) {
        const same = entry.from === "market" ? entry.copper : 0;
        if (rows.get(entry.item_id)?.[1] !== same) problems.push(`item ${entry.item_id}: market ${rows.get(entry.item_id)?.[1]} but item-values says ${JSON.stringify(entry)}`);
      }
      if (problems.length > 0) throw new Error(`${MARKET}: ${problems.join("; ")}, saw ${first.text.slice(0, 600)}`);

      const tag = first.headers.get("etag");
      if (!/^(W\/)?"[0-9a-f]{32}"$/.test(tag ?? "")) throw new Error(`${MARKET}: ETag ${JSON.stringify(tag)}`);
      const again = expectStatus(await ctx.client.market({ headers: { "If-None-Match": tag } }), 304, `${MARKET} with its ETag`);
      if (again.text !== "") throw new Error(`${MARKET}: a 304 carried a body`);
      if (again.headers.get("etag") !== tag) throw new Error(`${MARKET}: the 304 carried ETag ${again.headers.get("etag")}, expected ${tag}`);
      const weak = tag.startsWith("W/") ? tag : `W/${tag}`;
      expectStatus(await ctx.client.market({ headers: { "If-None-Match": `"0", ${weak}` } }), 304, `${MARKET} with the weak tag a compressing proxy sends`);
      const other = expectStatus(await ctx.client.market({ headers: { "If-None-Match": '"0"' } }), 200, `${MARKET} with another tag`);
      if (other.text !== first.text) throw new Error(`${MARKET}: two reads of one price pull differ`);
    }),
  );
}

const MAPS = { busy: 900000001, thin: 900000002, old: 900000003, melee: 900000004, solo: 900000005 };
const [WOLF, SPIDER, BRUTE, HERMIT] = [900000116, 900000474, 900000476, 900000477];
const WORLD_KEYS = [10, 20].map((bracket) => `world-lethality:${bracket}`);
const SPELL = 133;

function death({ who, level, map, x, y, killer = null, player = false, spell = null, counted = true, age = 0 }) {
  const kind = player ? "'p'" : killer === null ? "null" : "'c'";
  const name = player ? "'Name-Surname'" : "null";
  return `(now() - interval '${age} days', ${900000000 + who}, 1, 1, ${level}, ${counted}, ${map}, ${x ?? "null"}, ${y ?? "null"}, ${kind}, ${name}, ${killer ?? "null"}, ${spell ?? "null"})`;
}

const DEATHS = [
  ...[1, 2, 3].map((who) => death({ who, level: 15, map: MAPS.busy, x: 1000, y: 5500, killer: WOLF, spell: SPELL })),
  death({ who: 1, level: 19, map: MAPS.busy, x: 1010, y: 5510, player: true }),
  death({ who: 1, level: 15, map: MAPS.busy, x: 9990, y: 9990, killer: SPIDER }),
  ...[1, 2, 3].map((who) => death({ who, level: 11, map: MAPS.busy, x: 0, y: 0 })),
  ...[1, 2, 3, 4, 5].map((who) => death({ who, level: 15, map: MAPS.busy, x: 3000, y: 3000, killer: WOLF, spell: SPELL, counted: false })),
  ...[1, 2].map((who) => death({ who, level: 15, map: MAPS.thin, x: 100, y: 100, killer: WOLF, spell: SPELL })),
  ...[1, 2, 3].map((who) => death({ who, level: 15, map: MAPS.old, x: 100, y: 100, killer: WOLF, age: 8 })),
  ...[1, 2, 3].map((who) => death({ who, level: 25, map: MAPS.busy, x: 0, y: 0, killer: SPIDER })),
  death({ who: 1, level: 15, map: MAPS.melee, x: 100, y: 100, killer: BRUTE, spell: SPELL }),
  ...[2, 3].map((who) => death({ who, level: 15, map: MAPS.melee, x: 100, y: 100, killer: BRUTE })),
  ...[0.001, 0.002, 0.003].map((age) => death({ who: 1, level: 15, map: MAPS.solo, x: 100, y: 100, killer: HERMIT, spell: SPELL, age })),
];

async function withDeaths(body) {
  const run = runner();
  const clean = () => run(`delete from deaths where map_id > 900000000;`);
  clean();
  try {
    run(`insert into deaths (at, character_id, session_start, ruleset_id, level, counted, map_id, x, y, killer_kind, killer, killer_npc_id, spell_id) values ${DEATHS.join(", ")};`);
    return await body();
  } finally {
    clean();
  }
}

/**
 * The lethality of the brackets the app asks for: counted deaths of the last 7 UTC days by zone, cell and creature
 * killer, over the minimums, with no player's name or player killer anywhere in the answer.
 */
export async function installReadsTheWorld(ctx) {
  for (const key of WORLD_KEYS) artisan("cache:forget", key);
  try {
    await readWorld(ctx);
  } finally {
    for (const key of WORLD_KEYS) artisan("cache:forget", key);
  }
}

async function readWorld(ctx) {
  await withDeaths(async () => {
    const first = expectStatus(await ctx.client.world("20,10"), 200, `${WORLD}?levels=20,10`);
    const answer = expectJson(first, WORLD);
    const problems = [];
    if (answer.days !== 7) problems.push(`days ${JSON.stringify(answer.days)}`);
    if (JSON.stringify((answer.brackets ?? []).map((entry) => entry.bracket)) !== "[10,20]") problems.push(`brackets ${JSON.stringify((answer.brackets ?? []).map((entry) => entry.bracket))}, expected lowest first`);
    const [ten, twenty] = answer.brackets ?? [];
    const ours = (bracket, zone) => bracket?.zones?.find((entry) => entry.map === zone);
    const busy = ours(ten, MAPS.busy);
    const wanted = { map: MAPS.busy, deaths: 8, cells: [[222, 4], [0, 3]], killers: [[WOLF, 3]] };
    if (JSON.stringify(busy) !== JSON.stringify(wanted)) problems.push(`zone ${MAPS.busy} of 10: expected ${JSON.stringify(wanted)}, saw ${JSON.stringify(busy)}`);
    if (ours(ten, MAPS.thin)) problems.push("a zone of 2 deaths is listed");
    if (ours(ten, MAPS.old)) problems.push("deaths older than 7 days are counted");
    if (ours(ten, MAPS.solo)) problems.push("a zone of 3 deaths by one character is listed");
    const melee = ours(ten, MAPS.melee);
    if (JSON.stringify(melee) !== JSON.stringify({ map: MAPS.melee, deaths: 3, cells: [[0, 3]], killers: [[BRUTE, 3]] })) problems.push(`zone ${MAPS.melee} of 10: saw ${JSON.stringify(melee)}`);
    const npcs = (ten?.npcs ?? []).filter((entry) => entry.npc > 900000000);
    if (JSON.stringify(npcs) !== JSON.stringify([{ npc: WOLF, n: 5, spell: SPELL }, { npc: BRUTE, n: 3, spell: 0 }])) problems.push(`npcs of 10 (a creature of one character is left out, a creature that mostly hit with melee has spell 0): saw ${JSON.stringify(npcs)}`);
    const upper = { map: MAPS.busy, deaths: 3, cells: [[0, 3]], killers: [[SPIDER, 3]] };
    if (JSON.stringify(ours(twenty, MAPS.busy)) !== JSON.stringify(upper)) problems.push(`zone ${MAPS.busy} of 20: expected ${JSON.stringify(upper)}, saw ${JSON.stringify(ours(twenty, MAPS.busy))}`);
    const upperNpcs = (twenty?.npcs ?? []).filter((entry) => entry.npc > 900000000);
    if (JSON.stringify(upperNpcs) !== JSON.stringify([{ npc: SPIDER, n: 3, spell: 0 }])) problems.push(`npcs of 20: saw ${JSON.stringify(upperNpcs)}`);
    if (/Name-Surname|killer"/.test(first.text)) problems.push("the answer names a player or a killer field");
    for (const bracket of answer.brackets ?? []) {
      for (const zone of bracket.zones ?? []) {
        if ((zone.cells ?? []).length > 8 || (zone.killers ?? []).length > 5) problems.push(`zone ${zone.map} is over its limits`);
        const pairs = [...(zone.cells ?? []), ...(zone.killers ?? [])];
        if (!pairs.every((pair) => pair.length === 2 && pair.every(Number.isInteger))) problems.push(`zone ${zone.map} has a pair that is not [id, n]`);
        if ((zone.cells ?? []).some(([cell]) => cell < 0 || cell > 399)) problems.push(`zone ${zone.map} has a cell outside 0 to 399`);
      }
    }
    if (problems.length > 0) throw new Error(`${WORLD}: ${problems.join("; ")}, saw ${first.text.slice(0, 600)}`);

    const tag = first.headers.get("etag");
    expectStatus(await ctx.client.world("20,10", { headers: { "If-None-Match": tag } }), 304, `${WORLD} with its ETag`);
    const wide = expectJson(expectStatus(await ctx.client.world("0,10,20,30,40,50,60"), 200, `${WORLD} with 7 brackets`), WORLD);
    if (wide.brackets.length !== 7) throw new Error(`${WORLD} with 7 brackets: saw ${wide.brackets.length}`);
  });
}

/** Both reads refuse an unsigned request, and the world refuses a `levels` that is not 1 to 7 different brackets of 0 to 60. */
export async function intelRefusesWhatIsNotValid(ctx) {
  expectError(await ctx.client.market({ sign: false }), 401, "missing_signature", `an unsigned ${MARKET}`);
  expectError(await ctx.client.world("10", { sign: false }), 401, "missing_signature", `an unsigned ${WORLD}`);
  for (const bad of ["", "5", "70", "-10", "abc", "10,,20", "10,10", "010", "0,10,20,30,40,50,60,0", "10;20", "1e1"]) {
    expectError(await ctx.client.world(bad), 422, "invalid_request", `${WORLD}?levels=${bad}`);
  }
  expectError(await ctx.client.request("GET", "/api/v1/installs/me/world"), 422, "invalid_request", `${WORLD} with no levels`);
  expectStatus(await ctx.client.world("60"), 200, `${WORLD}?levels=60`);
}
