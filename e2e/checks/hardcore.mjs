import { InstallClient } from "../client.mjs";
import { FALLEN, HIDDEN, KILLER, KILLER_NPC, PLAYER_PSEUDONYM, SPELL_HIT, SURVIVOR } from "../hardcore-lines.mjs";
import { HARDCORE_CHARACTERS, Jar, expectJson, expectStatus, loadFixture, rollupsRefreshed, sleep } from "../support.mjs";
import { tokensOf, showsLines } from "./class-page.mjs";
import { upload } from "./goals.mjs";
import { browserFor } from "./owner.mjs";
import { linkToAccount, signIn } from "./pages.mjs";

const LABEL = "scarlet-web e2e hardcore install";
const PAGE = "/hardcore-deaths";
const COUNTED_WAIT_MS = 90_000;
const COUNTED_POLL_MS = 3000;
const SWITCH_MS = 5000;

const CLIFF_LINE = "2 characters of 3 that reached it died here, 66.7%";
const REASON_NONE_ABOVE = "No character has reached level 32, so odds from level 31 cannot be worked out.";
const REASON_TOO_FEW = "Fewer than 1 character have reached level 59, too few to work out odds.";
const NO_FALLEN = "No fallen hardcore character has a public page yet.";

const readPage = async (ctx, route, jar) => expectStatus(await ctx.http.page(route, jar ? { jar } : {}), 200, `GET ${route}`);

const decoded = (html) => html.replaceAll("&quot;", '"').replaceAll("&#039;", "'").replaceAll("&amp;", "&");

async function memorialOnceCounted(ctx) {
  await rollupsRefreshed({ http: ctx.http });
  const deadline = Date.now() + COUNTED_WAIT_MS;
  for (;;) {
    const page = await readPage(ctx, PAGE);
    if (decoded(page.text).includes(CLIFF_LINE)) return page;
    if (Date.now() > deadline) throw new Error(`${PAGE} did not show "${CLIFF_LINE}" within ${COUNTED_WAIT_MS / 1000}s of the upload being decoded: ${tokensOf(page.text).slice(0, 40).join(" | ")}`);
    await sleep(COUNTED_POLL_MS);
  }
}

function expectLines(tokens, lines, what) {
  const lost = lines.filter((line) => !showsLines(tokens, line));
  if (lost.length > 0) throw new Error(`${what}: expected ${lost.map((line) => JSON.stringify(line)).join(", ")} in order, saw ${tokens.join(" | ").slice(0, 1800)}`);
}

function expectTokens(tokens, wanted, what) {
  const lost = wanted.filter((token) => !tokens.includes(token));
  if (lost.length > 0) throw new Error(`${what}: expected ${lost.map((token) => JSON.stringify(token)).join(", ")}, saw ${tokens.join(" | ").slice(0, 1800)}`);
}

function expectNone(text, unwanted, what) {
  const shown = unwanted.filter((word) => text.includes(word));
  if (shown.length > 0) throw new Error(`${what}: expected none of ${shown.map((word) => JSON.stringify(word)).join(", ")}`);
}

function expectProblems(problems, what) {
  if (problems.length > 0) throw new Error(`${what}: ${problems.join("; ")}`);
}

