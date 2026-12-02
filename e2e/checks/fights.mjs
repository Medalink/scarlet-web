import { runner } from "../market-seed.mjs";
import { expectStatus } from "../support.mjs";
import {
  ALPHA, ALPHA_RUN_AT, BOSS_NAME, BOSS_SPELLS, BRAVO, ENCOUNTER, HIDDEN, MENDER, MENDER_ITEMS, MENDER_TALENTS, PAGE_SIZE, TRASH_FIGHTS,
} from "../fight-lines.mjs";
import { ERROR_PAGE } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const FIGHT_LINK = /href="\/fights\/(\d+)"/g;
const shown = (name) => name.replace("-", " ");

async function pageAt(ctx, route) {
  const answer = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  if (ERROR_PAGE.test(answer.text)) throw new Error(`${route} drew an error page`);
  return { html: answer.text, text: textOf(answer.text) };
}

function expectPhrases(route, text, phrases) {
  const missing = phrases.filter((phrase) => !text.includes(phrase));
  if (missing.length > 0) throw new Error(`${route} should carry ${missing.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${text.slice(0, 900)}`);
}

const fightLinks = (html) => [...new Set([...html.matchAll(FIGHT_LINK)].map((found) => Number(found[1])))];

async function bossFightId(ctx) {
  const links = fightLinks((await pageAt(ctx, `/encounters/${ENCOUNTER}`)).html);
  if (links.length !== 1) throw new Error(`/encounters/${ENCOUNTER} should list the one boss fight the three uploads logged once, saw fights ${JSON.stringify(links)}`);
  return links[0];
}

function fightsModule(html) {
  const from = html.indexOf('id="h-fights"');
  if (from < 0) throw new Error("the page has no Fights module");
  const to = html.indexOf('id="h-loadout"', from);
  return html.slice(from, to < 0 ? undefined : to);
}

/** The three players who logged the boss together are one fight with every player they saw, once, and each upload is counted. */
export async function aFightLoggedByThreePlayersIsOneFightWithEveryPlayer(ctx) {
  const id = await bossFightId(ctx);
  const route = `/fights/${id}`;
  const { html, text } = await pageAt(ctx, route);
  expectPhrases(route, text, [BOSS_NAME, "Kill", "3 uploads", "Players", "Damage taken", "Interrupts", "Dispels", "Creatures fought", "Test Add", "What each player did"]);
  if (!/Instance 189|Scarlet Monastery/.test(text)) throw new Error(`${route} should name its instance, saw ${text.slice(0, 400)}`);
  expectPhrases(route, text, [ALPHA, BRAVO, HIDDEN, MENDER].map(shown));
  for (const name of [ALPHA, BRAVO, HIDDEN, MENDER]) if (!html.includes(`href="/players/${name}"`)) throw new Error(`${route} should link /players/${name}`);
  expectPhrases(route, text, ["40,000", "36,000", "18,000", "35,000", "Boss Slam"]);
  const nobody = await ctx.http.page("/fights/999999999");
  if (nobody.status !== 404) throw new Error(`GET /fights/999999999 should answer 404, saw ${nobody.status}`);
}

/** A player's detail holds the deaths with their last hits, and a hit by `p<n>` names the player of the upload that saw it, not the player of that number in another upload. */
export async function aFightPageNamesWhoLandedTheLastHitsOfADeath(ctx) {
  const route = `/fights/${await bossFightId(ctx)}`;
  const { html } = await pageAt(ctx, route);
  const from = html.indexOf(`${shown(MENDER)}:`);
  if (from < 0) throw new Error(`${route} should fold out what ${MENDER} did`);
  const detail = textOf(html.slice(from, html.indexOf("</details>", from)));
  expectPhrases(route, detail, ["Died at 40s", "Last hits", BOSS_SPELLS.slam, BOSS_NAME, "Healing by spell", "Test Mend", "Auras", "Test Fortitude"]);
  if (!new RegExp(`${BOSS_SPELLS.lash}\\s+${shown(BRAVO)}\\s+800`).test(detail)) throw new Error(`${route} should show ${BOSS_SPELLS.lash} landed by ${shown(BRAVO)} for 800, saw ${detail}`);
}

/** A player who uploaded nothing has a page with the gear, talents and stats the logs of others saw, and no character page to link. */
export async function aPlayerNobodyUploadedHasAPage(ctx) {
  const route = `/players/${MENDER}`;
  const { html, text } = await pageAt(ctx, route);
  expectPhrases(route, text, [shown(MENDER), "Priest", "Latest loadout", "Gear", "Talents", "Stats", ...MENDER_ITEMS, ...MENDER_TALENTS, "Armor", "1,800", BOSS_NAME]);
  if (html.includes(`href="/c/${MENDER}"`)) throw new Error(`${route} links a character page nobody has`);
  if (!html.includes('href="/items/910200003"')) throw new Error(`${route} should link the robe at /items/910200003`);
  const nobody = await ctx.http.page("/players/Nobody-Logged");
  if (nobody.status !== 404) throw new Error(`GET /players/Nobody-Logged should answer 404, saw ${nobody.status}`);
}

