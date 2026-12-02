import { BAND_RUNS, ELWYNN, GOLD, MATE, WALKER, WITH_MORE, WITH_NAMES } from "../band-lines.mjs";
import { RELAY } from "../relay-lines.mjs";
import { STRANGER, expectStatus } from "../support.mjs";
import { owner } from "./account.mjs";
import { ERROR_PAGE, heading } from "./pages.mjs";

const OWNER = { headers: { Accept: "text/html" } };
const ROUTE = "/account/sessions";
const PAGE_SIZE = 12;
const MOST_PAGES = 12;

const shown = (name) => name.replace("-", " ");
const plain = (html) => html.replace(/<(script|style|svg)[\s\S]*?<\/\1>/g, " ").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").replace(/(\d) ([gsc])(?![a-z])/g, "$1$2").trim();
const hrefFor = (name, start) => `/c/${name}/sessions/${start}`;

const read = async (ctx, jar, route) => expectStatus(await ctx.http.request(route, { jar, ...OWNER }), 200, `GET ${route}`);

function bandsOf(html) {
  return [...html.matchAll(/<a class="(ss[^"]*)" href="([^"]+)">([\s\S]*?)<\/a>/g)].map((match) => ({
    classes: match[1].split(" "),
    href: match[2],
    time: match[3].match(/<time datetime="([^"]+)"/)?.[1] ?? "",
    text: plain(match[3]),
    with: withOf(match[3]),
  }));
}

function withOf(band) {
  const row = band.match(/<p class="ss-with">([\s\S]*?)<\/p>/)?.[1];
  if (row === undefined) return null;
  return {
    word: row.match(/^<em>([^<]*)<\/em>/)?.[1] ?? "",
    names: [...row.matchAll(/<span([^>]*)><i style="background:([^"]*)"><\/i>([^<]*)<\/span>/g)].map((one) => ({ name: one[3], color: one[2], title: one[1].match(/title="([^"]*)"/)?.[1] ?? "" })),
    more: Number(row.match(/<em>\+(\d+) more<\/em>/)?.[1] ?? 0),
  };
}

const bandAt = (bands, name, start) => {
  const band = bands.find((one) => one.href === hrefFor(name, start));
  if (band === undefined) throw new Error(`${ROUTE} should hold a band linking ${hrefFor(name, start)}, saw ${JSON.stringify(bands.map((one) => one.href))}`);
  return band;
};

