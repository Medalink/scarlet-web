import { ECHO, LODE, STRANGER } from "../support.mjs";
import { ALL, IDLE_CHARACTER, expectAbsent, expectShown, read, signedIn } from "./earnings.mjs";

const PRIVATE_CACHE = "max-age=0, must-revalidate, no-cache, no-store, private";
const NO_PLACES = "No gathering is recorded for your characters in this period.";
const ELWYNN = 1429;
const WESTFALL = 1436;
const MINING = "/map?scope=mine&tab=mining&days=all";
const ROW = /<li[^>]*><span class="no">(\d+)<\/span><span class="where">(.*?)<\/span><span class="rate">(.*?)<\/span><span class="facts">(.*?)<\/span>/g;

const strip = (html) => html.replace(/<[^>]+>/g, " ").replace(/&amp;/g, "&").replace(/\s+/g, " ").trim();

function placesOf(html) {
  return [...html.matchAll(ROW)].map(([, rank, where, rate, facts]) => `${rank} | ${strip(where)} | ${strip(rate)} | ${strip(facts).split(" · ")[0]}`);
}

function specOf(html) {
  const match = html.match(/data-world-map="([^"]*)"/);
  if (!match) throw new Error("the page draws no map");
  return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&amp;/g, "&"));
}

const pinsOf = (html) => specOf(html).layers.marks.map((mark) => mark.label);
const hrefs = (html) => [...html.matchAll(/(?:href|value)="([^"]*)"/g)].map(([, href]) => href.replace(/&amp;/g, "&"));

function expectSame(route, what, seen, wanted) {
  if (JSON.stringify(seen) !== JSON.stringify(wanted)) throw new Error(`${route}: ${what}: expected ${JSON.stringify(wanted)}, saw ${JSON.stringify(seen)}`);
}

function expectLink(route, page, wanted) {
  if (!hrefs(page.text).includes(wanted)) throw new Error(`${route}: expected a link to ${wanted}, saw ${hrefs(page.text).filter((href) => href.includes("tab=")).join(", ")}`);
}

/**
 * The map ranks the places the earnings page ranks: the same rows in the same order on both pages of the list and under each
 * sort, one numbered pin for each row of the page shown, and the page says what is open.
 */
export async function mapRanksTheSamePlacesAsTheEarningsPage(ctx) {
  const jar = await signedIn(ctx);

  const tabs = [
    ["first page by gold per hour", "", ["Mining, all time, all characters, by gold per hour", "Places by gold per hour", "1 to 10 of 13", "Next"], 10],
    ["second page", "&page=2", ["11 to 13 of 13", "Previous", "no rate"], 3],
    ["by total gold", "&sort=worth", ["Mining, all time, all characters, by total gold", "Places by total gold"], 10],
    ["by time spent", "&sort=hours", ["Mining, all time, all characters, by time spent", "Places by time spent"], 10],
  ];
  for (const [label, extra, phrases, pins] of tabs) {
    const earnings = await read(ctx, jar, `${ALL}&tab=mining${extra}`);
    const map = await read(ctx, jar, `${MINING}${extra}`);
    const route = `${MINING}${extra} (${label})`;
    expectSame(route, "the rows of the list", placesOf(map.text), placesOf(earnings.text));
    expectSame(route, "the pins", pinsOf(map.text), placesOf(map.text).map((row) => row.split(" | ")[0]));
    if (pinsOf(map.text).length !== pins) throw new Error(`${route}: expected ${pins} pins, saw ${pinsOf(map.text).length}`);
    expectShown(route, map, phrases);
    if (map.headers.get("cache-control") !== PRIVATE_CACHE) throw new Error(`${route}: expected Cache-Control ${PRIVATE_CACHE}, saw ${JSON.stringify(map.headers.get("cache-control"))}`);
    if (!map.text.includes('<meta name="robots" content="noindex">')) throw new Error(`${route}: expected noindex`);
  }
  const first = await read(ctx, jar, MINING);
  expectAbsent(MINING, first, ["no rate"]);
}