async function cliffAndOdds(ctx) {
  const whole = await memorialOnceCounted(ctx);
  const tokens = tokensOf(whole.text);
  const chart = decoded(whole.text);
  expectTokens(tokens, ["Hardcore memorial", "Danger Cliff", "Died at level", "Share of characters that reached the level", "The five worst levels"], `${PAGE} headings`);
  expectLines(tokens, [["Level 31", "66.7% · 2 of 3"]], `${PAGE} worst levels`);
  if (!chart.includes(`${CLIFF_LINE}, one of the 5 worst levels`)) throw new Error(`${PAGE}: the chart should say level 31 is one of the 5 worst levels`);

  const warrior = await readPage(ctx, `${PAGE}?class=warrior`);
  const warriorTokens = tokensOf(warrior.text);
  expectTokens(warriorTokens, ["No Warrior hardcore characters have died yet."], `${PAGE}?class=warrior`);
  if (decoded(warrior.text).includes(CLIFF_LINE)) throw new Error(`${PAGE}?class=warrior still shows the death of the other classes`);

  const priest = await readPage(ctx, `${PAGE}?class=priest`);
  expectLines(tokensOf(priest.text), [["Level 31", "100.0% · 1 of 1"]], `${PAGE}?class=priest`);

  const odds = await readPage(ctx, `${PAGE}?class=&level=31`);
  const oddsTokens = tokensOf(odds.text);
  expectTokens(oddsTokens, ["33.3%", "of hardcore characters that reached level 31 went on to level 60. This rests on 3 characters that reached level 31.", "What killed hardcore characters at levels 31 to 35", KILLER, "Falling"], `${PAGE}?level=31`);
  expectLines(oddsTokens, [[KILLER, "1 death"]], `${PAGE}?level=31 killers`);
  if (!odds.text.includes(`href="/creatures/${KILLER_NPC}"`)) throw new Error(`${PAGE}?level=31 should link ${KILLER} to /creatures/${KILLER_NPC}`);

  const mage = await readPage(ctx, `${PAGE}?class=mage&level=31`);
  const mageTokens = tokensOf(mage.text);
  expectTokens(mageTokens, ["What killed Mage hardcore characters at levels 31 to 35", KILLER], `${PAGE}?class=mage&level=31`);
  const killers = mage.text.slice(mage.text.indexOf('id="h-odds-killers"'), mage.text.indexOf('id="fallen"'));
  expectNone(killers, ["Falling"], `${PAGE}?class=mage&level=31 killers show the death of a Priest`);

  const survivor = await readPage(ctx, `${PAGE}?class=warrior&level=58`);
  const survivorTokens = tokensOf(survivor.text);
  expectTokens(survivorTokens, ["No deaths recorded at these levels."], `${PAGE}?class=warrior&level=58`);
  expectTokens(survivorTokens, ["100.0%"], `${PAGE}?class=warrior&level=58`);

  expectTokens(tokensOf((await readPage(ctx, `${PAGE}?class=priest&level=31`)).text), [REASON_NONE_ABOVE], `${PAGE}?class=priest&level=31`);
  expectTokens(tokensOf((await readPage(ctx, `${PAGE}?class=priest&level=59`)).text), [REASON_TOO_FEW], `${PAGE}?class=priest&level=59`);

  for (const query of ["level=60", "level=0", "level=abc", "class=jester&level=30"]) {
    const answer = await ctx.http.request(`${PAGE}?${query}`, { redirect: "manual", headers: { Accept: "text/html" } });
    if (answer.status !== 302 || !answer.headers.get("location")?.endsWith(PAGE)) throw new Error(`${PAGE}?${query} should redirect to ${PAGE}, saw ${answer.status} to ${answer.headers.get("location")}`);
  }
  expectTokens(tokensOf((await readPage(ctx, PAGE)).text), ["Choose a level to see the odds of reaching level 60."], PAGE);
}

function fallenCards(page) {
  const cards = [...page.matchAll(/<a class="sc-tile" href="(\/hardcore-deaths\/[^"]+)"[^>]*>([\s\S]*?)<\/a>/g)];
  return cards.map(([, href, body]) => ({ href, tokens: tokensOf(body) }));
}

async function cardsAndReplay(ctx, withHidden) {
  const page = await readPage(ctx, PAGE);
  const cards = fallenCards(page.text);
  const names = cards.map((card) => card.href);
  const problems = [];
  const ember = cards.find((card) => card.href === `/hardcore-deaths/${FALLEN}`);
  if (!ember) problems.push(`no card for ${FALLEN} among ${names.join(", ") || "none"}`)
  if (ember) {
    for (const token of ["Ember Fallen", "Level 31 Gnome Mage", `Killed by ${KILLER}`]) if (!ember.tokens.includes(token)) problems.push(`the card of ${FALLEN} lacks ${JSON.stringify(token)}, it has ${ember.tokens.join(" | ")}`);
    if (!ember.tokens.some((token) => token.startsWith("Died in "))) problems.push(`the card of ${FALLEN} names no zone`);
  }
  if (cards.some((card) => card.href === `/hardcore-deaths/${SURVIVOR}`)) problems.push(`${SURVIVOR} reached level 60 and has a card`);
  if (cards.some((card) => card.href === `/hardcore-deaths/${HIDDEN}`) !== withHidden) problems.push(`${HIDDEN} ${withHidden ? "is public and has no card" : "is private and has a card"}`);
  if (page.text.includes(PLAYER_PSEUDONYM)) problems.push("the page names a player");
  expectProblems(problems, `${PAGE} cards`);
}

