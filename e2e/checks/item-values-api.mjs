import { utcDay, withMarketPrices } from "../market-seed.mjs";
import { expectError, expectJson, expectStatus, rollupsRefreshed } from "../support.mjs";

const READ = "GET /api/v1/installs/me/item-values";
const COPPER_ORE = 2770;
const LINEN_CLOTH = 2589;
const COARSE_THREAD = 2320;
const COPPER_ORE_VENDOR = 40;
const UNKNOWN_ITEM = 999999999;
const SOURCES = ["market", "vendor"];

/**
 * The prices the app reads. The lane seeds no market rows, so an item with a known vendor price is held to that price
 * when it comes from the vendor and to a higher one when a market that the server imported priced it.
 */
export async function installReadsItemValues(ctx) {
  const answer = expectJson(expectStatus(await ctx.client.itemValues(`${COPPER_ORE},${UNKNOWN_ITEM},${COPPER_ORE}`), 200, READ), READ);
  const problems = [];
  if (answer.credit?.name !== "AHledger" || !/^https:\/\//.test(answer.credit?.url ?? "")) problems.push(`credit ${JSON.stringify(answer.credit)}`);
  if (answer.scanned_at !== null && !/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(answer.scanned_at ?? "")) problems.push(`scanned_at ${JSON.stringify(answer.scanned_at)}`);
  if (!Array.isArray(answer.values)) problems.push("values is not a list");
  const ore = (answer.values ?? []).filter((entry) => entry.item_id === COPPER_ORE);
  if (ore.length !== 1) problems.push(`expected Copper Ore once, saw ${ore.length} times`);
  const [one] = ore;
  if (one && !SOURCES.includes(one.from)) problems.push(`from ${JSON.stringify(one.from)}`);
  if (one && (!Number.isInteger(one.copper) || one.copper < COPPER_ORE_VENDOR)) problems.push(`copper ${JSON.stringify(one.copper)}, under the vendor price of ${COPPER_ORE_VENDOR}`);
  if (one?.from === "vendor" && one.copper !== COPPER_ORE_VENDOR) problems.push(`vendor copper ${one.copper}, expected ${COPPER_ORE_VENDOR}`);
  if ((answer.values ?? []).some((entry) => entry.item_id === UNKNOWN_ITEM)) problems.push("an item that does not exist was given a value");
  if (answer.scanned_at === null && one?.from === "market") problems.push("a market value without a scan time");
  if (problems.length > 0) throw new Error(`${READ}: ${problems.join("; ")}, saw ${JSON.stringify(answer).slice(0, 400)}`);
}

/**
 * The vendor asking prices the fixture's sales rebuild kept ride beside the value as `vendor_buy` and never change it. An
 * item with an asking price and no value is returned with `vendor_buy` alone, so both items are in every answer.
 */
export async function installReadsVendorAsks(ctx) {
  await rollupsRefreshed(ctx);
  const asks = new Map([[LINEN_CLOTH, 30], [COARSE_THREAD, 10]]);
  const ids = [...asks.keys(), COPPER_ORE].join(",");
  const answer = expectJson(expectStatus(await ctx.client.itemValues(ids), 200, READ), READ);
  const problems = [];
  for (const entry of answer.values ?? []) {
    const wanted = asks.get(entry.item_id);
    if (wanted !== undefined && entry.vendor_buy !== wanted) problems.push(`item ${entry.item_id} vendor_buy ${JSON.stringify(entry.vendor_buy)}, expected ${wanted}`);
    if (wanted === undefined && "vendor_buy" in entry) problems.push(`item ${entry.item_id} has a vendor_buy of ${entry.vendor_buy} but no vendor was seen to sell it`);
    if (("copper" in entry) !== ("from" in entry)) problems.push(`item ${entry.item_id} has one of copper and from without the other`);
    if ("copper" in entry && (!Number.isInteger(entry.copper) || entry.copper <= 0)) problems.push(`item ${entry.item_id} copper ${JSON.stringify(entry.copper)}`);
    if (!("copper" in entry) && !("vendor_buy" in entry)) problems.push(`item ${entry.item_id} has neither a value nor an asking price`);
  }
  for (const item of asks.keys()) {
    if (!(answer.values ?? []).some((entry) => entry.item_id === item)) problems.push(`item ${item} has an asking price and is not in the answer`);
  }
  if (problems.length > 0) throw new Error(`${READ}?ids=${ids}: ${problems.join("; ")}, saw ${JSON.stringify(answer.values).slice(0, 400)}`);
}

/** The thirty day series is a list of days, oldest first, each with a whole copper price. */
export async function installReadsAnItemsPriceDays(ctx) {
  const route = `${READ}/${COPPER_ORE}/days`;
  const answer = expectJson(expectStatus(await ctx.client.itemValueDays(COPPER_ORE), 200, route), route);
  if (answer.item_id !== COPPER_ORE || !Array.isArray(answer.days)) throw new Error(`${route}: expected item_id ${COPPER_ORE} and a days list, saw ${JSON.stringify(answer).slice(0, 300)}`);
  if (answer.days.length > 30) throw new Error(`${route}: ${answer.days.length} days, at most 30`);
  let previous = "";
  for (const entry of answer.days) {
    if (!/^\d{4}-\d\d-\d\d$/.test(entry.day) || !Number.isInteger(entry.copper) || entry.copper <= 0 || entry.day <= previous) {
      throw new Error(`${route}: a day should be YYYY-MM-DD with a positive whole copper price, oldest first, saw ${JSON.stringify(entry)} after ${previous || "the start"}`);
    }
    previous = entry.day;
  }
  const none = expectJson(expectStatus(await ctx.client.itemValueDays(UNKNOWN_ITEM), 200, `${route} of an item with no prices`), route);
  if (none.days.length !== 0) throw new Error(`${route} of an item with no prices should have no days, saw ${none.days.length}`);
}

export async function itemValuesRefuseWhatIsNotValid(ctx) {
  expectError(await ctx.client.itemValues(COPPER_ORE, { sign: false }), 401, "missing_signature", `an unsigned ${READ}`);
  expectError(await ctx.client.itemValueDays(COPPER_ORE, { sign: false }), 401, "missing_signature", `an unsigned ${READ}/{item}/days`);
  const many = Array.from({ length: 501 }, (_, index) => index + 1).join(",");
  const edge = Array.from({ length: 500 }, (_, index) => index + 1).join(",");
  expectError(await ctx.client.itemValues(many), 422, "invalid_request", `${READ} with 501 ids`);
  expectStatus(await ctx.client.itemValues(edge), 200, `${READ} with 500 ids`);
  for (const bad of ["", "0", "-5", "abc", "1,,2", "1.5", "2770,x", "9999999999"]) {
    expectError(await ctx.client.itemValues(bad), 422, "invalid_request", `${READ}?ids=${bad}`);
  }
  expectError(await ctx.client.request("GET", "/api/v1/installs/me/item-values"), 422, "invalid_request", `${READ} with no ids`);
  for (const bad of ["0", "-5", "abc", "1.5", "9999999999"]) {
    expectError(await ctx.client.itemValueDays(bad), 422, "invalid_request", `${READ}/${bad}/days`);
  }
}

const RANGE = `${READ}/days`;
const [X, Y, Z, W, QUEST, UNPRICED, PICKUP] = [910000001, 910000002, 910000003, 910000004, 910000005, 910000006, 910000007];
const FIXTURE = {
  prices: [
    { item: X, day: -10, market: 0, median: 100, median7d: null },
    { item: X, day: -10, market: 1, median: 301, median7d: 0 },
    { item: X, day: -9, market: 0, median: 120, median7d: 110 },
    { item: Y, day: -5, market: 1, median: 40, median7d: null },
    { item: Y, day: -3, market: 1, median: 90, median7d: 80 },
    { item: W, day: -6, market: 1, median: 500, median7d: null },
    { item: QUEST, day: -6, market: 1, median: 500, median7d: null },
    { item: PICKUP, day: -4, market: 1, median: 500, median7d: null },
  ],
  items: [
    { item: Y, sell: 50, bind: 2, quality: 1 },
    { item: Z, sell: 30, bind: 2, quality: 1 },
    { item: W, sell: 20, bind: 2, quality: 0 },
    { item: QUEST, sell: 10, bind: 4, quality: 1 },
    { item: PICKUP, sell: 15, bind: 1, quality: 1 },
  ],
};

function handWorkedDayValues(offsets) {
  const days = (from, to, value) => Object.fromEntries(Array.from({ length: to - from + 1 }, (_, index) => [from + index, value(from + index)]));
  return {
    [X]: { first: -10, days: { ...days(-10, -10, () => 201), ...days(-9, -3, () => 206), ...days(-2, -2, () => 110) } },
    [Y]: { first: -5, days: { ...days(-5, -4, () => 50), ...days(-3, -1, () => 80) } },
    [Z]: { first: null, days: days(offsets.start, -1, () => 30) },
    [W]: { first: -6, days: days(-6, -1, () => 20) },
    [PICKUP]: { first: -4, days: days(-4, -1, () => 15) },
  };
}

/**
 * The day values the earnings page prices a past haul at (docs/DESIGN.md, Your professions). Two enabled markets, one price
 * row each on a few days, give the median of each market's newest row inside the 7 days up to the day, the 7 day median
 * over the median, rounding half up, the vendor price as a floor and as the only price of a poor or bound item, a quest
 * item with no value, and no days before an item's first row. Days are relative to today, since the answer ends at yesterday.
 */
export async function installReadsItemDayValues(ctx) {
  await withMarketPrices(FIXTURE, async () => {
    const ids = [X, Y, Z, W, QUEST, UNPRICED, PICKUP, X].join(",");
    for (const from of [-12, -4]) {
      const route = `${RANGE}?ids=${ids}&from=${utcDay(from)}`;
      const answer = expectJson(expectStatus(await ctx.client.itemValueRange(ids, utcDay(from)), 200, route), route);
      const problems = [];
      if (answer.to !== utcDay(-1)) problems.push(`to ${answer.to}, expected ${utcDay(-1)}`);
      if (!/^\d{4}-\d\d-\d\d$/.test(answer.recorded_from ?? "") || answer.recorded_from > utcDay(-10)) problems.push(`recorded_from ${answer.recorded_from}, expected a day on or before ${utcDay(-10)}`);
      const start = utcDay(from) > (answer.recorded_from ?? "") ? utcDay(from) : answer.recorded_from;
      if (answer.from !== start) problems.push(`from ${answer.from}, expected the later of ${utcDay(from)} and recorded_from ${answer.recorded_from}`);
      const offset = Math.round((Date.parse(`${start}T00:00:00Z`) - Date.parse(`${utcDay(0)}T00:00:00Z`)) / 86_400_000);
      const wanted = handWorkedDayValues({ start: offset });
      const seen = new Map((answer.items ?? []).map((entry) => [entry.item_id, entry]));
      const expectedIds = Object.keys(wanted).map(Number);
      for (const id of seen.keys()) if (!expectedIds.includes(id)) problems.push(`item ${id} is in the answer and has no value`);
      if ((answer.items ?? []).length !== seen.size) problems.push("an item is in the answer twice");
      for (const id of expectedIds) {
        const entry = seen.get(id);
        const expectedDays = Object.entries(wanted[id].days).filter(([day]) => Number(day) >= offset).map(([day, copper]) => [utcDay(Number(day)), copper]);
        if (expectedDays.length === 0) {
          if (entry) problems.push(`item ${id} should be left out, saw ${JSON.stringify(entry.days)}`);
          continue;
        }
        const first = wanted[id].first === null ? null : utcDay(wanted[id].first);
        if (!entry) problems.push(`item ${id} is not in the answer`);
        else if (entry.first !== first) problems.push(`item ${id} first ${entry.first}, expected ${first}`);
        else if (JSON.stringify(entry.days) !== JSON.stringify(expectedDays)) problems.push(`item ${id} days ${JSON.stringify(entry.days)}, expected ${JSON.stringify(expectedDays)}`);
      }
      if (problems.length > 0) throw new Error(`${route}: ${problems.join("; ")}`);
    }
    for (const from of [0, 5]) {
      const route = `${RANGE}?ids=${X}&from=${utcDay(from)}`;
      const none = expectJson(expectStatus(await ctx.client.itemValueRange(X, utcDay(from)), 200, route), route);
      if (none.items.length !== 0 || none.to !== utcDay(-1)) throw new Error(`${route}: a from of ${utcDay(from)} should answer no items up to ${utcDay(-1)}, saw ${JSON.stringify(none).slice(0, 300)}`);
    }
  });
}

export async function itemDayValuesRefuseWhatIsNotValid(ctx) {
  const from = utcDay(-3);
  expectError(await ctx.client.itemValueRange(COPPER_ORE, from, { sign: false }), 401, "missing_signature", `an unsigned ${RANGE}`);
  expectError(await ctx.client.itemValueRange(COPPER_ORE), 422, "invalid_request", `${RANGE} with no from`);
  for (const bad of ["abc", "2026-13-01", "2026-02-31", "2026-1-1", "20261101", "2026-11-01T00:00:00Z"]) {
    expectError(await ctx.client.itemValueRange(COPPER_ORE, bad), 422, "invalid_request", `${RANGE}?from=${bad}`);
  }
  expectError(await ctx.client.itemValueRange("", from), 422, "invalid_request", `${RANGE} with no ids`);
  for (const bad of ["0", "-5", "abc", "1,,2", "1.5", "9999999999"]) {
    expectError(await ctx.client.itemValueRange(bad, from), 422, "invalid_request", `${RANGE}?ids=${bad}`);
  }
  const edge = Array.from({ length: 200 }, (_, index) => index + 1).join(",");
  expectError(await ctx.client.itemValueRange(`${edge},201`, from), 422, "invalid_request", `${RANGE} with 201 ids`);
  expectStatus(await ctx.client.itemValueRange(edge, from), 200, `${RANGE} with 200 ids`);
}
