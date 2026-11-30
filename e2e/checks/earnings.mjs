import { ECHO, Jar, expectStatus, rollupsRefreshed } from "../support.mjs";
import { ERROR_PAGE, signIn } from "./pages.mjs";
import { linkedInstall } from "./owner.mjs";
import { holdsWithNoDigitBeside, textOf } from "./professions.mjs";

const PRIVATE_CACHE = "max-age=0, must-revalidate, no-cache, no-store, private";
export const ALL = "/professions?scope=mine&days=all";
const STRANGER = "Tailor-Stranger";
export const IDLE_CHARACTER = "Ice-Reader";
const SHARPENING_STONE = 2862;
const COPPER_ORE = 2770;
const LINEN_BANDAGE = 1251;
const LINEN_CLOTH = 2589;
const NO_PRICES = "No auction prices are on record. Worth is the vendor price.";

export async function signedIn(ctx) {
  await rollupsRefreshed(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  await linkedInstall(ctx);
  return jar;
}

export async function read(ctx, jar, route, status = 200) {
  const answer = await ctx.http.page(route, { jar });
  if (answer.status === 429) throw new Error(`GET ${route} signed in: the account routes refused the request, wait a minute between runs, see DEV.md`);
  expectStatus(answer, status, `GET ${route} signed in`);
  if (status === 200 && ERROR_PAGE.test(answer.text)) throw new Error(`${route}: the body carries the markers of an error page: ${answer.text.slice(0, 300)}`);
  const plain = textOf(answer.text);
  return { ...answer, plain, vendorOnly: plain.includes(NO_PRICES) };
}

export function expectShown(route, page, phrases, figures = []) {
  const wanted = page.vendorOnly ? [...phrases, ...figures] : phrases;
  const missing = wanted.filter((phrase) => !holdsWithNoDigitBeside(page.plain, phrase));
  if (missing.length > 0) {
    const from = Math.max(page.plain.indexOf("Your professions"), 0);
    throw new Error(`${route}: expected ${missing.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${page.plain.slice(from, from + 1400)}`);
  }
}

export function expectAbsent(route, page, phrases) {
  const present = phrases.filter((phrase) => page.plain.includes(phrase));
  if (present.length > 0) throw new Error(`${route}: should not show ${present.map((phrase) => JSON.stringify(phrase)).join(", ")}`);
}

function expectBefore(route, page, first, second) {
  const table = page.plain.indexOf("Everything gathered or crafted");
  const at = page.plain.indexOf(first, table);
  const later = page.plain.indexOf(second, table);
  if (at < 0 || later < 0 || (page.vendorOnly && at > later)) throw new Error(`${route}: expected ${JSON.stringify(first)} before ${JSON.stringify(second)}`);
}

/**
 * The account's own earnings page. On a server with no market rows the worth is the vendor price and the figures are
 * worked out by hand from the fixture: Fishing 3 s 75 c, Mining 1 s 60 c, Skinning 1 s 4 c, Herbalism 75 c, two Rough
 * Sharpening Stones that cost 10 c of reagents each, one Linen Bandage whose Linen Cloth costs the 30 c a vendor asks, and
 * three Charred Wolf Meat of a recipe with no reagents on record. The page is private like the other own pages.
 */
export async function ownEarningsPageShowsTheAccount(ctx) {
  const jar = await signedIn(ctx);

  const all = await read(ctx, jar, ALL);
  expectShown(ALL, all, [
    "Your professions", "Whole account", "Professions by what they made", "Total by day", "Everything gathered or crafted",
    "3 crafts have no recipe on record and are left out of profit.", "Black Pearl", "Rough Sharpening Stone", "Linen Bandage", "Stitched Pouch", "Slate Pebble", "1 to 19 of 19",
    "1 craft has an item with no price and is left out of profit.",
  ], [
    "Worth gathered 3 g 54 s", "Crafting profit 7 s 98 c", "Earned 3 g 62 s", "Fishing 3 s 75 c", "Mining 2 g 81 s", "Leatherworking 7 s 28 c profit", "Blacksmithing 40 c profit", "First Aid 30 c profit",
  ]);
  if (!all.vendorOnly && !all.plain.includes("Auction prices from AHledger")) {
    throw new Error(`${ALL} should either say no auction prices are on record or credit AHledger, saw ${all.plain.slice(all.plain.indexOf("7 days"), all.plain.indexOf("7 days") + 300)}`);
  }
  expectAbsent(ALL, all, ["Places by gold per hour", "units leaving", "Sold to vendors", "Listed at auction"]);
  if (!all.text.includes('<meta name="robots" content="noindex">') || all.text.includes('rel="canonical"')) {
    throw new Error(`${ALL} should say noindex and carry no canonical link`);
  }
  if (all.headers.get("cache-control") !== PRIVATE_CACHE) {
    throw new Error(`${ALL} should be sent with Cache-Control ${PRIVATE_CACHE}, saw ${JSON.stringify(all.headers.get("cache-control"))}`);
  }
  if (!all.text.includes('href="/professions?scope=mine&amp;tab=mining&amp;days=all"')) {
    throw new Error(`${ALL}: the tabs should link the page's own addresses with the period kept`);
  }

  const mining = await read(ctx, jar, `${ALL}&tab=mining&character=${ECHO}`);
  expectShown("mining tab", mining, ["Places by gold per hour", "Gold per hour", "Total gold", "Time spent", "3 nodes", "Where the place is", "Copper Ore", "Open in map", "1 to 1 of 1"], ["Worth gathered 1 s 60 c", "no rate"]);
  expectAbsent("mining tab", mining, ["Places by worth", "Places by hours"]);
  const bySpent = await read(ctx, jar, `${ALL}&tab=mining&character=${ECHO}&sort=hours`);
  expectShown("mining tab by time spent", bySpent, ["Places by time spent"]);
  if (!/href="\/map\?[^"]*scope=mine/.test(mining.text)) throw new Error("the mining tab should link each place to the account's own map");
  expectAbsent("mining tab", mining, ["Reagent cost"]);

  const fishing = await read(ctx, jar, `${ALL}&tab=fishing`);
  expectShown("fishing tab", fishing, ["Black Pearl", "Raw Brilliant Smallfish", "Big-mouth Clam", "Raw Slitherskin Mackerel"], ["Worth gathered 3 s 75 c"]);

  const smithing = await read(ctx, jar, `${ALL}&tab=blacksmithing`);
  expectShown("blacksmithing tab", smithing, ["Worth crafted", "Reagent cost", "Profit", "Items crafted 2", "Recipes 1", "Rough Sharpening Stone", "Cost"], ["Worth crafted 60 c", "Reagent cost 20 c", "Profit 40 c"]);
  expectAbsent("blacksmithing tab", smithing, ["have no recipe on record", "Places by gold per hour"]);

  const cooking = await read(ctx, jar, `${ALL}&tab=cooking`);
  expectShown("cooking tab", cooking, ["Reagent cost –", "Profit –", "Skill gained 1", "3 crafts have no recipe on record and are left out of profit.", "Charred Wolf Meat"], ["Worth crafted 24 c"]);

  expectShown("mining tab place", mining, ["Elwynn Forest"]);
}

