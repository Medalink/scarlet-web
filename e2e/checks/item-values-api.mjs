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
