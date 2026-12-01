import { LODE } from "../support.mjs";
import { withMarketPrices, utcDay } from "../market-seed.mjs";
import { ALL, expectAbsent, expectShown, read, signedIn } from "./earnings.mjs";

const COPPER_ORE = 2770;
const SMALLFISH = 6291;
const LIGHT_LEATHER = 2318;
const LINEN_CLOTH = 2589;
const LINEN_HAUL = "2026-11-29";
const EMBER_ORE = 90101;
const FROST_ORE = 90102;
const SHARPENING_STONE = 2862;
const MINING = `${ALL}&tab=mining`;
const MAP = "/map?scope=mine&tab=mining&days=all";
const THEN_COPY = "Worth is the market price on the day each item was gathered, or the vendor price when that is higher.";
const NOW_COPY = "Worth is the market price, or the vendor price when that is higher.";
const RANK_TITLE = 'title="Ranked 12 at the time, 2 at current prices"';
const ROOTS = ["/map", "/professions", "/professions?scope=mine"];

const price = (item, day, median) => ({ item, day, market: 0, median, median7d: null });

const on = (date) => Math.round((Date.parse(`${date}T00:00:00Z`) - Date.parse(`${utcDay(0)}T00:00:00Z`)) / 86_400_000);

const FIXTURE = {
  prices: [
    price(COPPER_ORE, on("2026-11-20"), 100), price(COPPER_ORE, on("2026-11-21"), 120), price(COPPER_ORE, -1, 5000),
    price(SMALLFISH, on("2026-11-21"), 200), price(SMALLFISH, -1, 150),
    price(LIGHT_LEATHER, on("2026-11-27"), 150), price(LIGHT_LEATHER, -1, 200),
    price(LINEN_CLOTH, on("2026-11-29"), 60), price(LINEN_CLOTH, 0, 100),
    price(EMBER_ORE, -1, 400), price(FROST_ORE, -1, 100),
    price(SHARPENING_STONE, on("2026-11-20"), 50), price(SHARPENING_STONE, -1, 80),
  ],
  items: [],
};

const RECORD_START = "2026-11-22";
const SINCE_FIRST_SESSION = {
  prices: [
    price(COPPER_ORE, on(RECORD_START), 100), price(COPPER_ORE, -1, 5000),
    price(SMALLFISH, on(RECORD_START), 200), price(SMALLFISH, -1, 150),
    price(EMBER_ORE, on("2026-11-29"), 400),
  ],
  items: [],
};

function dayText(date) {
  return new Date(`${date}T00:00:00Z`).toLocaleDateString("en-US", { month: "short", day: "numeric", timeZone: "UTC" });
}

function expectInOrder(route, page, from, phrases) {
  const start = Math.max(page.plain.indexOf(from), 0);
  const at = phrases.map((phrase) => page.plain.indexOf(phrase, start));
  const wrong = phrases.filter((_, index) => at[index] < 0 || (index > 0 && at[index] < at[index - 1]));
  if (wrong.length > 0) throw new Error(`${route}: expected ${phrases.map((phrase) => JSON.stringify(phrase)).join(" before ")} in that order, saw ${page.plain.slice(start, start + 900)}`);
}

const hrefs = (html) => [...html.matchAll(/<a [^>]*href="([^"]+)"/g)].map(([, href]) => href.replace(/&amp;/g, "&"));

function expectLinksKeepTheBasis(route, page) {
  const lacking = hrefs(page.text).filter((href) => /^\/(professions|map)/.test(href) && !href.includes("prices=then") && !ROOTS.includes(href));
  if (lacking.length !== 1) throw new Error(`${route}: only the Current switch should lack prices=then, saw ${JSON.stringify(lacking)}`);
  if (!lacking[0].startsWith(route.split("?")[0])) throw new Error(`${route}: the Current switch should stay on the page, saw ${lacking[0]}`);
}