const nextOf = (html) => html.match(/<a class="[^"]*" href="(\/account\/sessions\?[^"]+)">Show more<\/a>/)?.[1]?.replaceAll("&amp;", "&") ?? null;

async function walk(ctx, jar) {
  const pages = [];
  let route = ROUTE;
  while (route !== null && pages.length < MOST_PAGES) {
    const page = await read(ctx, jar, route);
    pages.push({ route, html: page.text, bands: bandsOf(page.text) });
    route = nextOf(page.text);
  }
  return pages;
}

/** A visitor with no session is sent to sign in and never sees the page. */
export async function bandsNeedASignIn(ctx) {
  const answer = await ctx.http.request(ROUTE, { redirect: "manual", ...OWNER });
  if (answer.status === 200 || answer.status >= 500) throw new Error(`GET ${ROUTE} without a session should redirect or refuse, saw ${answer.status}`);
}

/** The Sessions tab follows Account in the section nav, marks itself on its page, and the page is headed Sessions with the map credit. */
export async function bandsPageHasItsTabAndCredit(ctx) {
  const jar = await owner(ctx);
  const page = await read(ctx, jar, ROUTE);
  const text = plain(page.text);
  if (ERROR_PAGE.test(page.text) || !heading("Sessions").test(page.text)) throw new Error(`${ROUTE} should be headed Sessions without an error`);
  const links = [...page.text.slice(page.text.indexOf("<h1")).matchAll(/<a [^>]*href="(\/account(?:\/[a-z-]+)?)"/g)].map((match) => match[1]);
  if (links.indexOf("/account") < 0 || links.indexOf("/account/sessions") !== links.indexOf("/account") + 1) throw new Error(`the Sessions tab should follow Account in the nav, saw ${JSON.stringify(links)}`);
  if (!page.text.includes('<a href="/account/sessions" aria-current="page">')) throw new Error(`${ROUTE} should mark the Sessions tab as the current page`);
  if (!text.includes("Terrain © Blizzard Entertainment. Drawn by Scarlet.")) throw new Error(`${ROUTE} should carry the map credit line`);
}

/** Newest first across pages, 12 to a page, the hero only on the first page's first band, no zero in a totals line, and Show more never repeats a run. */
export async function bandsListNewestFirstAndPage(ctx) {
  const jar = await owner(ctx);
  const pages = await walk(ctx, jar);
  const first = pages[0].bands;
  if (first.length !== PAGE_SIZE || pages.length < 2) throw new Error(`the account holds more than ${PAGE_SIZE} runs, so page 1 should hold ${PAGE_SIZE} bands and a Show more, saw ${first.length} bands on ${pages.length} page(s)`);
  const all = pages.flatMap((page) => page.bands);
  const heroes = pages.map((page) => page.bands.filter((band) => band.classes.includes("ss-hero")).length);
  if (heroes[0] !== 1 || !first[0].classes.includes("ss-hero") || heroes.slice(1).some((count) => count !== 0)) throw new Error(`only the first band of the first page is the hero, saw ${JSON.stringify(heroes)}`);
  const times = all.map((band) => Date.parse(band.time));
  if (times.some((time, at) => Number.isNaN(time) || (at > 0 && time >= times[at - 1]))) throw new Error(`the bands should run newest first by start with none repeated, saw ${JSON.stringify(all.map((band) => band.time))}`);
  const links = new Set(all.map((band) => band.href));
  if (links.size !== all.length) throw new Error(`a run should show once across the pages, saw ${all.length} bands for ${links.size} links`);
  const zero = all.find((band) => /(^| )0 (kills?|quests?|dungeon runs?|deaths?)\b/.test(band.text));
  if (zero) throw new Error(`a zero is left out of the totals, saw ${zero.text.slice(0, 200)}`);
  bandAt(all, WALKER, BAND_RUNS.cast);
}

/** A run of two characters lists the main one first with its level range, the other with its own rate, and the figure is the main character's XP an hour. */
export async function bandsShowTheCastAndTheRate(ctx) {
  const jar = await owner(ctx);
  const all = (await walk(ctx, jar)).flatMap((page) => page.bands);

  const cast = bandAt(all, WALKER, BAND_RUNS.cast).text;
  const walker = cast.indexOf(`${shown(WALKER)} 30 to 31`);
  const mate = cast.indexOf(`${shown(MATE)} 25`);
  if (walker < 0 || mate < walker || cast.slice(walker, mate).includes("an hour")) throw new Error(`the run of ${WALKER} and ${MATE} should name ${shown(WALKER)} 30 to 31 first without a rate beside it, then ${shown(MATE)} 25, saw ${cast}`);
  if (!/Band Mate 25 · \S+( \d+m)? · 1,800 XP an hour/.test(cast)) throw new Error(`${shown(MATE)} after the first should add its played time and "1,800 XP an hour", saw ${cast}`);
  if (!/ 30 kills\b/.test(cast) || !/7,200 XP an hour/.test(cast) || cast.includes("earned") || cast.includes("distance")) throw new Error(`the run should total 30 kills and show 7,200 XP an hour with no gold totals, saw ${cast}`);
  if (cast.includes("1h 20m")) throw new Error(`the 20 minutes ${shown(MATE)} played inside the hour of ${shown(WALKER)} count once in the run's time, saw ${cast}`);

  const tie = bandAt(all, WALKER, BAND_RUNS.tie).text;
  if (tie.indexOf(shown(WALKER)) > tie.indexOf(shown(MATE)) || !tie.includes(shown(MATE))) throw new Error(`with equal time the character that started first is the main one, saw ${tie}`);

  const solo = bandAt(all, WALKER, BAND_RUNS.solo).text;
  if (!/4,500 XP an hour/.test(solo) || !/Band Walker 31\b/.test(solo) || !/ 12 kills\b/.test(solo)) throw new Error(`a run alone should show Band Walker 31, 12 kills and 4,500 XP an hour, saw ${solo}`);
}

/** At the level cap the rate is gold an hour, a gain with no sign, and the totals end with what was earned and what was spent. */
export async function bandsShowGoldAtTheCap(ctx) {
  const jar = await owner(ctx);
  const all = (await walk(ctx, jar)).flatMap((page) => page.bands);
  const gold = bandAt(all, GOLD, BAND_RUNS.gold).text;
  if (!/ 15g gold an hour\b/.test(gold) || gold.includes("+15g") || gold.includes("XP an hour")) throw new Error(`a level 60 run should show 15g gold an hour with no sign, saw ${gold}`);
  if (!/ 5 kills · 10g earned · 2g ?50s spent\b/.test(gold)) throw new Error(`the totals should end with "10g earned · 2g 50s spent", saw ${gold}`);
  if (!/Band Gold 60\b/.test(gold)) throw new Error(`the cast should read Band Gold 60, saw ${gold}`);
}

/** A run under 900 seconds of play draws no rate, and its totals still show. */
export async function bandsLeaveOutTheRateOfAShortRun(ctx) {
  const jar = await owner(ctx);
  const all = (await walk(ctx, jar)).flatMap((page) => page.bands);
  const short = bandAt(all, WALKER, BAND_RUNS.short);
  if (short.text.includes("an hour") || !/ 1 kill\b/.test(short.text)) throw new Error(`a ten minute run should show 1 kill and no rate, saw ${short.text}`);
}

/** The character picker narrows the list to that character's own runs, and a character of another account is a 404. */
export async function bandsPickerNarrowsAndRefusesStrangers(ctx) {
  const jar = await owner(ctx);
  const page = await read(ctx, jar, ROUTE);
  for (const name of [WALKER, MATE, GOLD]) {
    if (!page.text.includes(`<option value="${name}"`)) throw new Error(`the picker should offer ${name}`);
  }
  const only = await read(ctx, jar, `${ROUTE}?character=${GOLD}`);
  const gold = bandsOf(only.text);
  if (gold.length !== 1 || gold[0].href !== hrefFor(GOLD, BAND_RUNS.gold)) throw new Error(`?character=${GOLD} should hold its one run, saw ${JSON.stringify(gold.map((band) => band.href))}`);
  const walker = bandsOf((await read(ctx, jar, `${ROUTE}?character=${WALKER}`)).text);
  if (walker.length !== 4 || walker.some((band) => band.text.includes(shown(MATE)) || band.text.includes(shown(GOLD)))) throw new Error(`?character=${WALKER} should hold its 4 runs and no other character, saw ${walker.length}: ${walker.map((band) => band.text.slice(0, 80)).join(" | ")}`);
  const stranger = await ctx.http.request(`${ROUTE}?character=${STRANGER}`, { jar, ...OWNER });
  if (stranger.status !== 404) throw new Error(`?character=${STRANGER} belongs to another install and should answer 404, saw ${stranger.status}`);
}

/**
 * A run grouped with other players ends with a `With` row of five names: friends and guild mates first (Birch Vane, Dune Marsh, who is a friend in one piece
 * and a plain player in the other, with the seconds of both added, then Fern Wick), then the most seconds, then the name, and `+1 more` for the sixth. The
 * account's own Band Mate, who stood in the group, is left out. A run with no group has no row.
 */
export async function bandsNameTheOtherPlayersOfARun(ctx) {
  const jar = await owner(ctx);
  const all = (await walk(ctx, jar)).flatMap((page) => page.bands);
  const grouped = bandAt(all, WALKER, BAND_RUNS.cast).with;
  if (grouped === null) throw new Error(`the run of ${WALKER} and ${MATE} was grouped and should end with a With row, saw ${bandAt(all, WALKER, BAND_RUNS.cast).text}`);
  const names = grouped.names.map((one) => one.name);
  if (grouped.word !== "With" || JSON.stringify(names) !== JSON.stringify(WITH_NAMES.map(shown))) throw new Error(`the With row should read With ${WITH_NAMES.map(shown).join(", ")}, saw ${grouped.word} ${names.join(", ")}`);
  if (grouped.more !== WITH_MORE) throw new Error(`the sixth other player should read +${WITH_MORE} more, saw +${grouped.more}`);
  if (names.includes(shown(MATE))) throw new Error(`${shown(MATE)} is one of the account's characters and should be left out of the With row, saw ${names.join(", ")}`);
  const tags = grouped.names.map((one) => one.title).join("|");
  if (tags !== "Guild|Friend|Friend||") throw new Error(`the guild mate, the friend and the friend of one piece should carry their tag in order, saw ${tags}`);
  if (grouped.names[0].color !== "#f48cba" || grouped.names[3].color !== "#3fc7eb") throw new Error(`a name's dot takes its class colour (Paladin #f48cba, Mage #3fc7eb), saw ${grouped.names.map((one) => one.color).join(", ")}`);

  const alone = [BAND_RUNS.tie, BAND_RUNS.short, BAND_RUNS.solo].map((start) => bandAt(all, WALKER, start)).concat(bandAt(all, GOLD, BAND_RUNS.gold)).filter((band) => band.with !== null);
  if (alone.length > 0) throw new Error(`a run with no group should have no With row, saw ${JSON.stringify(alone.map((band) => band.href))}`);
}

/** The account home and a character's own session list keep the session card they had. */
export async function bandsLeaveTheOldCardsAlone(ctx) {
  const jar = await owner(ctx);
  for (const route of ["/account", `/c/${RELAY}?sessions=10`]) {
    const page = await read(ctx, jar, route);
    if (/<a class="ss[ "]/.test(page.text)) throw new Error(`${route} should not draw a session band`);
    if (!page.text.includes('class="sc-panel block px-5 py-4')) throw new Error(`${route} should still draw its session cards`);
  }
}