/** Search, sort and paging read the address: a match narrows the table, the sort orders it and bad values fall back. */
export async function ownEarningsItemsSearchAndSort(ctx) {
  const jar = await signedIn(ctx);

  const search = await read(ctx, jar, `${ALL}&q=ore`);
  expectShown("search", search, ["Copper Ore", "Ember Ore", "Frost Ore", "1 to 3 of 3"]);
  expectAbsent("search", search, ["Silverleaf", "Peacebloom", "Light Leather"]);
  if (!search.text.includes('name="q"') || !search.text.includes('value="mine"')) throw new Error("the search form should keep scope=mine and the query");

  const none = await read(ctx, jar, `${ALL}&tab=blacksmithing&q=zzz`);
  expectShown("no match", none, ["No item matches"]);

  const dearest = await read(ctx, jar, ALL);
  expectBefore("worth descending", dearest, "Black Pearl", "Ruined Leather Scraps");
  const cheapest = await read(ctx, jar, `${ALL}&by=worth&dir=asc`);
  expectBefore("worth ascending", cheapest, "Ruined Leather Scraps", "Black Pearl");

  const smithing = await read(ctx, jar, `${ALL}&tab=blacksmithing&by=cost&dir=desc`);
  expectShown("sorted by cost", smithing, ["Rough Sharpening Stone"], ["20 c", "40 c"]);
  const odd = await read(ctx, jar, `${ALL}&tab=nonsense&sort=zz&by=zz&dir=zz&p=0&page=-2&item=9999999999`);
  expectShown("unknown values", odd, ["Professions by what they made", "1 to 19 of 19"], ["Worth gathered 3 g 54 s"]);
}

