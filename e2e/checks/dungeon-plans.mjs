import { Skip, expectStatus } from "../support.mjs";
import { ELECTROCUTIONER, GOLF, GRUBBIS, GUARD, ARMORY_BOSS, ARMORY, GNOMEREGAN, entryOf } from "../run-lines.mjs";
import { ERROR_PAGE } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const PLAN_CREDIT = "Terrain © Blizzard Entertainment. Drawn by Scarlet.";
const OPENMAP_CREDIT = "Map art © Blizzard Entertainment. Map by OpenMap";
const SHADOWFANG = 33;
const JOURNAL_BOSS = "Test Boss Ten";

async function plansAreBuilt(ctx) {
  ctx.dungeonMaps ??= ((await ctx.http.request(`/dungeons/${GNOMEREGAN}/places`, { headers: { Accept: "application/json" } })).json?.floors ?? []).length > 0;
  if (!ctx.dungeonMaps) throw new Skip("this server has no dungeon maps (its maps disk has no dungeons/dungeons.json), so the floor plans are not checked");
}

async function html(ctx, route) {
  const shown = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  if (ERROR_PAGE.test(shown.text)) throw new Error(`${route} drew an error page`);
  return shown.text;
}

const labelled = (page, label) => page.includes(`aria-label="${label}"`);
const pinned = (page, name) => page.includes(`title="${name}"`);
const PLAN_SIZE = 'width="2004" height="1336"';
const figureOf = (page, label) => page.split('<figure class="floor"').slice(1).map((rest) => rest.split("</figure>")[0]).find((figure) => labelled(figure, label)) ?? "";
const pinnedOn = (page, label, name) => pinned(figureOf(page, label), name);

/** Gnomeregan is drawn from plans: three creatures that die at one spot of the map, three levels apart, land on three levels, and the places answer carries no level number of its own. */
export async function dungeonPlacesSplitByLevel(ctx) {
  await plansAreBuilt(ctx);
  const route = `/dungeons/${GNOMEREGAN}/places`;
  const answer = expectStatus(await ctx.http.request(route, { headers: { Accept: "application/json" } }), 200, `GET ${route}`);
  const floors = answer.json?.floors;
  if (!Array.isArray(floors) || floors.length < 3) throw new Error(`${route} should answer one list of places for each of the plans, saw ${answer.text.slice(0, 400)}`);
  const seen = floors.map((cells) => cells.map(([npc, , , kills]) => `${npc}x${kills}`));
  const want = [[`${GRUBBIS[0]}x2`], [`${ELECTROCUTIONER[0]}x1`], [`${GUARD[0]}x1`]];
  for (const [level, cells] of want.entries()) {
    if (JSON.stringify(seen[level]) !== JSON.stringify(cells)) throw new Error(`${route}: level ${level + 1} should hold ${cells.join(", ")}, saw ${JSON.stringify(seen)}`);
  }
  if (floors.slice(3).some((cells) => cells.length > 0)) throw new Error(`${route}: no kill was made above level 3, saw ${JSON.stringify(seen)}`);
}

/** The dungeon page of a plan instance credits the plan's terrain, pins a boss on the level it was killed on, pins a boss no kill reached where its plan's encounter journal place puts it, and lists the bosses neither reached. */
export async function dungeonPagePinsBossesOnTheirPlans(ctx) {
  await plansAreBuilt(ctx);
  const gnomeregan = await html(ctx, `/dungeons/${GNOMEREGAN}`);
  if (!textOf(gnomeregan).includes(PLAN_CREDIT)) throw new Error(`/dungeons/${GNOMEREGAN} should credit ${PLAN_CREDIT}`);
  if (textOf(gnomeregan).includes(OPENMAP_CREDIT)) throw new Error(`/dungeons/${GNOMEREGAN} draws only plans and should carry no OpenMap credit`);
  const checks = [
    [pinnedOn(gnomeregan, "Bosses on Level 1", GRUBBIS[1]) && !pinnedOn(gnomeregan, "Bosses on Level 2", GRUBBIS[1]) && !pinnedOn(gnomeregan, "Bosses on Level 3", GRUBBIS[1]), "Grubbis pinned on Level 1 only, where it was killed, not at its journal place on Level 3"],
    [pinnedOn(gnomeregan, "Bosses on Level 3", JOURNAL_BOSS) && !pinnedOn(gnomeregan, "Bosses on Level 1", JOURNAL_BOSS), `${JOURNAL_BOSS} pinned at its journal place on Level 3`],
    [pinnedOn(gnomeregan, "Bosses on Level 2", ELECTROCUTIONER[1]) && !pinnedOn(gnomeregan, "Bosses on Level 1", ELECTROCUTIONER[1]), "Electrocutioner 6000 pinned on Level 2 only"],
    [!pinned(gnomeregan, GUARD[1]), "no pin for a creature that is no boss"],
    [textOf(gnomeregan).includes("No kill place recorded yet for:"), "the bosses with no kill place listed under the map"],
    [figureOf(gnomeregan, "Bosses on Level 1").includes(PLAN_SIZE), "the plan picture at its own size"],
  ];
  const missing = checks.filter(([ok]) => !ok).map(([, what]) => what);
  if (missing.length > 0) throw new Error(`/dungeons/${GNOMEREGAN} should show ${missing.join(", ")}`);

  const armory = await html(ctx, `/dungeons/${ARMORY}`);
  if (!textOf(armory).includes(PLAN_CREDIT)) throw new Error(`/dungeons/${ARMORY} should credit ${PLAN_CREDIT}`);
  if (!pinnedOn(armory, "Bosses on Armory", ARMORY_BOSS[1])) throw new Error(`/dungeons/${ARMORY} should pin ${ARMORY_BOSS[1]} on the Armory plan`);
}

/** An instance with no plan keeps its floor pictures and their credit. */
export async function dungeonWithoutPlansKeepsItsCredit(ctx) {
  await plansAreBuilt(ctx);
  const text = textOf(await html(ctx, `/dungeons/${SHADOWFANG}`));
  if (!text.includes(OPENMAP_CREDIT)) throw new Error(`/dungeons/${SHADOWFANG} should keep its credit ${OPENMAP_CREDIT}`);
  if (text.includes(PLAN_CREDIT)) throw new Error(`/dungeons/${SHADOWFANG} has no plan and should not credit one`);
}

/** A run page puts each kill on the plan its height chooses, numbered in kill order, with the plan credit and the floor styles loaded. */
export async function runPagePutsKillsOnTheirPlans(ctx) {
  await plansAreBuilt(ctx);
  const route = `/c/${GOLF}/runs/${entryOf(GOLF)}`;
  const page = await html(ctx, route);
  const text = textOf(page);
  const levels = [["Level 1", GRUBBIS[1]], ["Level 2", ELECTROCUTIONER[1]], ["Level 3", GUARD[1]]];
  const missing = levels.filter(([level, name]) => levels.some(([other]) => pinnedOn(page, `Kills on ${other}`, name) !== (other === level))).map(([level, name]) => `${name} on ${level} only`);
  if (missing.length > 0) throw new Error(`${route} should pin ${missing.join(", ")}`);
  if (!text.includes(PLAN_CREDIT)) throw new Error(`${route} should credit ${PLAN_CREDIT}`);
  if (!/<li value="1">Grubbis ×2/.test(page)) throw new Error(`${route} should count the two Grubbis kills in one pin`);
  if (!/resources\/css\/dungeons|dungeons[^"']*\.css/.test(page)) throw new Error(`${route} should load the floor styles`);
}
