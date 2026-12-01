import { runner, withMarketPrices } from "../market-seed.mjs";
import { ALPHA, BRAVO, CEDAR, DELTA, ECHO, FOXTROT, HIDDEN, LATE, SIGNET, entryOf, pageOf } from "../run-lines.mjs";
import { expectStatus } from "../support.mjs";
import { ERROR_PAGE } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const NONE = "No other Scarlet player's upload of this run found.";

async function shared(ctx, character) {
  const route = pageOf(character);
  const shown = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  if (ERROR_PAGE.test(shown.text)) throw new Error(`${route} drew an error page`);
  const text = textOf(shown.text);
  const start = text.indexOf("Shared run");
  if (start < 0) throw new Error(`${route} has no Shared run section, saw ${text.slice(0, 500)}`);
  return { route, html: shown.text, text: text.slice(start) };
}

function expectIn(page, phrases) {
  const missing = phrases.filter((phrase) => !page.text.includes(phrase));
  if (missing.length > 0) throw new Error(`${page.route} shared run should carry ${missing.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${page.text.slice(0, 900)}`);
}

function expectNotIn(page, phrases) {
  const found = phrases.filter((phrase) => page.text.includes(phrase));
  if (found.length > 0) throw new Error(`${page.route} shared run should not carry ${found.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${page.text.slice(0, 900)}`);
}

const count = (page, phrase) => page.text.split(phrase).length - 1;

/** Players of one run are found by the run token, or by boss kills within 15 seconds; their pages are linked and each boss shows its earliest kill. */
export async function aSharedRunJoinsTheUploadsOfOneRun(ctx) {
  const alpha = await shared(ctx, ALPHA);
  expectIn(alpha, ["Players in this run", "Run Alpha (this page)", "Run Bravo", "Run Hidden", "Run Late", "8:20", "14:00", "28:20"]);
  expectNotIn(alpha, ["Run Cedar", "Run Delta", NONE]);
  for (const other of [BRAVO, HIDDEN]) {
    if (!alpha.html.includes(`href="${pageOf(other)}"`)) throw new Error(`${alpha.route} should link the run page ${pageOf(other)} of ${other}`);
  }

  const bravo = await shared(ctx, BRAVO);
  expectIn(bravo, ["Run Alpha", "Run Hidden", "Run Bravo (this page)", "8:00", "13:40", "28:00"]);

  const late = await shared(ctx, LATE);
  expectIn(late, ["Run Alpha", "Run Bravo", "Run Hidden", "Run Late (this page)", "before entering"]);
  if (/-\d+:\d+/.test(late.text)) throw new Error(`${late.route} shows a negative time: ${late.text.slice(0, 900)}`);

  const cedar = await shared(ctx, CEDAR);
  expectIn(cedar, ["Run Delta", "5:00", "15:00"]);
  expectNotIn(cedar, ["Run Alpha"]);
  const delta = await shared(ctx, DELTA);
  expectIn(delta, ["Run Cedar", "4:50", "14:50"]);
}

/** Runs whose tokens differ are not the same run, however close their boss kills are, and a run with no other upload says so. */
export async function runsWithDifferentTokensAreNotOneRun(ctx) {
  for (const [character, other] of [[ECHO, FOXTROT], [FOXTROT, ECHO]]) {
    const page = await shared(ctx, character);
    expectIn(page, [NONE]);
    expectNotIn(page, [other.replace("-", " ")]);
  }
}

function setCharacters(run, names, column, value) {
  run(`update characters set ${column} = ${value} where name in (${names.map((name) => `'${name}'`).join(", ")});`);
}

function stateOf(run, names, column) {
  return Object.fromEntries(run(`select name, ${column} from characters where name in (${names.map((name) => `'${name}'`).join(", ")});`).trim().split("\n").map((row) => row.split("|")));
}

function restore(run, state, column) {
  for (const [name, value] of Object.entries(state)) run(`update characters set ${column} = ${value === "t" ? "true" : "false"} where name = '${name}';`);
}

const PLAYERS = [ALPHA, BRAVO, HIDDEN];

/** Loot is listed for the public players that show their economy, valued from AHledger prices where one exists; each roll is listed once, its winner named only when public. */
export async function aSharedRunListsLootAndRollsOfPublicPlayers(ctx) {
  const run = runner();
  const economy = stateOf(run, PLAYERS, "show_economy");
  try {
    const before = await shared(ctx, ALPHA);
    expectNotIn(before, ["Loot received", "Monastery Signet"]);
    expectIn(before, ["Rolls won", "Monastery Greatsword", "Crimson Robe", "Scarlet Gauntlets", "Worn Charm"]);

    setCharacters(run, PLAYERS, "show_economy", "true");
    await withMarketPrices({ prices: [{ item: SIGNET[0], day: -1, market: 0, median: 31400, median7d: null }], items: [] }, async () => {
      const page = await shared(ctx, ALPHA);
      expectIn(page, ["Loot received", "Run Alpha", "Monastery Signet", "3g 14s", "Crimson Scrap", "Hollow Trinket", "auction prices", "AHledger"]);
      expectIn(page, ["Rolls won", "Monastery Greatsword", "Crimson Robe", "Scarlet Gauntlets", "Worn Charm"]);
      for (const item of ["Monastery Greatsword", "Crimson Robe", "Scarlet Gauntlets", "Worn Charm"]) {
        if (count(page, item) !== 1) throw new Error(`${page.route} should list the roll for ${item} once, saw ${count(page, item)}: ${page.text.slice(0, 1200)}`);
      }
      expectIn(page, ["Monastery Greatsword Run Alpha", "Crimson Robe a player", "Scarlet Gauntlets Run Bravo", "Worn Charm Run Hidden"]);
    });
  } finally {
    restore(run, economy, "show_economy");
  }
}

/** A private player is "A player" to everyone: no name, no link, no loot, no roll named, and only its boss kill times count. */
export async function aPrivatePlayerOfASharedRunGivesOnlyBossTimes(ctx) {
  const run = runner();
  const economy = stateOf(run, PLAYERS, "show_economy");
  const visible = stateOf(run, [HIDDEN], "is_public");
  try {
    setCharacters(run, PLAYERS, "show_economy", "true");
    setCharacters(run, [HIDDEN], "is_public", "false");
    const page = await shared(ctx, ALPHA);
    expectIn(page, ["Run Alpha (this page)", "Run Bravo", "A player", "14:00", "Monastery Signet", "Crimson Scrap", "Worn Charm a player"]);
    expectNotIn(page, ["Run Hidden", "Run-Hidden", "Hollow Trinket"]);
    if (page.html.includes(`href="${pageOf(HIDDEN)}"`) || page.html.includes(`/c/${HIDDEN}`)) throw new Error(`${page.route} links the private ${HIDDEN}`);
    const bravo = await shared(ctx, BRAVO);
    expectNotIn(bravo, ["Run Hidden", "Hollow Trinket"]);
    expectIn(bravo, ["A player", "13:40"]);
    const own = await ctx.http.page(`/c/${HIDDEN}/runs/${entryOf(HIDDEN)}`);
    if (own.status !== 404) throw new Error(`the private ${HIDDEN} should have no run page for a visitor, saw ${own.status}`);
  } finally {
    restore(run, visible, "is_public");
    restore(run, economy, "show_economy");
  }
}