/** An item opened from the table shows its worth, who made it and, for a crafted item, the reagents with their quantity, price and cost. */
export async function ownEarningsItemDetail(ctx) {
  const jar = await signedIn(ctx);

  const crafted = await read(ctx, jar, `${ALL}&tab=blacksmithing&item=${SHARPENING_STONE}`);
  expectShown("crafted item", crafted, ["Rough Sharpening Stone", "Reagents", "Rough Stone vendor 2", "By character", `${ECHO} 2`], ["Rough Stone vendor 2 10 c 20 c", "Worth, current 60 c Cost, current 20 c Profit, current 40 c"]);
  if (!crafted.text.includes('aria-selected="true"')) throw new Error("the opened item's row should be marked selected");

  const bandage = await read(ctx, jar, `${ALL}&tab=first-aid&item=${LINEN_BANDAGE}`);
  expectShown("crafted item with a vendor reagent", bandage, ["Linen Bandage", "Reagents", "Linen Cloth"], ["Linen Cloth vendor 1 30 c 30 c", "Worth, current 60 c Cost, current 30 c Profit, current 30 c"]);

  const gathered = await read(ctx, jar, `${ALL}&tab=mining&item=${COPPER_ORE}`);
  expectShown("gathered item", gathered, ["Copper Ore", "Where you get it", "By character"]);
  expectAbsent("gathered item", gathered, ["Reagents"]);
  expectShown("a gathered item whose character shares too little", gathered, ["Sold and held needs", "shared. Turn it on in What you share"]);
  expectAbsent("a gathered item whose characters share too little", gathered, ["Sold at auction", "Sold to vendors"]);
  if (!/<a href="\/account">What you share<\/a>/.test(gathered.text)) throw new Error("the sentence about what to share should link /account");
  const lacksOne = await read(ctx, jar, `${ALL}&tab=mining&character=${ECHO}&item=${COPPER_ORE}`);
  expectShown("a gathered item whose character lacks one group", lacksOne, ["Sold and held needs “Gold, vendors, auctions, mail and trade” shared. Turn it on in What you share"]);
  expectAbsent("a gathered item whose character lacks one group", lacksOne, ["Turn them on"]);

  const cloth = await read(ctx, jar, `${ALL}&item=${LINEN_CLOTH}`);
  expectShown("sold and held", cloth, ["Sold and held", "Sold at auction 10 · 47 s 50 c", "Sold to vendors 5 · 1 s 25 c", "Held 8 ·"]);
  expectAbsent("sold and held", cloth, ["Sold and held needs"]);
  const skinning = await read(ctx, jar, `${ALL}&tab=skinning&item=${LINEN_CLOTH}`);
  expectShown("sold and held of one tab", skinning, ["Sold at auction 10 · 47 s 50 c", "Sold to vendors 5 · 1 s 25 c", "Held 8 ·"]);
  expectShown("where a gathered item is got", gathered, ["Elwynn Forest"]);
}

function expectOrder(route, page, phrases) {
  const from = Math.max(page.plain.indexOf("Places by"), 0);
  const at = phrases.map((phrase) => page.plain.indexOf(phrase, from));
  const wrong = phrases.filter((_, index) => at[index] < 0 || (index > 0 && at[index] < at[index - 1]));
  if (wrong.length > 0) throw new Error(`${route}: expected ${phrases.map((phrase) => JSON.stringify(phrase)).join(" before ")} in that order, saw ${page.plain.slice(from, from + 900)}`);
}

/**
 * Lode-Runner's twelve mining places and four herb places rank by gold per hour, total gold and time spent over two pages;
 * the places under five minutes have no rate and come last; a craft with an unpriced reagent is left out of cost and profit.
 */