function expectNoBasisInLinks(route, page) {
  const carried = hrefs(page.text).filter((href) => href.includes("prices=") && !href.includes("prices=then"));
  const withThen = hrefs(page.text).filter((href) => href.includes("prices=then"));
  if (carried.length > 0 || withThen.length === 0) throw new Error(`${route}: at Current only the At the time switch should say prices=, saw ${JSON.stringify(withThen.length)} links with then and ${JSON.stringify(carried)}`);
}

/**
 * The earnings page at the price on the day of each haul and at today's price, from market rows seeded for the run: the
 * figures, the chips, the muted other figure, the sort by price change, the rank move of a place and the switch.
 */
export async function earningsPricesAtTheTimeAndCurrent(ctx) {
  const jar = await signedIn(ctx);

  await withMarketPrices(FIXTURE, async () => {
    const then = await read(ctx, jar, `${MINING}&prices=then`);
    expectShown("mining at the time", then, [
      "Prices At the time Current", "Auction prices from AHledger", THEN_COPY,
      "Worth gathered 9 g 63 s ▲ 20% now 11 g 58 s", "Gold per hour 6 g 84 s ▲ 20% now 8 g 23 s",
      "Ember Ore 219 4 s same 8 g 76 s", "Frost Ore vendor 33 2 s 50 c same 82 s 50 c",
      "Copper Ore 4 1 s 20 c ▲ 4,067% 4 s 80 c now 2 g", "Slate Pebble 10 – – –",
    ]);
    expectAbsent("mining at the time", then, ["Prices on record start", NOW_COPY]);
    expectLinksKeepTheBasis(`${MINING}&prices=then`, then);

    const now = await read(ctx, jar, `${MINING}&prices=now`);
    expectShown("mining at current prices", now, [
      "Prices At the time Current", "Auction prices from AHledger", "scans to", NOW_COPY,
      "Worth gathered 11 g 58 s ▲ 20% was 9 g 63 s", "Gold per hour 8 g 23 s ▲ 20% was 6 g 84 s",
      "Ember Ore 219 4 s same 8 g 76 s", "Frost Ore vendor 33 2 s 50 c same 82 s 50 c",
      "Copper Ore 4 50 s ▲ 4,067% 2 g was 4 s 80 c", "Slate Pebble 10 – – –",
    ]);
    expectAbsent("mining at current prices", now, [THEN_COPY, "Prices on record start"]);
    expectNoBasisInLinks(`${MINING}&prices=now`, now);

    const lenient = await read(ctx, jar, `${MINING}&prices=nonsense`);
    expectShown("an unknown basis", lenient, ["Worth gathered 11 g 58 s ▲ 20% was 9 g 63 s"]);

    const skinning = await read(ctx, jar, `${ALL}&tab=skinning&prices=then`);
    expectShown("a haul before the first price on record", skinning, ["Light Leather 1 1 s 50 c ▲ 33% 1 s 50 c now 2 s", "Linen Cloth 20 60 c ▲ 67% 12 s now 20 s", "Ruined Leather Scraps vendor 2 2 c same 4 c"]);
    const skinningNow = await read(ctx, jar, `${ALL}&tab=skinning&prices=now`);
    expectShown("the same hauls at current prices", skinningNow, ["Light Leather 1 2 s ▲ 33% 2 s was 1 s 50 c", "Linen Cloth 20 1 s ▲ 67% 20 s was 12 s"]);

    const fishing = await read(ctx, jar, `${ALL}&tab=fishing&prices=then`);
    expectShown("a price that fell", fishing, ["Raw Brilliant Smallfish 2 2 s ▼ 25% 4 s now 3 s", "Black Pearl vendor 1 3 s same 3 s", "Worth gathered 7 s 45 c ▼ 13% now 6 s 45 c"]);
    const fishingNow = await read(ctx, jar, `${ALL}&tab=fishing&prices=now`);
    expectShown("a price that fell, at current prices", fishingNow, ["Raw Brilliant Smallfish 2 1 s 50 c ▼ 25% 3 s was 4 s", "Worth gathered 6 s 45 c ▼ 13% was 7 s 45 c"]);

    const smithing = await read(ctx, jar, `${ALL}&tab=blacksmithing&prices=then`);
    expectShown("crafted at the time", smithing, ["Worth crafted 1 s ▲ 60% now 1 s 60 c", "Profit 80 c ▲ 75% now 1 s 40 c", "Rough Sharpening Stone 2 50 c ▲ 60% 1 s now 1 s 60 c 20 c 80 c now 1 s 40 c", "Worth is the market price on the day each item was crafted, or the vendor price when that is higher."]);
    const smithingNow = await read(ctx, jar, `${ALL}&tab=blacksmithing&prices=now`);
    expectShown("crafted at current prices", smithingNow, ["Worth crafted 1 s 60 c ▲ 60% was 1 s", "Profit 1 s 40 c ▲ 75% was 80 c", "Rough Sharpening Stone 2 80 c ▲ 60% 1 s 60 c was 1 s 20 c 1 s 40 c was 80 c"]);
  });
}

