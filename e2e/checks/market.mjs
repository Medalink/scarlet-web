import crypto from "node:crypto";
import { runner, withMarketPrices } from "../market-seed.mjs";
import { expectError, expectJson, expectStatus } from "../support.mjs";

const FARMING = "/market/farming";
const API = `/api/v1/public${FARMING}`;
const HINT = "the farming board keeps its ranked rows for SCARLET_FARMING_CACHE_SECONDS (600 by default): set it to 0 in the server's .env for a lane, see DEV.md";

const FIRST_ID = 900000000;
const [ALLIANCE_ONE, ALLIANCE_TWO, ALLIANCE_THREE, HORDE_ONE, HORDE_TWO, HORDE_THREE] = [1, 2, 3, 4, 5, 6].map((n) => FIRST_ID + n);
const [GOLD, CAPPED, BLIND] = [900000201, 900000202, 900000204];
const ZONE = 900000301;
const FISH_ZONE = 900000302;
const BOBBER = 35591;
const [AMBER, BOULDER, BRACKEN, CINDER, DRIFT, EMBER, FLINT, GRAVEL, HEATH] = [101, 102, 103, 104, 105, 106, 107, 108, 109].map((n) => FIRST_ID + n);

const GOLD_COPPER = 1000;
const CAPPED_COPPER = 5000;
const CAPPED_VENDOR = 100;
const CAPPED_DAY = 2;
const BLIND_VENDOR = 50;
const SESSION_WINDOWS = 8;
const SESSION_SECONDS =(SESSION_WINDOWS - 1) * 60;

const CHARACTERS = [
  [ALLIANCE_ONE, "Alliance", "Farm-Alpha"],
  [ALLIANCE_TWO, "Alliance", "Farm-Bravo"],
  [ALLIANCE_THREE, "Alliance", "Farm-Charlie"],
  [HORDE_ONE, "Horde", "Farm-Delta"],
  [HORDE_TWO, "Horde", "Farm-Echo"],
  [HORDE_THREE, "Horde", "Farm-Foxtrot"],
];
const ALLIANCE = [ALLIANCE_ONE, ALLIANCE_TWO, ALLIANCE_THREE];
const HORDE = [HORDE_ONE, HORDE_TWO, HORDE_THREE];

const SOURCES = [
  { name: "creature that clears the board and is not capped", kind: "c", id: AMBER, read: "loot", zone: ZONE, characters: ALLIANCE, levels: [12, 14, 16], item: GOLD },
  { name: "creature whose item sells 2 a day", kind: "c", id: BOULDER, read: "loot", zone: ZONE, characters: ALLIANCE, levels: [22, 24, 26], item: CAPPED },
  { name: "creature whose item has no sold figure", kind: "c", id: BRACKEN, read: "loot", zone: ZONE, characters: ALLIANCE, levels: [32, 34, 36], item: BLIND },
  { name: "herb node", kind: "g", id: GRAVEL, read: "herb", zone: ZONE, characters: ALLIANCE, levels: [12, 12, 12], item: GOLD },
  { name: "horde creature", kind: "c", id: CINDER, read: "loot", zone: ZONE, characters: HORDE, levels: [12, 12, 12], item: GOLD },
  { name: "fishing spot", kind: "g", id: BOBBER, read: "fish", zone: FISH_ZONE, characters: ALLIANCE, levels: [12, 12, 12], item: GOLD },
  { name: "creature with 9 windows", kind: "c", id: DRIFT, read: "loot", zone: ZONE, characters: ALLIANCE, levels: [12, 12, 12], item: GOLD, windows: 3 },
  { name: "creature looted in a group", kind: "c", id: EMBER, read: "loot", zone: ZONE, characters: ALLIANCE, levels: [12, 12, 12], item: GOLD, group: 3 },
  { name: "creature of 2 sessions", kind: "c", id: FLINT, read: "loot", zone: ZONE, characters: [ALLIANCE_ONE, ALLIANCE_TWO], levels: [12, 12], item: GOLD, windows: 12 },
];