export async function ownEarningsRanksPlacesAndLeavesUncostedCraftsOut(ctx) {
  const jar = await signedIn(ctx);

  const first = await read(ctx, jar, `${ALL}&tab=mining`);
  expectShown("mining places, first page", first, ["Places by gold per hour", "1 to 10 of 13", "Where the 10 places are", "Next"]);
  expectAbsent("mining places, first page", first, ["Previous", "no rate"]);
  const second = await read(ctx, jar, `${ALL}&tab=mining&page=2`);
  expectShown("mining places, second page", second, ["11 to 13 of 13", "Where the 3 places are", "Previous", "no rate"]);
  expectAbsent("mining places, second page", second, ["Next"]);
  const byWorth = await read(ctx, jar, `${ALL}&tab=mining&sort=worth`);
  const byHours = await read(ctx, jar, `${ALL}&tab=mining&sort=hours`);
  expectShown("mining places by total gold", byWorth, ["Places by total gold"]);
  expectShown("mining places by time spent", byHours, ["Places by time spent"]);
  if (first.vendorOnly) {
    expectOrder("mining places by rate", first, ["Elwynn Forest 50, 47", "Elwynn Forest 46, 52", "Westfall 55, 48", "Westfall 52, 46", "Elwynn Forest 36, 59", "Westfall 58, 49"]);
    expectOrder("mining places by rate, second page", second, ["Westfall 56, 53", "Elwynn Forest 39, 44", "Elwynn Forest 46, 61"]);
    expectOrder("mining places by total gold", byWorth, ["Elwynn Forest 50, 47", "Elwynn Forest 46, 52", "Elwynn Forest 36, 59", "Westfall 55, 48"]);
    expectOrder("mining places by time spent", byHours, ["Elwynn Forest 36, 59", "Elwynn Forest 42, 41", "Elwynn Forest 46, 52", "Westfall 58, 49"]);
  }

  const herbs = await read(ctx, jar, `${ALL}&tab=herbalism`);
  expectShown("herb places", herbs, ["Places by gold per hour", "1 to 4 of 4", "Dawnleaf", "Mossroot"]);

  const leather = await read(ctx, jar, `${ALL}&tab=leatherworking`);
  expectShown("leatherworking tab", leather, ["1 craft has an item with no price and is left out of profit.", "Items crafted 3", "Stitched Pouch"], ["Worth crafted 12 s", "Reagent cost 72 c", "Profit 7 s 28 c"]);
  expectAbsent("leatherworking tab", leather, ["have no recipe on record"]);
  const pouch = await read(ctx, jar, `${ALL}&tab=leatherworking&item=90131`);
  expectShown("a pouch crafted from costed and uncosted recipes", pouch, ["Reagents", "Ember Ore"], ["Ember Ore vendor 4 18 c 72 c", "7 s 28 c profit"]);
  expectAbsent("a pouch crafted from costed and uncosted recipes", pouch, ["Ember Thread"]);

  const pebble = await read(ctx, jar, `${ALL}&tab=mining&item=90103`);
  expectShown("an item with no value", pebble, ["Quantity 10 Each, current – Each, at the time – Price change – Worth, current – Worth, at the time –", "Slate Pebble"]);
  expectAbsent("an item with no value", pebble, ["Worth 0 c"]);
}

/** One character narrows every figure, a character of another install is a 404 and an empty period says so. */
export async function ownEarningsFollowsTheCharacterAndPeriod(ctx) {
  const jar = await signedIn(ctx);

  const echo = await read(ctx, jar, `${ALL}&character=${ECHO}`);
  expectShown("one character", echo, ["Professions by what they made", "1 to 11 of 11"], ["Worth gathered 7 s 14 c", "Crafting profit 40 c"]);

  const idle = await read(ctx, jar, `${ALL}&character=${IDLE_CHARACTER}`);
  expectShown("a character with nothing", idle, ["No gathers or crafts", `${IDLE_CHARACTER} has no gather or craft on record.`]);

  await read(ctx, jar, `${ALL}&character=${STRANGER}`, 404);

  const week = await read(ctx, jar, "/professions?scope=mine&days=7");
  if (!week.plain.includes("Worth gathered") && !week.plain.includes("No gathers or crafts")) {
    throw new Error(`/professions?scope=mine&days=7 should show the figures or the empty state, saw ${week.plain.slice(0, 600)}`);
  }
}
