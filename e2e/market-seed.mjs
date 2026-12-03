/**
 * Market prices for the checks that need them. The lane seeds none and its checks are HTTP-only, so a check that needs
 * a price on a past day writes `markets`, `market_price_days` and `items` rows through psql and removes them in
 * `finally`. The rows use item ids above 900000000 and market ids that start with `e2e.`, which no other check reads.
 *
 * psql comes from E2E_PSQL, a JSON array of the command that runs psql against the site's database (unaligned output):
 * on Windows `["<git>/bin/bash.exe", "<repo>/bin/psql", "-d", "<database>", "-At"]`. Without it the DB_ settings that
 * e2e/boot.mjs hands to its command are used. With neither, `Skip`.
 *
 * artisan comes from E2E_ARTISAN, a JSON array of the command that runs artisan against the same site (on Windows
 * `["<git>/bin/bash.exe", "<repo>/bin/artisan"]`), else `php artisan` with the DB_ settings. A check that reads a kept
 * answer built from the seeded rows (the market table) forgets it through `cache:forget`.
 */

import { execFileSync } from "node:child_process";
import path from "node:path";
import { Skip } from "./support.mjs";

export const MARKET_PREFIX = "e2e.";
const MARKETS = ["a", "b"].map((name) => `${MARKET_PREFIX}${name}`);
const FACTIONS = ["alliance", "horde"];

/** The UTC day `offset` days from today, `YYYY-MM-DD`; an absolute date passes through. */
export function utcDay(offset = 0) {
  if (typeof offset === "string") return offset;
  const day = new Date();
  day.setUTCHours(0, 0, 0, 0);
  day.setUTCDate(day.getUTCDate() + offset);
  return day.toISOString().slice(0, 10);
}

function command() {
  if (process.env.E2E_PSQL) return JSON.parse(process.env.E2E_PSQL);
  if (process.env.DB_HOST && process.env.DB_DATABASE) {
    return ["psql", "-h", process.env.DB_HOST, "-p", process.env.DB_PORT ?? "5432", "-U", process.env.DB_USERNAME ?? "postgres", "-d", process.env.DB_DATABASE, "-At"];
  }
  throw new Skip("no psql: set E2E_PSQL to the command that runs psql against the site's database");
}

export function runner() {
  const given = command();
  const env = { ...process.env, PGPASSWORD: process.env.DB_PASSWORD ?? process.env.PGPASSWORD ?? "" };
  return (statement) => execFileSync(given[0], [...given.slice(1), "-v", "ON_ERROR_STOP=1", "-c", statement], { encoding: "utf8", env, maxBuffer: 16 << 20 });
}

const REPO = path.resolve(import.meta.dirname, "..");

/** Run `php artisan <args>` (or E2E_ARTISAN's command) against the site under test. */
export function artisan(...args) {
  const given = process.env.E2E_ARTISAN ? JSON.parse(process.env.E2E_ARTISAN) : process.env.DB_HOST ? ["php", "artisan"] : null;
  if (given === null) throw new Skip("no artisan: set E2E_ARTISAN to the command that runs artisan against the site");
  return execFileSync(given[0], [...given.slice(1), ...args], { encoding: "utf8", env: process.env, cwd: REPO });
}

let held = Promise.resolve();

/**
 * Runs `body` while no other check holds the era market cells. The seeded `e2e.` markets and the auctions check's
 * markets share those cells and the lanes run side by side in one process, so one check at a time writes them.
 */
export async function holdingMarkets(body) {
  const before = held;
  let release = () => {};
  held = new Promise((resolve) => {
    release = resolve;
  });
  await before;
  try {
    return await body();
  } finally {
    release();
  }
}

let seeded = 0;
const number = (value) => (value === null || value === undefined ? "null" : String(Math.trunc(Number(value))));
const quoted = (value) => `'${String(value).replace(/[^0-9A-Za-z.\-]/g, "")}'`;

/**
 * Seed, run and clean up. `prices` is a list of `{ item, day, market, median, median7d }` where `day` is an offset
 * from today in days (negative for the past) or an absolute `YYYY-MM-DD` date, which does not move when the run crosses
 * 00:00 UTC; `market` is 0 or 1 and `median7d` and `sold` (units sold a day times ten)
 * may be null or left out. `items` is a list of
 * `{ item, sell, bind, quality }` rows of the item table, for the vendor and bind rules; an item with no row is worth its
 * market price alone.
 */
export function withMarketPrices(seed, body) {
  return holdingMarkets(() => seedAndRun(seed, body));
}

async function seedAndRun({ prices, items = [] }, body) {
  const run = runner();
  const itemIds = [...new Set([...prices.map((price) => price.item), ...items.map((item) => item.item)])];
  const clean = () => {
    run(`delete from market_price_days where market_id like '${MARKET_PREFIX}%'; delete from markets where id like '${MARKET_PREFIX}%'; delete from items where item_id > 900000000 and item_id in (${itemIds.map(number).join(",") || "0"});`);
  };
  clean();
  try {
    seeded += 1;
    const scan = `date_trunc('second', now()) + interval '${seeded} seconds'`;
    const markets = MARKETS.map((id, i) => `(${quoted(id)}, 'era', '${FACTIONS[i]}', 'us', ${quoted(id)}, true, true, ${scan})`).join(", ");
    const itemRows = items.map((item) => `(${number(item.item)}, ${number(item.sell)}, ${number(item.bind)}, ${number(item.quality)})`).join(", ");
    const priceRows = prices
      .map((price) => `(${quoted(utcDay(price.day))}, ${quoted(MARKETS[price.market])}, ${number(price.item)}, now(), ${number(price.median)}, ${number(price.median)}, ${number(price.median)}, ${number(price.median7d)}, 1, ${number(price.sold)})`)
      .join(", ");
    run(
      `insert into markets (id, ruleset, faction, region, label, enabled, pulled, scanned_at) values ${markets};` +
        (items.length === 0 ? "" : `insert into items (item_id, sell_price, bind_type, quality) values ${itemRows};`) +
        (prices.length === 0 ? "" : `insert into market_price_days (day, market_id, item_id, scanned_at, low, min_buyout, median, median_7d, quantity, sold_x10) values ${priceRows};`),
    );
    return await body();
  } finally {
    clean();
  }
}