/** The items table sorts by price change, largest rise first at the time and largest fall first when ascending, and an item with no value goes last. */
export async function earningsItemsSortByPriceChange(ctx) {
  const jar = await signedIn(ctx);

  await withMarketPrices(FIXTURE, async () => {
    const rises = await read(ctx, jar, `${MINING}&prices=then&by=change&dir=desc`);
    expectInOrder("by price change, largest rise first", rises, "Everything gathered", ["Copper Ore", "Ember Ore", "Frost Ore", "Slate Pebble"]);
    const falls = await read(ctx, jar, `${MINING}&prices=now&by=change&dir=asc`);
    expectInOrder("by price change, smallest first", falls, "Everything gathered", ["Ember Ore", "Frost Ore", "Copper Ore", "Slate Pebble"]);
    const fishing = await read(ctx, jar, `${ALL}&tab=fishing&prices=then&by=change&dir=desc`);
    expectInOrder("by price change, a fall after the unchanged", fishing, "Everything gathered", ["Black Pearl", "Big-mouth Clam", "Raw Slitherskin Mackerel", "Raw Brilliant Smallfish"]);
    expectShown("the sorted column", rises, ["Price change ↓"]);
  });
}

/** A place that ranks 12th at the time and 2nd at current prices says so, on the earnings page and on the map, and keeps both figures. */
export async function placesShowTheirRankMoveAtBothBases(ctx) {
  const jar = await signedIn(ctx);

  await withMarketPrices(FIXTURE, async () => {
    const page = await read(ctx, jar, `${MINING}&prices=then&sort=worth&page=2`);
    expectShown("places at the time, second page", page, ["12 ▲10 Elwynn Forest 46, 61", "▲ 4,067% now 2 g", "11 ▼1 Westfall 56, 53"]);
    if (!page.text.includes(RANK_TITLE)) throw new Error("the place that moved from 12th to 2nd should carry the title \"Ranked 12 at the time, 2 at current prices\"");
    const first = await read(ctx, jar, `${MINING}&prices=now&sort=worth`);
    expectShown("places at current prices", first, ["2 ▲10 Elwynn Forest 46, 61", "▲ 4,067% was 4 s 80 c", "3 ▼1 Elwynn Forest 36, 59"]);
    if (!first.text.includes(RANK_TITLE)) throw new Error("the rank move reads the same at current prices");

    const mapThen = await read(ctx, jar, `${MAP}&prices=then&sort=worth&page=2`);
    expectShown("the map list at the time", mapThen, ["Prices At the time Current", "12 ▲10 Elwynn Forest 46, 61", "▲ 4,067% now 2 g"]);
    expectLinksKeepTheBasis(`${MAP}&prices=then&sort=worth&page=2`, mapThen);
    const mapNow = await read(ctx, jar, `${MAP}&prices=now&sort=worth`);
    expectShown("the map list at current prices", mapNow, ["2 ▲10 Elwynn Forest 46, 61", "▲ 4,067% was 4 s 80 c"]);
    expectNoBasisInLinks(`${MAP}&prices=now&sort=worth`, mapNow);
    const open = hrefs(page.text).filter((href) => href.startsWith("/map?") && href.includes("zone="));
    if (open.length !== 3 || !open.every((href) => href.includes("prices=then"))) throw new Error(`Open in map should carry prices=then, saw ${JSON.stringify(open)}`);
    const spent = await read(ctx, jar, `${MINING}&prices=then&sort=hours`);
    expectAbsent("places by time spent", spent, ["Ranked "]);
  });
}