const quote = (value) => `'${String(value)}'`;

function windowStatements() {
  const first = Math.floor(Date.now() / 1000) - 2 * 86400;
  let session = 0;
  return SOURCES.map((source) => {
    const sessions = source.characters.map((character, at) => `(${character}, ${source.levels[at]}, ${++session})`).join(", ");
    const from = `from (values ${sessions}) as c(id, level, n) cross join generate_series(0, ${(source.windows ?? SESSION_WINDOWS) - 1}) as g(i)`;
    const common = `to_timestamp(${first} + c.n * 3 + g.i * 60), c.id, ${first} + c.n, 1, c.level, ${source.zone}, true`;
    const group = source.group ?? 1;
    return (
      `insert into loot_opens (at, character_id, session_start, ruleset_id, level, zone_id, counted, source_kind, source_id, first_read, has_items, loot_rule, group_size, read, item_rows) ` +
      `select ${common}, ${quote(source.kind)}, ${source.id}, true, true, 'freeforall', ${group}, ${quote(source.read)}, 1 ${from};` +
      `insert into loot_drops (at, character_id, session_start, ruleset_id, level, zone_id, counted, via, source_kind, source_id, first_read, item_id, quantity, loot_rule, group_size, read) ` +
      `select ${common}, 'window', ${quote(source.kind)}, ${source.id}, true, ${source.item}, 1, 'freeforall', ${group}, ${quote(source.read)} ${from};`
    );
  });
}

async function withFarming(body) {
  const run = runner();
  const clean = () => {
    run(`delete from loot_drops where character_id > ${FIRST_ID}; delete from loot_opens where character_id > ${FIRST_ID}; delete from characters where id > ${FIRST_ID};`);
  };
  clean();
  try {
    const people = CHARACTERS.map(([id, faction, name]) => `(${id}, ${quote(name)}, ${quote(name.toLowerCase())}, ${quote(faction)}, false, false)`).join(", ");
    run(`insert into characters (id, name, name_key, faction, is_public, show_economy) values ${people};`);
    for (const statement of windowStatements()) run(statement);
    return await withMarketPrices(
      {
        prices: [
          { item: GOLD, day: 0, market: 0, median: GOLD_COPPER, sold: 20000 },
          { item: CAPPED, day: 0, market: 0, median: CAPPED_COPPER, sold: CAPPED_DAY * 10 },
          { item: BLIND, day: 0, market: 0, median: 10000 },
        ],
        items: [
          { item: GOLD, sell: 10, bind: 0, quality: 1 },
          { item: CAPPED, sell: CAPPED_VENDOR, bind: 0, quality: 1 },
          { item: BLIND, sell: BLIND_VENDOR, bind: 0, quality: 1 },
        ],
      },
      body,
    );
  } finally {
    clean();
  }
}

function expectedRate(item) {
  const perHour = (3 * SESSION_WINDOWS) / ((3 * SESSION_SECONDS) / 3600);
  if (item === GOLD) return Math.round(perHour * GOLD_COPPER);
  if (item === CAPPED) return Math.round(CAPPED_DAY * CAPPED_COPPER + (perHour - CAPPED_DAY) * CAPPED_VENDOR);
  return Math.round(perHour * BLIND_VENDOR);
}

const keyOf = (row) => `${row.kind}:${row.id}`;
const MINE = new Set([
  `creature:${AMBER}`, `creature:${BOULDER}`, `creature:${BRACKEN}`, `creature:${CINDER}`, `object:${GRAVEL}`, `fishing:${FISH_ZONE}`, `zone:${ZONE}`,
]);
const LEFT_OUT = [`creature:${DRIFT}`, `creature:${EMBER}`, `creature:${FLINT}`, `zone:${FISH_ZONE}`];

async function board(ctx, query = "") {
  const limit = 50 + crypto.randomInt(0, 51);
  const params = new URLSearchParams(query);
  params.set("limit", String(limit));
  const route = `${API}?${params}`;
  const answer = expectStatus(await ctx.http.api(route), 200, `GET ${route}`);
  const json = expectJson(answer, route);
  return { rows: json.data, meta: json.meta, route };
}