function mapOf(html, href) {
  const band = html.split('<a class="ss').find((chunk) => chunk.includes(`href="${href}"`));
  if (band === undefined) throw new Error(`${ROUTE} should hold a band linking ${href}`);
  const draw = band.match(/data-route="([^"]*)"/);
  return draw === null ? null : JSON.parse(draw[1].replaceAll("&quot;", '"'));
}

/** A band of a run with no path points draws the sheet of its zone with no route and no marks; a band with a route draws its route. */
export async function bandsWithNoRouteDrawTheSheetOfTheirZone(ctx) {
  const jar = await owner(ctx);
  const html = (await walk(ctx, jar)).map((page) => page.html).join(" ");
  const href = (start) => hrefFor(WALKER, start);

  const bare = mapOf(html, href(BAND_RUNS.short));
  if (bare === null || bare.cover !== true || bare.points.length !== 0 || bare.marks.length !== 0 || bare.art?.map !== ELWYNN) throw new Error(`a run with no path points should draw the sheet of Elwynn Forest, its zone, covering the band, with no points and no marks, saw ${JSON.stringify(bare)}`);

  const walked = mapOf(html, href(BAND_RUNS.solo));
  if (walked === null || walked.cover === true || walked.points.length < 4 || walked.art?.map !== ELWYNN) throw new Error(`a run with a route should still draw its route on the sheet of Elwynn Forest, saw ${JSON.stringify(walked)}`);
}