/** An item's detail pairs both prices, at the time first, and what was sold stays the same at both bases while what is held follows the basis. The chart keeps 30 days, so Quiet-Walker's Linen Cloth haul of 2026-11-29 carries the "Days you gathered it" key only while today is within 30 days of it. */
export async function itemDetailPairsTheBasesAndKeepsSoldMoney(ctx) {
  const jar = await signedIn(ctx);

  await withMarketPrices(FIXTURE, async () => {
    const hauled = Date.parse(`${LINEN_HAUL}T00:00:00Z`) >= Date.parse(`${utcDay(-29)}T00:00:00Z`);
    const then = await read(ctx, jar, `${ALL}&item=${LINEN_CLOTH}&prices=then`);
    expectShown("an item at the time", then, [
      "Each, at the time 60 c Each, current 1 s Price change ▲ 67% Worth, at the time 12 s Worth, current 20 s",
      "Sold at auction 10 · 47 s 50 c", "Sold to vendors 5 · 1 s 25 c", "Held 8 · 4 s 80 c ▲ 67% now 8 s",
      ...(hauled ? ["Days you gathered it"] : []), "Your average, 60 c", "Now, 1 s",
    ]);
    if (!hauled) expectAbsent("an item at the time, past the chart", then, ["Days you gathered it"]);
    const now = await read(ctx, jar, `${ALL}&item=${LINEN_CLOTH}&prices=now`);
    expectShown("an item at current prices", now, [
      "Each, at the time 60 c Each, current 1 s Price change ▲ 67% Worth, at the time 12 s Worth, current 20 s",
      "Sold at auction 10 · 47 s 50 c", "Sold to vendors 5 · 1 s 25 c", "Held 8 · 8 s ▲ 67% was 4 s 80 c",
    ]);
    const crafted = await read(ctx, jar, `${ALL}&tab=blacksmithing&item=${SHARPENING_STONE}&prices=then`);
    expectShown("a crafted item at the time", crafted, ["Worth, at the time 1 s Cost, at the time 20 c Profit, at the time 80 c Worth, current 1 s 60 c Cost, current 20 c Profit, current 1 s 40 c"]);
    const earlier = await read(ctx, jar, `${ALL}&tab=mining&item=${COPPER_ORE}&prices=then`);
    expectShown("a haul priced on its own day", earlier, ["Each, at the time 1 s 20 c Each, current 50 s", "Worth, at the time 4 s 80 c Worth, current 2 g"]);
  });
}

/** Where the market record starts later than a haul, the page says so and prices that haul at the first price on record; a haul from after the record starts says nothing. The record is seeded at 2026-11-22, the day after Echo-Witness's fixture session, so the copper read holds on any day, and Lode-Runner (Ember Ore, 2026-11-29) is the character whose hauls are all after it. */
export async function pricesBeforeTheRecordUseTheFirstOne(ctx) {
  const jar = await signedIn(ctx);

  await withMarketPrices(SINCE_FIRST_SESSION, async () => {
    const start = dayText(RECORD_START);
    const then = await read(ctx, jar, `${MINING}&prices=then&item=${COPPER_ORE}`);
    expectShown("a haul before the record", then, [`Prices on record start ${start}. Earlier hauls use the first price on record.`, `4 from before ${start} use the first price on record.`, "Each, at the time 1 s"]);
    const now = await read(ctx, jar, `${MINING}&prices=now&item=${COPPER_ORE}`);
    expectShown("current prices before the record, the chart key", now, [`4 from before ${start} use the first price on record.`]);
    expectAbsent("current prices before the record", now, ["Prices on record start"]);
    const after = await read(ctx, jar, `${MINING}&prices=then&character=${LODE}&item=${EMBER_ORE}`);
    expectAbsent("a haul from after the record starts", after, ["Prices on record start", "use the first price on record"]);
  });
}