/** A player with a public site character links its page, and the character page links back. */
export async function aPlayerWithACharacterLinksItsPage(ctx) {
  const { html } = await pageAt(ctx, `/players/${ALPHA}`);
  if (!html.includes(`href="/c/${ALPHA}"`)) throw new Error(`/players/${ALPHA} should link /c/${ALPHA}`);
  const character = await pageAt(ctx, `/c/${ALPHA}`);
  if (!character.html.includes(`href="/players/${ALPHA}"`)) throw new Error(`/c/${ALPHA} should link /players/${ALPHA}`);
}

/** A player's fights come newest first in pages of 25 that follow a cursor, with no fight on two pages and none missing. */
export async function aPlayersFightsPageByCursor(ctx) {
  const route = `/players/${ALPHA}`;
  const first = await pageAt(ctx, route);
  const firstIds = fightLinks(fightsModule(first.html));
  if (firstIds.length !== PAGE_SIZE) throw new Error(`${route} should list ${PAGE_SIZE} fights, saw ${firstIds.length}`);
  expectPhrases(route, first.text, [`${TRASH_FIGHTS + 1} fights`, "Older"]);
  if (first.html.includes('rel="prev"')) throw new Error(`${route} should have no newer page`);
  if (firstIds[0] !== (await bossFightId(ctx))) throw new Error(`${route} should list the boss fight, the newest, first`);
  const older = first.html.match(/href="([^"]+)" rel="next"/);
  if (older === null) throw new Error(`${route} should link its older page`);

  const next = `${older[1].replaceAll("&amp;", "&")}`;
  const second = await pageAt(ctx, next);
  const secondIds = fightLinks(fightsModule(second.html));
  if (secondIds.length !== TRASH_FIGHTS + 1 - PAGE_SIZE) throw new Error(`${next} should list ${TRASH_FIGHTS + 1 - PAGE_SIZE} fights, saw ${secondIds.length}`);
  if (secondIds.some((id) => firstIds.includes(id))) throw new Error(`${next} repeats a fight of the first page`);
  const newer = second.html.match(/href="([^"]+)" rel="prev"/);
  if (newer === null) throw new Error(`${next} should link its newer page`);
  const back = fightLinks(fightsModule((await pageAt(ctx, newer[1].replaceAll("&amp;", "&"))).html));
  if (JSON.stringify(back) !== JSON.stringify(firstIds)) throw new Error(`${newer[1]} should list the first page again`);
  const bad = await pageAt(ctx, `${route}?before=nonsense`);
  if (JSON.stringify(fightLinks(fightsModule(bad.html))) !== JSON.stringify(firstIds)) throw new Error(`${route}?before=nonsense should list the first page`);
}

/** The encounter page lists the fight logged of it with its top damage player, and the run page links the fights of the run. */
export async function theEncounterAndRunPagesLinkTheFight(ctx) {
  const id = await bossFightId(ctx);
  const encounter = await pageAt(ctx, `/encounters/${ENCOUNTER}`);
  expectPhrases(`/encounters/${ENCOUNTER}`, encounter.text, ["Logged fights", shown(BRAVO), "40,000"]);
  if (!encounter.html.includes(`href="/players/${BRAVO}"`)) throw new Error(`/encounters/${ENCOUNTER} should link its top damage player at /players/${BRAVO}`);

  const run = `/c/${ALPHA}/runs/${ALPHA_RUN_AT}`;
  const page = await pageAt(ctx, run);
  if (!fightLinks(page.html).includes(id)) throw new Error(`${run} should link /fights/${id}`);
  expectPhrases(run, page.text, ["Fights", BOSS_NAME]);
}

/** A fight a private character logged is still public: its players and figures show, the character's own page stays 404, and its player page has no link to it. */
export async function aPrivateUploadersFightStaysPublic(ctx) {
  const run = runner();
  const character = `/c/${HIDDEN}`;
  const was = run(`select is_public from characters where name = '${HIDDEN}';`).trim() === "t";
  try {
    run(`update characters set is_public = false where name = '${HIDDEN}';`);
    const hidden = await ctx.http.page(character);
    if (hidden.status !== 404) throw new Error(`${character} should be 404 while ${HIDDEN} is private, saw ${hidden.status}`);
    const id = await bossFightId(ctx);
    const { html, text } = await pageAt(ctx, `/fights/${id}`);
    expectPhrases(`/fights/${id}`, text, [shown(HIDDEN), "18,000", BOSS_NAME]);
    if (!html.includes(`href="/players/${HIDDEN}"`)) throw new Error(`/fights/${id} should link /players/${HIDDEN} while ${HIDDEN} is private`);
    const player = await pageAt(ctx, `/players/${HIDDEN}`);
    expectPhrases(`/players/${HIDDEN}`, player.text, [shown(HIDDEN), BOSS_NAME]);
    if (player.html.includes(`href="${character}"`)) throw new Error(`/players/${HIDDEN} links the private page ${character}`);
  } finally {
    run(`update characters set is_public = ${was} where name = '${HIDDEN}';`);
  }
}
