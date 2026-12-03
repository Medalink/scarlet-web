/**
 * Market prices from two sources against local stand-ins for both (e2e/bnet-stub.mjs serves Blizzard's auction houses and
 * AHledger's price tables). The era cells use rulesets no real market has, so the site's own markets are left alone; the
 * check snapshots the flags of every other market first and puts them back, and removes every row it made.
 *
 * AHledger's import runs as the command does, then one Blizzard house is mapped to the era alliance cell and read
 * hourly until it has been warm for 7 of 8 days. Each step reads back the markets, the prices and /items/{id}.
 */

import { CLIENT_ID, CLIENT_SECRET } from "../bnet-stub.mjs";
import * as fx from "../auction-fixtures.mjs";
import { holdingMarkets, runner } from "../market-seed.mjs";
import { expectStatus } from "../support.mjs";
import { artisanWith, expect, expectEqual, startStub } from "./bnet.mjs";

const ALLIANCE_LEDGER = "forever.era.alliance.us";
const HORDE_LEDGER = "forever.era.horde.us";
const DECOY_LEDGER = "forever.era.decoy.us";
const BNET = "bnet.era.alliance.us";
const HORDE_BNET = "bnet.era.horde.us";
const ITEMS = [fx.LEDGER_ONLY_ITEM, fx.STACKED_ITEM, fx.SINGLE_ITEM, fx.COMMODITY_ITEM, fx.UNMAPPED_ITEM];
const HOUSES = [fx.MAPPED_HOUSE, fx.UNMAPPED_HOUSE, fx.HORDE_HOUSE];
const PARKED_REGION = "zz";
const app = (...parts) => `app(implode(chr(92), [${["App", ...parts].map((part) => `'${part}'`).join(", ")}]))`;
const CELL = app("Actions", "Prices", "PullAuctionCell");
const SETTLE = app("Actions", "Prices", "SettleMarkets");
const DISCOVER = app("Actions", "Battlenet", "DiscoverAuctionHouses");
const REBUILD = app("Actions", "Earnings", "BuildInstallMarket");
const DAY_VALUES = app("Actions", "Earnings", "ItemDayValues");
const FIRST_DAYS = app("Actions", "Earnings", "FirstMarketDays");
const RECORD_START = app("Actions", "Earnings", "MarketRecordStart");
const OLD_LEDGER_DAYS = 20;
const AHLEDGER_LINK = /href="https:\/\/ahledger\.com\/items\//;
const LEDGER_LABEL = "Era alliance US";
const BLIZZARD_LABEL = `${LEDGER_LABEL} (Blizzard)`;
const LEDGER_ROW = /Era alliance US(?! \(Blizzard\))/;
const INDEX = "markets_one_active_per_cell";
const SCAN_STEP_SECONDS = 120;

export function blizzardPricesServeACellOnlyWhenFreshAndWarm(ctx) {
  return holdingMarkets(() => servesACell(ctx));
}