async function replayShowsTheDeath(ctx) {
  const route = `${PAGE}/${FALLEN}`;
  const page = await readPage(ctx, route);
  const tokens = tokensOf(page.text);
  expectTokens(tokens, ["Ember Fallen", "The death", "Final level", "31", "The last hits", "Talents", "Epitaph", "Killing blow"], route);
  expectLines(tokens, [
    ["Hit", "90", "a player", "410 of 600"],
    ["Hit", "150", `${SPELL_HIT} from Defias Conjurer`, "260 of 600"],
    ["Hit", "110", KILLER, "150 of 600"],
    ["Killing blow", "140", KILLER, "10 of 600"],
  ], `${route} recap`);
  expectLines(tokens, [["Levels gained", "1"], ["Kills", "20"], ["Quests", "2"], ["Dungeon runs", "0"], ["Killed by", KILLER]], `${route} epitaph`);
  if (!tokens.includes("Time played")) throw new Error(`${route} shows no Time played`);
  if (!tokens.includes("Date")) throw new Error(`${route} shows no Date`);
  if (!decoded(page.text).includes('"kind":"death"')) throw new Error(`${route} draws no death mark on its map`);
  if (!page.text.includes('<a href="/c/Ember-Fallen">Character page</a>')) throw new Error(`${route} does not link its character page`);
  expectNone(page.text, [PLAYER_PSEUDONYM], `${route} names a player`);
  if (tokens.includes("No talents were recorded for this character.")) throw new Error(`${route} has a talent build and shows none`);
  expectTokens(tokens, ["Ice Barrier", "Cold Snap", "Ice Block"], `${route} talents the character holds`);

  const noDeath = await ctx.http.page(`${PAGE}/${SURVIVOR}`);
  const unknown = await ctx.http.page(`${PAGE}/Nobody-Here`);
  expectProblems([noDeath, unknown].flatMap((answer, at) => (answer.status === 404 ? [] : [`${[SURVIVOR, "Nobody-Here"][at]} answered ${answer.status}`])), `${PAGE}/{name} of a character that has not died or is unknown should be a 404`);
}

async function hiddenFollowsTheSwitch(ctx, client) {
  const browser = await browserFor(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  const me = expectJson(expectStatus(await client.me(), 200, "GET /api/v1/installs/me"), "installs/me");
  if (me.linked !== true) await linkToAccount(ctx.http, jar, client);

  const route = `${PAGE}/${HIDDEN}`;
  expectStatus(await ctx.http.page(route), 200, `GET ${route} while ${HIDDEN} is public`);
  await cardsAndReplay(ctx, true);

  const switchOf = `input[type="checkbox"][aria-label="Public page for ${HIDDEN.replace("-", " ")}"]`;
  const tab = await browser.open(ctx.base + "/account/privacy", { width: 1280, height: 800, cookies: jar.entries() });
  try {
    await tab.until(`document.querySelector('${switchOf}') !== null`, SWITCH_MS, `the privacy page has no public switch for ${HIDDEN} (${tab.problems.join(" | ") || "no page errors"})`);
    await tab.evaluate(`(() => { const box = document.querySelector('${switchOf}'); if (box.checked) box.click(); })()`);
    const deadline = Date.now() + SWITCH_MS;
    while ((await ctx.http.page(`/c/${HIDDEN}`)).status !== 404) {
      if (Date.now() > deadline) throw new Error(`/c/${HIDDEN} never became private for a visitor`);
      await sleep(250);
    }
  } finally {
    await tab.close();
  }

  const answers = [await ctx.http.page(route), await ctx.http.page(route, { jar })];
  expectProblems(answers.flatMap((answer, at) => (answer.status === 404 ? [] : [`${["a visitor", "its owner"][at]} got ${answer.status}`])), `${route} of a private fallen character should be a 404 for everyone`);
  await cardsAndReplay(ctx, false);
  const cliff = await readPage(ctx, PAGE);
  if (!decoded(cliff.text).includes(CLIFF_LINE)) throw new Error(`${PAGE}: the private character's death should still count in the Danger Cliff`);
}

/**
 * An install that uploads three hardcore characters (a Warrior that reached level 60, a Mage that died at level 31 with a
 * recap of four hits and a position, a Priest that died at level 31 to a fall) fills the Hardcore memorial: the Danger
 * Cliff with level 31 as the one level that has a death, the odds and the killers of the form, the cards of the public
 * fallen and the Death Replay of the Mage. Making the Priest private takes its card and its replay away, even from its owner,
 * and leaves its death in the cliff. It runs after the first install's removal because it links its install to the account.
 */
export async function hardcoreMemorialShowsTheCliffTheOddsAndTheFallen(ctx) {
  const client = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, "POST /api/v1/installs for the hardcore install");
  try {
    for (const name of HARDCORE_CHARACTERS) await upload(client, loadFixture(name), `the upload of ${name}`);
    await cliffAndOdds(ctx);
    await cardsAndReplay(ctx, true);
    await replayShowsTheDeath(ctx);
    await hiddenFollowsTheSwitch(ctx, client);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the hardcore install");
  }
  const gone = await ctx.http.page(`${PAGE}/${FALLEN}`);
  if (gone.status !== 404) throw new Error(`${PAGE}/${FALLEN} should be a 404 page once the hardcore install is removed, saw ${gone.status}`);
  expectTokens(tokensOf((await readPage(ctx, PAGE)).text), [NO_FALLEN], `${PAGE} once the hardcore install is removed`);
}