/** The map opens on the zone of the best place, a place in another zone links to that zone, and every link keeps the choices. */
export async function mapKeepsTheChoicesAndOpensOnTheBestZone(ctx) {
  const jar = await signedIn(ctx);

  const best = await read(ctx, jar, `${MINING}&sort=hours`);
  const zone = specOf(best.text).fit;
  if (typeof zone !== "number") throw new Error(`${MINING}&sort=hours should open on a zone, saw ${JSON.stringify(zone)}`);
  const other = zone === ELWYNN ? WESTFALL : ELWYNN;
  expectLink(MINING, best, `/map?scope=mine&tab=mining&days=all&sort=hours&zone=${other}`);
  expectLink(MINING, best, `/map?scope=mine&tab=mining&days=all&sort=worth&zone=${zone}`);
  expectLink(MINING, best, `/map?scope=mine&tab=mining&days=all&sort=hours&page=2&zone=${zone}`);
  expectLink(MINING, best, `/professions?scope=mine&tab=mining&days=all&sort=hours`);

  const opened = await read(ctx, jar, `${MINING}&zone=${other}`);
  if (specOf(opened.text).fit !== other) throw new Error(`${MINING}&zone=${other} should open on ${other}, saw ${specOf(opened.text).fit}`);

  const row = await read(ctx, jar, `${ALL}&tab=mining&sort=hours&page=2`);
  const open = hrefs(row.text).filter((href) => href.startsWith("/map?") && href.includes("zone="));
  if (open.length !== 3 || !open.every((href) => href.startsWith("/map?scope=mine&tab=mining&days=all&sort=hours&page=2&zone="))) {
    throw new Error(`Open in map on ${ALL}&tab=mining&sort=hours&page=2 should carry the tab, period, sort and page, saw ${JSON.stringify(open)}`);
  }
  const followed = await read(ctx, jar, open[0]);
  expectShown(open[0], followed, ["Mining, all time, all characters, by time spent", "11 to 13 of 13"]);

  const lode = await read(ctx, jar, `${MINING}&character=${LODE}&sort=hours`);
  expectShown(`${MINING}&character=${LODE}`, lode, ["Mining, all time, Lode Runner, by time spent", "1 to 10 of 12"]);
  const lodeZone = specOf(lode.text).fit;
  expectLink(`${MINING}&character=${LODE}`, lode, `/map?scope=mine&tab=mining&days=all&sort=hours&zone=${lodeZone}`);
  expectLink(`${MINING}&character=${LODE}`, lode, `/map?scope=mine&tab=mining&character=${ECHO}&days=all&sort=hours&zone=${lodeZone}`);
}

/** A map without `tab`, everyone's map, one character's map and a visitor's address are what they were, and an account with no gathers gets a plain note. */
export async function mapWithoutPlacesIsUnchanged(ctx) {
  const jar = await signedIn(ctx);

  for (const route of ["/map?scope=mine", `/map?character=${ECHO}`, "/map?tab=mining&days=all", "/map"]) {
    const page = await read(ctx, jar, route);
    expectAbsent(route, page, ["Places by", NO_PLACES, "Your professions"]);
    if (pinsOf(page.text).length !== 0) throw new Error(`${route}: should draw no pins, saw ${JSON.stringify(pinsOf(page.text))}`);
  }
  const visitor = await ctx.http.page(MINING);
  if (visitor.status !== 200 || visitor.text.includes("Places by") || visitor.text.includes("Your professions")) {
    throw new Error(`${MINING} signed out should be the world map, saw ${visitor.status}: ${visitor.text.slice(0, 300)}`);
  }

  const idle = await read(ctx, jar, `${MINING}&character=${IDLE_CHARACTER}`);
  expectShown("a character with no gathers", idle, [NO_PLACES]);
  expectAbsent("a character with no gathers", idle, ["1 to", "Next", "Previous"]);
  if (pinsOf(idle.text).length !== 0) throw new Error(`a character with no gathers should have no pins, saw ${JSON.stringify(pinsOf(idle.text))}`);

  await read(ctx, jar, `${MINING}&character=${STRANGER}`, 404);
  const past = await read(ctx, jar, `${MINING}&page=99`);
  expectShown("a page past the end", past, ["1 to 10 of 13"]);
}
