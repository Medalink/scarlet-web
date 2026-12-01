import crypto from "node:crypto";
import { runner, withMarketPrices } from "../market-seed.mjs";
import { ECHO, expectError, expectJson, expectStatus } from "../support.mjs";
import { read, signedIn } from "./earnings.mjs";

const CRAFTING = "/market/crafting";
const PRIVATE_CACHE = "max-age=0, must-revalidate, no-cache, no-store, private";
const OWN_RECIPES = [2660, 3275, 90141];
const API = `/api/v1/public${CRAFTING}`;
const HINT = "the crafting matrix keeps its rows for SCARLET_CRAFTING_CACHE_SECONDS (600 by default): set it to 0 in the server's .env for a lane, see DEV.md";

const FIRST_ID = 900000400;
const [OUT_A, OUT_B, OUT_C, OUT_D] = [1, 2, 3, 4].map((n) => FIRST_ID + n);
const [REG_X, REG_Y, REG_Z] = [11, 12, 13].map((n) => FIRST_ID + n);
const [R_PLAIN, R_DOUBLE, R_LOSS, R_NO_REAGENT_PRICE, R_NO_OUTPUT_PRICE, R_NO_REAGENTS] = [21, 22, 23, 24, 25, 26].map((n) => FIRST_ID + n);

const REAGENTS = [
  [R_PLAIN, REG_X, 5],
  [R_DOUBLE, REG_Y, 2],
  [R_LOSS, REG_X, 6],
  [R_NO_REAGENT_PRICE, REG_X, 1],
  [R_NO_REAGENT_PRICE, REG_Z, 1],
  [R_NO_OUTPUT_PRICE, REG_X, 1],
];
const RECIPES = [
  [R_PLAIN, OUT_A, 1],
  [R_DOUBLE, OUT_B, 2],
  [R_LOSS, OUT_D, 1],
  [R_NO_REAGENT_PRICE, OUT_A, 1],
  [R_NO_OUTPUT_PRICE, OUT_C, 1],
  [R_NO_REAGENTS, OUT_A, 1],
];
const COSTED = [R_DOUBLE, R_PLAIN, R_LOSS];
const UNCOSTED = [R_NO_REAGENT_PRICE, R_NO_OUTPUT_PRICE, R_NO_REAGENTS];
const MINE = new Set([...COSTED, ...UNCOSTED]);

const PRICES = [
  { item: OUT_A, day: 0, market: 0, median: 20000, sold: 20 },
  { item: OUT_A, day: -1, market: 0, median: 18000 },
  { item: OUT_B, day: 0, market: 0, median: 10000, sold: 50 },
  { item: OUT_D, day: 0, market: 0, median: 5000, sold: 300 },
  { item: REG_X, day: 0, market: 0, median: 1000 },
  { item: REG_Y, day: 0, market: 0, median: 4000 },
];
const VENDOR_Y = 500;
const EXPECTED = {
  [R_DOUBLE]: { worth: 20000, cost: 2 * VENDOR_Y, profit: 19000, margin: 1900, volume: 5 },
  [R_PLAIN]: { worth: 20000, cost: 5000, profit: 15000, margin: 300, volume: 2 },
  [R_LOSS]: { worth: 5000, cost: 6000, profit: -1000, margin: -16.7, volume: 30 },
};

async function withCrafting(body) {
  const run = runner();
  const clean = () => {
    run(`delete from recipe_reagents where recipe_spell_id > ${FIRST_ID}; delete from recipes where recipe_spell_id > ${FIRST_ID}; delete from vendor_prices where item_id > ${FIRST_ID};`);
  };
  clean();
  try {
    run(`insert into recipes (recipe_spell_id, output_item_id, min_quantity) values ${RECIPES.map(([id, item, quantity]) => `(${id}, ${item}, ${quantity})`).join(", ")};`);
    run(`insert into recipe_reagents (recipe_spell_id, item_id, quantity) values ${REAGENTS.map(([id, item, quantity]) => `(${id}, ${item}, ${quantity})`).join(", ")};`);
    run(`insert into vendor_prices (item_id, copper, seen_at) values (${REG_Y}, ${VENDOR_Y}, now());`);
    return await withMarketPrices({ prices: PRICES }, body);
  } finally {
    clean();
  }
}

const unique = () => crypto.randomUUID().slice(0, 8);