function mine(rows) {
  return new Map(rows.filter((row) => MINE.has(keyOf(row)) || LEFT_OUT.includes(keyOf(row))).map((row) => [keyOf(row), row]));
}

function check(problems, holds, what) {
  if (!holds) problems.push(what);
}

function failWith(problems, route) {
  if (problems.length > 0) throw new Error(`${route}:\n${problems.join("\n")}\n${HINT}`);
}

/**
 * The farming board's answer: the seeded sources that clear 10 windows, 10 minutes and 3 sessions, each worth its
 * items by the value rule and the market's daily volume, and none that stay under a minimum, are in a group or are a
 * fishing zone's own zone row.
 */
export async function farmingBoardRanksTheSeededSources(ctx) {
  await withFarming(async () => {
    const { rows, meta, route } = await board(ctx);
    const found = mine(rows);
    const problems = [];
    for (const key of MINE) check(problems, found.has(key), `${key} is not ranked`);
    for (const key of LEFT_OUT) check(problems, !found.has(key), `${key} is ranked, under a minimum or not solo`);
    const amber = found.get(`creature:${AMBER}`);
    const boulder = found.get(`creature:${BOULDER}`);
    const bracken = found.get(`creature:${BRACKEN}`);
    const gravel = found.get(`object:${GRAVEL}`);
    const fishing = found.get(`fishing:${FISH_ZONE}`);
    const zone = found.get(`zone:${ZONE}`);
    const near = (row, copper) => row !== undefined && Math.abs(row.copper_per_hour - copper) <= 1;
    check(problems, near(amber, expectedRate(GOLD)), `${AMBER} is worth ${amber?.copper_per_hour}, expected ${expectedRate(GOLD)}`);
    check(problems, amber?.capped === false, `${AMBER} is marked capped`);
    check(problems, near(boulder, expectedRate(CAPPED)) && boulder?.capped === true, `${BOULDER} is worth ${boulder?.copper_per_hour} capped ${boulder?.capped}, expected ${expectedRate(CAPPED)} capped true`);
    check(problems, near(bracken, expectedRate(BLIND)) && bracken?.capped === false, `${BRACKEN} is worth ${bracken?.copper_per_hour}, expected the vendor price ${expectedRate(BLIND)}`);
    check(problems, near(gravel, expectedRate(GOLD)), `${GRAVEL} is worth ${gravel?.copper_per_hour}, expected ${expectedRate(GOLD)}`);
    check(problems, near(fishing, expectedRate(GOLD)) && fishing?.zone === null, `${FISH_ZONE} fishing is ${JSON.stringify(fishing)}`);
    check(problems, amber?.windows === 24 && amber?.sessions === 3 && amber?.characters === 3, `${AMBER} counts ${amber?.windows} windows, ${amber?.sessions} sessions, ${amber?.characters} characters`);
    check(problems, amber?.level_min === 12 && amber?.level_max === 16, `${AMBER} levels ${amber?.level_min} to ${amber?.level_max}`);
    check(problems, amber?.hours === 0.35, `${AMBER} hours ${amber?.hours}`);
    check(problems, amber?.path === `/creatures/${AMBER}` && gravel?.path === `/objects/${GRAVEL}` && fishing?.path === `/zones/${FISH_ZONE}` && zone?.path === `/zones/${ZONE}`, "the row paths");
    check(problems, amber?.zone?.id === ZONE && amber?.zone?.path === `/zones/${ZONE}`, `${AMBER} zone ${JSON.stringify(amber?.zone)}`);
    check(problems, amber?.top?.item_id === GOLD && amber?.top?.path === `/items/${GOLD}`, `${AMBER} top ${JSON.stringify(amber?.top)}`);
    check(problems, zone?.windows === 153 && Math.round(zone.hours * 3600) >= 7900, `the zone counts ${zone?.windows} windows over ${zone?.hours} hours, expected 153 over 2.22 (the group windows and the fishing are not in it)`);
    check(problems, meta.credit?.name === "AHledger" && /^https:\/\//.test(meta.credit?.url ?? ""), `credit ${JSON.stringify(meta.credit)}`);
    check(problems, meta.minimums?.windows === 10 && meta.minimums?.seconds === 600 && meta.minimums?.sessions === 3, `minimums ${JSON.stringify(meta.minimums)}`);
    check(problems, meta.days === 30 && meta.sort === "rate" && meta.ranked >= MINE.size, `meta ${JSON.stringify(meta)}`);
    const rates = rows.map((row) => row.copper_per_hour);
    check(problems, rates.every((rate, at) => at === 0 || rates[at - 1] >= rate), `the rows are not in order of gold an hour: ${rates.join(" ")}`);
    check(problems, rows.map(keyOf).indexOf(`creature:${AMBER}`) < rows.map(keyOf).indexOf(`creature:${BOULDER}`), "the creature worth 68,571 an hour ranks below the capped one worth 16,657");
    failWith(problems, route);
  });
}

/** kind, faction, level and ruleset narrow the rows, the sorts order them and a page of 2 continues by its cursor. */
export async function farmingFiltersAndSortsFollowTheAddress(ctx) {
  await withFarming(async () => {
    const problems = [];
    const keys = async (query) => (await board(ctx, query)).rows.map(keyOf);

    const objects = await board(ctx, "kind=object");
    check(problems, objects.rows.length > 0 && objects.rows.every((row) => row.kind === "object") && objects.rows.some((row) => keyOf(row) === `object:${GRAVEL}`), `kind=object: ${objects.rows.map(keyOf)}`);
    const fishing = await keys("kind=fishing");
    check(problems, fishing.includes(`fishing:${FISH_ZONE}`) && fishing.every((key) => key.startsWith("fishing:")), `kind=fishing: ${fishing}`);

    const horde = await keys("faction=horde");
    check(problems, horde.includes(`creature:${CINDER}`) && !horde.includes(`creature:${AMBER}`), `faction=horde: ${horde.filter((key) => MINE.has(key))}`);
    const alliance = await keys("faction=alliance");
    check(problems, alliance.includes(`creature:${AMBER}`) && !alliance.includes(`creature:${CINDER}`), `faction=alliance: ${alliance.filter((key) => MINE.has(key))}`);

    const teens = await keys("level=10-19");
    check(problems, teens.includes(`creature:${AMBER}`) && teens.includes(`object:${GRAVEL}`) && !teens.includes(`creature:${BOULDER}`) && !teens.includes(`creature:${BRACKEN}`), `level=10-19: ${teens.filter((key) => MINE.has(key))}`);
    const twenties = await keys("level=20-29");
    check(problems, twenties.includes(`creature:${BOULDER}`) && !twenties.includes(`creature:${AMBER}`), `level=20-29: ${twenties.filter((key) => MINE.has(key))}`);
    const capped = await keys("level=60");
    check(problems, capped.every((key) => !MINE.has(key)), `level=60: ${capped.filter((key) => MINE.has(key))}`);

    const ruleset = await keys("ruleset=unidentified");
    check(problems, ruleset.includes(`creature:${AMBER}`), `ruleset=unidentified: ${ruleset.filter((key) => MINE.has(key))}`);

    const byWindows = (await board(ctx, "sort=windows")).rows;
    const windows = byWindows.map((row) => row.windows);
    check(problems, windows.every((count, at) => at === 0 || windows[at - 1] >= count), `sort=windows: ${windows}`);
    check(problems, byWindows.map(keyOf).indexOf(`zone:${ZONE}`) < byWindows.map(keyOf).indexOf(`creature:${AMBER}`), "sort=windows puts the zone of 153 windows above a creature of 24");
    const byHours = (await board(ctx, "sort=hours")).rows.map((row) => row.hours);
    check(problems, byHours.every((hours, at) => at === 0 || byHours[at - 1] >= hours), `sort=hours: ${byHours}`);

    const first = await ctx.http.api(`${API}?limit=2&level=10-19&_=${crypto.randomUUID().slice(0, 8)}`);
    const firstJson = expectJson(expectStatus(first, 200, "the first page of 2"), "the first page of 2");
    const cursor = firstJson.meta.next_cursor;
    check(problems, firstJson.data.length === 2 && typeof cursor === "string", `the first page of 2 holds ${firstJson.data.length} rows, next_cursor ${cursor}`);
    if (typeof cursor === "string") {
      const second = expectJson(expectStatus(await ctx.http.api(`${API}?limit=2&level=10-19&cursor=${cursor}`), 200, "the second page of 2"), "the second page of 2");
      const seen = new Set(firstJson.data.map(keyOf));
      check(problems, second.data.length > 0 && second.data.every((row) => !seen.has(keyOf(row))), `the second page repeats rows: ${second.data.map(keyOf)}`);
    }
    failWith(problems, "the farming filters");

    expectError(await ctx.http.api(`${API}?ruleset=no-such-ruleset`), 404, "not_found", "an unknown ruleset");
    expectError(await ctx.http.api(`${API}?sort=profit`), 422, "invalid_request", "an unknown sort");
    expectError(await ctx.http.api(`${API}?level=15-25`), 422, "invalid_request", "an unknown level bracket");
  });
}

/** The page shows the same sources with a link to each, the capped mark, the minimums and AHledger's credit. */
export async function farmingPageShowsTheBoard(ctx) {
  await withFarming(async () => {
    const page = expectStatus(await ctx.http.page(`${FARMING}?limit=100&_=${crypto.randomUUID().slice(0, 8)}`), 200, `GET ${FARMING}`);
    const html = page.text;
    const problems = [];
    for (const href of [`/creatures/${AMBER}`, `/creatures/${BOULDER}`, `/creatures/${BRACKEN}`, `/creatures/${CINDER}`, `/objects/${GRAVEL}`, `/zones/${FISH_ZONE}`, `/zones/${ZONE}`, `/items/${GOLD}`]) {
      check(problems, html.includes(`href="${href}"`), `no link to ${href}`);
    }
    for (const href of [`/creatures/${DRIFT}`, `/creatures/${EMBER}`, `/creatures/${FLINT}`]) {
      check(problems, !html.includes(`href="${href}"`), `a link to ${href}, which stays under a minimum or is not solo`);
    }
    check(problems, /class="credit"[^>]*>[^<]*<a href="https:\/\/[^"]+"[^>]*>AHledger<\/a>/.test(html), "no AHledger credit with its link");
    check(problems, /capped/.test(html), "no capped mark");
    check(problems, html.includes("Looter level") && html.includes("Gold an hour"), "the column headings");
    check(problems, /A source is listed from 10 windows, 10 minutes, 3 sessions and \d+ characters?\./.test(html), "the minimums sentence");
    check(problems, html.includes(`<link rel="canonical" href="`) && html.includes(`${FARMING}"`), "the canonical link");
    check(problems, !/noindex/.test(html), "the page is not indexed");
    failWith(problems, `GET ${FARMING}`);

    const objects = expectStatus(await ctx.http.page(`${FARMING}?kind=object&limit=100&_=${crypto.randomUUID().slice(0, 8)}`), 200, `GET ${FARMING}?kind=object`).text;
    check(problems, objects.includes(`href="/objects/${GRAVEL}"`) && !objects.includes(`href="/creatures/${AMBER}"`), "kind=object lists a creature or no object");
    const empty = expectStatus(await ctx.http.page(`${FARMING}?level=60&_=${crypto.randomUUID().slice(0, 8)}`), 200, `GET ${FARMING}?level=60`).text;
    check(problems, !empty.includes(`href="/creatures/${AMBER}"`), "level=60 lists a creature of level 12");
    failWith(problems, `GET ${FARMING} filtered`);
    expectStatus(await ctx.http.page(`${FARMING}?ruleset=no-such-ruleset`), 404, `GET ${FARMING}?ruleset=no-such-ruleset`);
  });
}