async function servesACell(ctx) {
  const run = runner();
  const q = (statement) => run(statement).trim();
  const stub = await startStub();
  const settings = {
    BATTLENET_CLIENT_ID: CLIENT_ID,
    BATTLENET_CLIENT_SECRET: CLIENT_SECRET,
    SCARLET_BATTLENET_API_URL: stub.origin,
    SCARLET_BATTLENET_OAUTH_URL: `${stub.origin}/token`,
    SCARLET_BATTLENET_REGION: "us",
    SCARLET_AHLEDGER_URL: stub.origin,
    SCARLET_AHLEDGER_REGIONS: "us",
  };
  const artisan = (...args) => artisanWith(settings, ...args);
  const php = (code) => artisanWith(settings, "tinker", `--execute=${code}`).trim();
  const pull = () => php(`$status = ${CELL}->handle('era', 'alliance', 'us'); ${SETTLE}->handle(); echo $status;`);
  const named = (...names) => `implode(chr(92), ['${names.join("', '")}'])`;
  const countedPull = () =>
    php(
      `$n = [0, 0, 0]; Event::listen(${named("Illuminate", "Queue", "Events", "JobProcessing")}, function ($e) use (&$n) { $name = $e->job->resolveName(); $n[0] += str_ends_with($name, 'PullBattlenetAuctions') ? 1 : 0; $n[1] += str_ends_with($name, 'SettleBattlenetAuctions') ? 1 : 0; }); Event::listen(${named("Illuminate", "Cache", "Events", "KeyWritten")}, function ($e) use (&$n) { $n[2] += $e->key === ${REBUILD}::KEY ? 1 : 0; }); Artisan::call('auctions:pull', ['--now' => true]); echo implode(',', $n);`,
    );
  const rebuild = () => php(`${REBUILD}->handle();`);
  const state = (id) => q(`select enabled || ',' || pulled || ',' || source from markets where id = '${id}'`);
  const enabled = () => q("select string_agg(id, ' ' order by id) from markets where enabled and id like '%.era.%'");
  const row = (market, item, columns) => q(`select ${columns} from market_price_days where market_id = '${market}' and item_id = ${item} order by day desc limit 1`);
  const requests = (tail) => stub.requests().filter((entry) => entry.path.endsWith(tail));
  const commodities = () => requests(`/auctions/${fx.MAPPED_HOUSE}/commodities`).length;
  const page = async (item) => expectStatus(await ctx.http.page(`/items/${item}?_=${Date.now()}`), 200, `GET /items/${item}`).text;

  const kept = q("select id || '|' || enabled || '|' || pulled from markets where id not like '%.era.%'").split(/\r?\n/).filter(Boolean).map((line) => line.split("|"));
  const clean = () => {
    run(
      `update bnet_auction_houses set region = 'us' where region = '${PARKED_REGION}'; delete from market_price_days where market_id like '%.era.%'; delete from bnet_market_days where market_id like '%.era.%'; delete from markets where id like '%.era.%'; delete from bnet_auction_houses where house_id in (${HOUSES.join(", ")}); delete from items where item_id in (${ITEMS.join(", ")});`,
    );
    if (kept.length === 0) return;
    const values = kept.map(([id, on, pulled]) => `('${id}', ${on === "true"}, ${pulled === "true"})`).join(", ");
    run(`update markets m set enabled = v.enabled, pulled = v.pulled from (values ${values}) as v(id, enabled, pulled) where m.id = v.id and (m.enabled, m.pulled) is distinct from (v.enabled, v.pulled)`);
  };
  const priorDays = (from, to, market = BNET) =>
    run(
      `insert into bnet_market_days (market_id, day) select '${market}', (now() at time zone 'utc')::date - g from generate_series(${from}, ${to}) g; insert into market_price_days (day, market_id, item_id, scanned_at, low, min_buyout, median, median_7d, median_30d, quantity) select (now() at time zone 'utc')::date - g, '${market}', ${fx.STACKED_ITEM}, now() - make_interval(days => g), 3000 + 100 * g, 3000 + 100 * g, 3000 + 100 * g, 3000 + 100 * g, 3000 + 100 * g, 4 from generate_series(${from}, ${to}) g`,
    );

  clean();
  try {
    artisanWith({}, "cache:forget", "battlenet:pause");
    run(`insert into items (item_id, sell_price, bind_type, quality) values ${ITEMS.map((id) => `(${id}, 0, 0, 1)`).join(", ")}`);

    const imported = artisan("prices:pull");
    expect(imported.includes(`${ALLIANCE_LEDGER}: stored`) && imported.includes(`${HORDE_LEDGER}: stored`), `the import stores both era tables, saw ${imported.trim()}`);
    expectEqual(row(ALLIANCE_LEDGER, fx.LEDGER_ONLY_ITEM, "median || ',' || min_buyout || ',' || quantity || ',' || median_7d || ',' || sold_x10"), "7000,6000,12,7000,50", "AHledger's row is stored as it was before, with the units sold a day");
    expectEqual(state(ALLIANCE_LEDGER), "true,true,ahledger", "an imported market is AHledger's, pulled and read");
    expectEqual(enabled(), `${ALLIANCE_LEDGER} ${HORDE_LEDGER}`, "each era cell reads its AHledger market");
    expect(artisan("prices:pull").includes(`${ALLIANCE_LEDGER}: unchanged`), "a table that did not change answers 304 and is left alone");
    run(
      `update markets set faction = 'neutral' where id = '${HORDE_LEDGER}'; insert into markets (id, ruleset, faction, region, label, source, enabled, pulled) values ('${DECOY_LEDGER}', 'era', 'horde', 'us', 'Decoy', 'ahledger', true, false)`,
    );
    artisan("prices:pull");
    expectEqual(q(`select faction from markets where id = '${HORDE_LEDGER}'`), "horde", "AHledger's list moves a market back to its cell even where another market is enabled");
    expectEqual(enabled(), `${ALLIANCE_LEDGER} ${HORDE_LEDGER}`, "the moved market, not the one that was enabled there, reads the cell once the import settles");
    const first = await page(fx.STACKED_ITEM);
    expect(first.includes(LEDGER_LABEL) && AHLEDGER_LINK.test(first) && !first.includes("Blizzard"), "before Blizzard prices exist the item page shows AHledger's row, its link and no Blizzard");

    run(
      `insert into market_price_days (day, market_id, item_id, scanned_at, low, min_buyout, median, median_7d, median_30d, quantity) values ((now() at time zone 'utc')::date - ${OLD_LEDGER_DAYS}, '${ALLIANCE_LEDGER}', ${fx.STACKED_ITEM}, now() - interval '${OLD_LEDGER_DAYS} days', 21000, 21000, 21000, 21000, 21000, 5)`,
    );
    const oldDay = q(`select ((now() at time zone 'utc')::date - ${OLD_LEDGER_DAYS})::text`);
    const midDay = q("select ((now() at time zone 'utc')::date - 3)::text");
    const dayValues = () => JSON.parse(php(`echo json_encode(${DAY_VALUES}->handle([[${fx.STACKED_ITEM}, '${oldDay}'], [${fx.STACKED_ITEM}, '${midDay}']]));`));
    const firstDay = () => php(`echo ${FIRST_DAYS}->handle([${fx.STACKED_ITEM}])[${fx.STACKED_ITEM}];`);
    const recordStart = () => php(`echo ${RECORD_START}->handle();`);
    const startBefore = recordStart();
    expectEqual(firstDay(), oldDay, "before any Blizzard price the item's first price on record is AHledger's old row");
    expect(startBefore <= oldDay, `the record starts on or before AHledger's old row, saw ${startBefore}`);
    expectEqual(dayValues()[fx.STACKED_ITEM]?.[oldDay]?.copper, 21000, "AHledger values the old day");

    run(`update bnet_auction_houses set region = '${PARKED_REGION}' where region = 'us' and house_id not in (${HOUSES.join(", ")})`);
    const filed = php(`echo ${DISCOVER}->handle();`);
    expectEqual(filed, HOUSES.length, "the index files its three houses");
    expectEqual(q(`select string_agg(faction || ':' || coalesce(ruleset, 'none'), ',' order by house_id) from bnet_auction_houses where house_id in (${HOUSES.join(", ")})`), "alliance:none,alliance:none,horde:none", "a house takes its faction from its name and has no ruleset until it is mapped");
    const houseReads = (house) => requests(`/auctions/${house}`).length;
    artisan("auctions:map-houses", "--now");
    expectEqual(q(`select count(*) from bnet_auction_houses where house_id in (${HOUSES.join(", ")}) and ruleset is not null`), 0, "houses whose listings match no AHledger cell stay unmapped");
    expectEqual(q(`select count(*) from bnet_auction_houses where house_id in (${HOUSES.join(", ")}) and match_failed_at is not null`), HOUSES.length, "each house that was read and matched no cell records the failed try");
    const failedReads = HOUSES.map(houseReads);
    expect(failedReads.every((reads) => reads > 0), `every house was read once to be matched, saw ${failedReads}`);
    artisan("auctions:map-houses", "--now");
    expectEqual(HOUSES.map(houseReads).join(","), failedReads.join(","), "a house that failed to match is not read again within 24 hours");
    run(`update bnet_auction_houses set match_failed_at = now() - interval '25 hours' where house_id = ${fx.UNMAPPED_HOUSE}`);
    artisan("auctions:map-houses", "--now");
    expectEqual(HOUSES.map(houseReads).join(","), HOUSES.map((house, i) => failedReads[i] + (house === fx.UNMAPPED_HOUSE ? 1 : 0)).join(","), "a house whose failed try is over 24 hours old is read again, the others are not");
    expectEqual(pull(), "", "a cell with no mapped house is not pulled");
    expectEqual(q("select count(*) from markets where id like 'bnet.era.%'"), 0, "an unmapped house makes no market");

    run(`update bnet_auction_houses set ruleset = 'era', mapped_by = 'manual', mapped_at = now() where house_id = ${fx.MAPPED_HOUSE}`);
    run(`insert into markets (id, ruleset, faction, region, label, source, enabled, pulled) values ('${BNET}', 'era', 'alliance', 'us', '${BLIZZARD_LABEL}', 'battlenet', false, true)`);
    priorDays(1, 5);
    const fingerprinted = commodities();
    expectEqual(pull(), "stored", "a mapped house is read and stored");
    expectEqual(commodities(), fingerprinted + 1, "the house's commodities are read with it");
    expectEqual(
      q(`select string_agg(item_id || ':' || low || ':' || median || ':' || quantity || ':' || coalesce(sold_x10::text, 'none'), ' ' order by item_id) from market_price_days where market_id = '${BNET}' and day = (now() at time zone 'utc')::date`),
      fx.MAPPED_BOOK.map(([item, low, median, units]) => `${item}:${low}:${median}:${units}:none`).join(" "),
      "a house stores each item's lowest and median unit price and its units for sale, stacks priced per unit and commodities by their unit price, with no units sold",
    );
    expectEqual(row(BNET, fx.STACKED_ITEM, "median_7d"), 3100, "a scan leaves the 7 day median to the nightly roll");
    expectEqual(q(`select count(*) from market_price_days where item_id = ${fx.UNMAPPED_ITEM}`), 0, "an unmapped house writes no prices");
    expectEqual(state(BNET), "false,true,battlenet", "6 days of rows are not warm enough: the Blizzard market is pulled and not read");
    expectEqual(enabled(), `${ALLIANCE_LEDGER} ${HORDE_LEDGER}`, "the cell still reads AHledger");

    const stored = commodities();
    expectEqual(pull(), "unchanged", "a house that has not changed answers 304");
    const conditional = requests(`/auctions/${fx.MAPPED_HOUSE}`).at(-1);
    expect(Boolean(conditional.headers["if-modified-since"]) && commodities() === stored, "the second read asks with If-Modified-Since and stops before the commodities");

    priorDays(6, 6);
    expectEqual(pull(), "unchanged", "a 304 still lets the cell choose");
    expectEqual(state(BNET), "true,true,battlenet", "a fresh Blizzard market with 7 of the last 8 days is read");
    expectEqual(state(ALLIANCE_LEDGER), "false,true,ahledger", "the AHledger market of that cell is no longer read and stays pulled");
    expectEqual(enabled(), `${BNET} ${HORDE_LEDGER}`, "each cell reads one source");
    const switched = dayValues()[fx.STACKED_ITEM] ?? {};
    expectEqual(switched[oldDay]?.copper, 21000, "a cell that switched to Blizzard still values a day before Blizzard's from AHledger's rows");
    expectEqual(switched[midDay]?.copper, 3300, "a day Blizzard has is valued from Blizzard's rows alone, not mixed with AHledger's");
    expectEqual(firstDay(), oldDay, "the item's first price on record does not move when the cell switches");
    expectEqual(recordStart(), startBefore, "the market record start does not move when a cell switches to Blizzard");
    const blizzard = await page(fx.STACKED_ITEM);
    expect(blizzard.includes(BLIZZARD_LABEL) && !LEDGER_ROW.test(blizzard) && !AHLEDGER_LINK.test(blizzard) && /rows are read from Blizzard/.test(blizzard) && !/rows come from the auction house scans/.test(blizzard), "the item page shows the Blizzard row alone: no AHledger row, link or credit for that price");
    const ledgerCell = await page(fx.LEDGER_ONLY_ITEM);
    expect(!ledgerCell.includes(BLIZZARD_LABEL) && /rows come from the auction house scans/.test(ledgerCell) && !/rows are read from Blizzard/.test(ledgerCell), "an item only AHledger's other cell prices keeps AHledger's credit and no Blizzard note");

    stub.setLedgerScan(Math.floor(Date.now() / 1000) + SCAN_STEP_SECONDS);
    expect(artisan("prices:pull").includes(`${ALLIANCE_LEDGER}: stored`), "AHledger's fallback market keeps importing while Blizzard serves the cell");
    expectEqual(enabled(), `${BNET} ${HORDE_LEDGER}`, "a newer AHledger scan does not take the cell back");

    expect(Number(artisan("auctions:roll").match(/(\d+) rows/)?.[1]) > 0, "the nightly roll sets rows");
    expectEqual(row(BNET, fx.STACKED_ITEM, "median_7d || ',' || median_30d"), "3300,3300", "the roll sets the 7 and 30 day medians from the market's own daily medians");

    run(`update markets set scanned_at = now() - interval '7 hours' where id = '${BNET}'`);
    expectEqual(pull(), "unchanged", "a stale market is judged on a 304 too");
    expectEqual(enabled(), `${ALLIANCE_LEDGER} ${HORDE_LEDGER}`, "a Blizzard market scanned 7 hours ago is stale and its cell goes back to AHledger");
    const back = await page(fx.STACKED_ITEM);
    expect(back.includes(LEDGER_LABEL) && AHLEDGER_LINK.test(back) && !back.includes("Blizzard"), "the item page shows AHledger's row again");

    let refused = "";
    try {
      run(`update markets set enabled = true where id = '${BNET}'`);
    } catch (error) {
      refused = `${error.message} ${error.stderr ?? ""}`;
    }
    expect(refused !== "" && (refused.includes(INDEX) || refused.includes("duplicate key")), `a second read market in a cell is refused by the ${INDEX} index, saw ${JSON.stringify(refused.slice(0, 200))}`);
    expectEqual(enabled(), `${ALLIANCE_LEDGER} ${HORDE_LEDGER}`, "the refused update changed nothing");

    run(`update bnet_auction_houses set ruleset = 'era', mapped_by = 'manual', mapped_at = now() where house_id = ${fx.HORDE_HOUSE}`);
    run(`insert into markets (id, ruleset, faction, region, label, source, enabled, pulled) values ('${HORDE_BNET}', 'era', 'horde', 'us', 'Blizzard era horde', 'battlenet', false, true)`);
    priorDays(1, 6, HORDE_BNET);
    stub.setAuctionStamp(Math.floor(Date.now() / 1000) + 2 * SCAN_STEP_SECONDS);
    expectEqual(countedPull(), "2,1,1", "two cells that store in one pull end in one settle run and one build of the market table");
    expectEqual(enabled(), `${BNET} ${HORDE_BNET}`, "the one settle run gave each cell its Blizzard market");
    expectEqual(countedPull(), "2,1,0", "a pull that stores nothing still settles once and builds nothing");
  } finally {
    try {
      clean();
      rebuild();
      artisanWith({}, "cache:forget", "battlenet:pause");
      artisanWith({}, "cache:forget", "battlenet:token");
    } finally {
      stub.close();
    }
  }
}