async function matrix(ctx, query = "") {
  const limit = 50 + crypto.randomInt(0, 51);
  const params = new URLSearchParams(query);
  params.set("limit", String(limit));
  const rows = [];
  let meta = null;
  let route = `${API}?${params}`;
  for (let page = 0; page < 200; page += 1) {
    const json = expectJson(expectStatus(await ctx.http.api(route), 200, `GET ${route}`), route);
    meta ??= json.meta;
    rows.push(...json.data);
    if (typeof json.meta.next_cursor !== "string") break;
    route = `${API}?${params}&cursor=${json.meta.next_cursor}`;
  }
  return { rows, meta, route: `${API}?${params}` };
}

const idOf = (row) => row.recipe.id;
const position = (rows, id) => rows.findIndex((row) => idOf(row) === id);
const ofMine = (rows) => rows.filter((row) => MINE.has(idOf(row)));

function check(problems, holds, what) {
  if (!holds) problems.push(what);
}

function failWith(problems, route) {
  if (problems.length > 0) throw new Error(`${route}:\n${problems.join("\n")}\n${HINT}`);
}

/** The matrix prices each seeded recipe by the value rule and leaves a recipe with an unpriced reagent, output or no reagents uncosted, listed after every costed one. */
export async function craftingMatrixPricesTheSeededRecipes(ctx) {
  await withCrafting(async () => {
    const { rows, meta, route } = await matrix(ctx);
    const problems = [];
    for (const id of MINE) check(problems, position(rows, id) >= 0, `recipe ${id} is not listed`);
    for (const id of COSTED) {
      const row = rows.find((candidate) => idOf(candidate) === id);
      const want = EXPECTED[id];
      check(
        problems,
        row?.worth === want.worth && row?.cost === want.cost && row?.profit === want.profit && row?.margin === want.margin && row?.volume === want.volume,
        `recipe ${id} is ${JSON.stringify({ worth: row?.worth, cost: row?.cost, profit: row?.profit, margin: row?.margin, volume: row?.volume })}, expected ${JSON.stringify(want)}`,
      );
    }
    for (const id of UNCOSTED) {
      const row = rows.find((candidate) => idOf(candidate) === id);
      check(problems, row !== undefined && row.cost === null && row.profit === null && row.margin === null, `recipe ${id} has a cost, profit or margin: ${JSON.stringify(row)}`);
    }
    const double = rows.find((row) => idOf(row) === R_DOUBLE);
    check(problems, double?.quantity === 2 && double?.item?.id === OUT_B && double?.item?.path === `/items/${OUT_B}`, `the double recipe makes ${JSON.stringify(double?.item)} x${double?.quantity}`);
    check(problems, double?.recipe?.path === `/spells/${R_DOUBLE}`, `the recipe path ${double?.recipe?.path}`);
    check(problems, double?.reagents?.length === 1 && double.reagents[0].copper === VENDOR_Y && double.reagents[0].quantity === 2, `the vendor ask is the cost of a reagent the market prices higher: ${JSON.stringify(double?.reagents)}`);
    const unpriced = rows.find((row) => idOf(row) === R_NO_REAGENT_PRICE);
    check(problems, unpriced?.reagents?.some((reagent) => reagent.item_id === REG_Z && reagent.copper === null), `the unpriced reagent is not null: ${JSON.stringify(unpriced?.reagents)}`);
    const plain = rows.find((row) => idOf(row) === R_PLAIN);
    check(problems, plain?.trend?.length === 7 && plain.trend[6] === 20000 && plain.trend[5] === 18000 && plain.trend[0] === null, `the trend of the plain recipe is ${JSON.stringify(plain?.trend)}`);
    const lastCosted = Math.max(...rows.map((row, at) => (row.profit === null ? -1 : at)));
    const firstUncosted = rows.findIndex((row) => row.profit === null);
    check(problems, firstUncosted === -1 || firstUncosted > lastCosted, "an uncosted recipe is listed before a costed one");
    check(problems, meta.credit?.name === "AHledger" && /^https:\/\//.test(meta.credit?.url ?? ""), `credit ${JSON.stringify(meta.credit)}`);
    check(problems, meta.sort === "profit" && meta.trend_days === 7 && meta.recipes >= MINE.size && meta.costed >= COSTED.length, `meta ${JSON.stringify(meta)}`);
    check(problems, meta.profitable >= 2 && meta.best >= 19000, `meta profitable ${meta.profitable} best ${meta.best}`);
    failWith(problems, route);
  });
}

/** profit, margin and volume order the costed recipes, an uncosted recipe stays last under each, a page of 2 continues by its cursor and a bad sort or limit is refused. */
export async function craftingSortsAndPagesFollowTheAddress(ctx) {
  await withCrafting(async () => {
    const problems = [];
    for (const [sort, want] of [
      ["profit", [R_DOUBLE, R_PLAIN, R_LOSS]],
      ["margin", [R_DOUBLE, R_PLAIN, R_LOSS]],
      ["volume", [R_LOSS, R_DOUBLE, R_PLAIN]],
    ]) {
      const { rows } = await matrix(ctx, `sort=${sort}`);
      const costed = ofMine(rows).filter((row) => row.profit !== null).map(idOf);
      check(problems, JSON.stringify(costed) === JSON.stringify(want), `sort=${sort}: ${costed}, expected ${want}`);
      const lastCosted = Math.max(...rows.map((row, at) => (row.profit === null ? -1 : at)));
      const firstUncosted = rows.findIndex((row) => row.profit === null);
      check(problems, firstUncosted === -1 || firstUncosted > lastCosted, `sort=${sort} lists an uncosted recipe before a costed one`);
      const ties = ofMine(rows).filter((row) => row.profit === null).map(idOf);
      check(problems, sort === "volume" || JSON.stringify(ties) === JSON.stringify([...UNCOSTED].sort((a, b) => a - b)), `sort=${sort} uncosted order ${ties}`);
    }
    const first = expectJson(expectStatus(await ctx.http.api(`${API}?limit=2&_=${unique()}`), 200, "the first page of 2"), "the first page of 2");
    const cursor = first.meta.next_cursor;
    check(problems, first.data.length === 2 && typeof cursor === "string", `the first page of 2 holds ${first.data.length} rows, next_cursor ${cursor}`);
    if (typeof cursor === "string") {
      const second = expectJson(expectStatus(await ctx.http.api(`${API}?limit=2&cursor=${cursor}`), 200, "the second page of 2"), "the second page of 2");
      const seen = new Set(first.data.map(idOf));
      check(problems, second.data.length > 0 && second.data.every((row) => !seen.has(idOf(row))), `the second page repeats rows: ${second.data.map(idOf)}`);
    }
    failWith(problems, "the crafting sorts");
    expectError(await ctx.http.api(`${API}?sort=rate`), 422, "invalid_request", "an unknown sort");
    expectError(await ctx.http.api(`${API}?limit=101`), 422, "invalid_request", "a limit over 100");
  });
}

/** The page lists each seeded recipe with links, shows – for an uncosted figure and never 0, credits AHledger and is indexed. */
export async function craftingPageShowsTheMatrix(ctx) {
  await withCrafting(async () => {
    const page = expectStatus(await ctx.http.page(`${CRAFTING}?limit=100&_=${unique()}`), 200, `GET ${CRAFTING}`);
    const html = page.text;
    const problems = [];
    for (const id of MINE) check(problems, html.includes(`href="/spells/${id}"`), `no link to /spells/${id}`);
    for (const id of [OUT_A, OUT_B, OUT_D]) check(problems, html.includes(`href="/items/${id}"`), `no link to /items/${id}`);
    check(problems, /class="credit"[^>]*>[^<]*<a href="https:\/\/[^"]+"[^>]*>AHledger<\/a>/.test(html), "no AHledger credit with its link");
    const row = (id) => new RegExp(`<tr[^>]*>(?:(?!</tr>).)*href="/spells/${id}"(?:(?!</tr>).)*</tr>`, "s").exec(html)?.[0] ?? "";
    const cells = (id) => [...row(id).matchAll(/<td[^>]*>(.*?)<\/td>/gs)].map((cell) => cell[1].replace(/<(?!span class="mut")[^>]+>/g, "").trim());
    for (const id of [R_NO_REAGENT_PRICE, R_NO_OUTPUT_PRICE, R_NO_REAGENTS]) {
      const columns = cells(id);
      check(problems, columns.length === 9 && columns.slice(5, 7).every((cell) => cell.includes("–")), `recipe ${id} profit and margin are ${columns.slice(5, 7)}, expected –`);
      check(problems, columns.length === 9 && columns[4].includes("–"), `recipe ${id} cost is ${columns[4]}, expected –`);
    }
    check(problems, /<svg class="sc-spark"/.test(row(R_PLAIN)), "the plain recipe has no 7 day line");
    check(problems, !/<svg/.test(row(R_NO_OUTPUT_PRICE)), "an output with no price has a line");
    check(problems, /<th[^>]*aria-sort="descending"[^>]*><a href="\/market\/crafting\?limit=100" aria-current="true">Profit ↓<\/a><\/th>/.test(html), "the Profit heading is not the sorted link");
    for (const [heading, sort] of [["Margin", "margin"], ["Sold a day", "volume"]]) {
      check(problems, html.includes(`<a href="/market/crafting?sort=${sort}&amp;limit=100">${heading}</a>`), `no ${heading} link that sorts by ${sort}`);
    }
    check(problems, html.includes(">Recipe</th>") && html.includes(">Makes</th>"), "the Recipe and Makes headings");
    check(problems, html.includes('<link rel="canonical" href="') && html.includes(`${CRAFTING}"`), "the canonical link");
    check(problems, !/noindex/.test(html), "the page is not indexed");
    check(problems, html.includes('href="/market/farming"'), "no link to the farming page");
    failWith(problems, `GET ${CRAFTING}`);

    const volume = expectStatus(await ctx.http.page(`${CRAFTING}?sort=volume&limit=100&_=${unique()}`), 200, `GET ${CRAFTING}?sort=volume`).text;
    check(problems, volume.indexOf(`href="/spells/${R_LOSS}"`) < volume.indexOf(`href="/spells/${R_PLAIN}"`), "sort=volume lists the recipe of 30 a day below the one of 2");
    failWith(problems, `GET ${CRAFTING} sorted`);
  });
}

/** Signed in, ?scope=mine lists only the recipes the account's characters crafted, as a private noindex page whose links keep the scope; a visitor's ?scope=mine is the public page. */
export async function craftingPageNarrowsToTheOwnRecipes(ctx) {
  await withCrafting(async () => {
    const jar = await signedIn(ctx);
    const route = `${CRAFTING}?scope=mine&limit=100&_=${unique()}`;
    const mine = await read(ctx, jar, route);
    const problems = [];
    for (const id of OWN_RECIPES) check(problems, mine.text.includes(`href="/spells/${id}"`), `${ECHO}'s recipe ${id} is not listed`);
    for (const id of MINE) check(problems, !mine.text.includes(`href="/spells/${id}"`), `the recipe ${id}, which no character crafted, is listed`);
    check(problems, mine.text.includes('<meta name="robots" content="noindex">') && !mine.text.includes('rel="canonical"'), "the page is not noindex without a canonical link");
    check(problems, mine.headers.get("cache-control") === PRIVATE_CACHE, `Cache-Control is ${JSON.stringify(mine.headers.get("cache-control"))}`);
    check(problems, mine.text.includes("Recipes my characters crafted") && mine.text.includes('href="/market/crafting?limit=100"'), "the All recipes and Recipes my characters crafted switch");
    check(problems, mine.text.includes('href="/market/crafting?scope=mine&amp;sort=margin&amp;limit=100"'), "the Margin heading does not keep scope=mine");
    check(problems, mine.plain.includes("your characters have crafted"), "the heading line does not say whose recipes");
    failWith(problems, `GET ${route}`);

    const all = await read(ctx, jar, `${CRAFTING}?limit=100&_=${unique()}`);
    check(problems, MINE.size === [...MINE].filter((id) => all.text.includes(`href="/spells/${id}"`)).length, "the signed in public page misses a seeded recipe");
    check(problems, all.text.includes('<link rel="canonical"') && !/noindex/.test(all.text) && all.text.includes("Recipes my characters crafted"), "the signed in public page is not indexed with the switch");
    check(problems, all.headers.get("cache-control") !== PRIVATE_CACHE, "the public page is sent private");

    const visitor = expectStatus(await ctx.http.page(`${CRAFTING}?scope=mine&limit=100&_=${unique()}`), 200, `GET ${CRAFTING}?scope=mine as a visitor`);
    check(problems, MINE.size === [...MINE].filter((id) => visitor.text.includes(`href="/spells/${id}"`)).length, "a visitor's scope=mine page misses a seeded recipe");
    check(problems, !/noindex/.test(visitor.text) && !visitor.text.includes("Recipes my characters crafted") && visitor.headers.get("cache-control") !== PRIVATE_CACHE, "a visitor's scope=mine page is not the public page");

    const home = await read(ctx, jar, "/account");
    check(problems, home.text.includes('href="/market/crafting?scope=mine"'), "the account home has no Your recipes link");
    failWith(problems, `GET ${CRAFTING} scopes`);
  });
}
