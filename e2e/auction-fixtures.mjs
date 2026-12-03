/**
 * The bodies the auction checks need from the local stand-ins (e2e/bnet-stub.mjs): Blizzard's auction index, house
 * bodies and commodities, and AHledger's market list and price tables. Item ids are above 900000000, which no other
 * check reads. e2e/bnet-drift.mjs compares the Blizzard shapes with the real API.
 */

export const MAPPED_HOUSE = 9100001;
export const UNMAPPED_HOUSE = 9100002;
export const HORDE_HOUSE = 9100003;
export const LEDGER_ONLY_ITEM = 900000601;
export const STACKED_ITEM = 900000701;
export const SINGLE_ITEM = 900000702;
export const COMMODITY_ITEM = 900000703;
export const UNMAPPED_ITEM = 900000799;

const link = { self: { href: "https://stub.invalid/self" } };

export const HOUSE_NAMES = { [MAPPED_HOUSE]: "Alliance Auction House", [UNMAPPED_HOUSE]: "Alliance Auction House", [HORDE_HOUSE]: "Horde Auction House" };

const listing = (id, item, quantity, buyout) => ({ id, item: { id: item }, buyout, quantity });

const LISTINGS = {
  [MAPPED_HOUSE]: [listing(1, STACKED_ITEM, 1, 5000), listing(2, STACKED_ITEM, 3, 9000), listing(3, SINGLE_ITEM, 1, 12000)],
  [UNMAPPED_HOUSE]: [listing(1, UNMAPPED_ITEM, 1, 777)],
  [HORDE_HOUSE]: [listing(1, STACKED_ITEM, 2, 8000)],
};

const COMMODITIES = {
  [MAPPED_HOUSE]: [
    { id: 11, item: { id: COMMODITY_ITEM }, quantity: 10, unit_price: 400 },
    { id: 12, item: { id: COMMODITY_ITEM }, quantity: 30, unit_price: 600 },
  ],
  [UNMAPPED_HOUSE]: [],
  [HORDE_HOUSE]: [],
};

export function auctionIndex() {
  return { _links: link, auctions: Object.entries(HOUSE_NAMES).map(([id, name]) => ({ key: link.self, id: Number(id), name })) };
}

export function auctionHouse(id) {
  if (!(id in HOUSE_NAMES)) return null;
  return { _links: link, auctions: LISTINGS[id], id, name: HOUSE_NAMES[id], commodities: { href: "https://stub.invalid/commodities" }, ruleset: { href: "https://stub.invalid/ruleset" } };
}

export function auctionCommodities(id) {
  if (!(id in HOUSE_NAMES)) return null;
  return { _links: link, auctions: COMMODITIES[id] };
}

/** What the mapped house lists, after its book folds it: item, lowest unit price, median unit price, units for sale. */
export const MAPPED_BOOK = [
  [STACKED_ITEM, 3000, 3000, 4],
  [SINGLE_ITEM, 12000, 12000, 1],
  [COMMODITY_ITEM, 400, 600, 40],
];

export const LEDGER_MARKETS = ["alliance", "horde"].map((faction) => ({ id: `forever.era.${faction}.us`, game: "forever", ruleset: "era", faction, region: "us", label: `Era ${faction} US` }));

const LEDGER_ROWS = [
  [LEDGER_ONLY_ITEM, 7000, 6000, 12, 7000, 7000, 6000, 8000, 50],
  [STACKED_ITEM, 20000, 15000, 12, 20000, 20000, 15000, 25000, 50],
];

export function ledgerMarkets() {
  return { markets: LEDGER_MARKETS };
}

export function ledgerTable(id, scan) {
  const rows = id === LEDGER_MARKETS[0].id ? LEDGER_ROWS : LEDGER_ROWS.slice(0, 1);
  return [`AHL1|${id.replaceAll(".", "/")}|${scan}|${rows.length}`, ...rows.map((row) => row.join(":"))].join("\n");
}
