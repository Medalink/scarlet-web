import { sessionStart } from "./lines-kit.mjs";

/** Three Priests of the first install whose play makes the account's session bands: the cast of a run, a tie for main character, a run at the level cap with gold, a run too short for a rate. */
export const WALKER = "Band-Walker";
export const MATE = "Band-Mate";
export const GOLD = "Band-Gold";

const BASE = 1793000000;

export const ELWYNN = 1429;
const WALK = [[4200, 6500], [4600, 6300], [5000, 6000], [5400, 5800], [5800, 5400]];

export const WITH_NAMES = ["Birch-Vane", "Dune-Marsh", "Fern-Wick", "Cedar-Holt", "Elm-Roe"];
export const WITH_MORE = 1;

const join = (at, name) => [at * 1000, "GM", 1, name];
const leave = (at, name, seconds) => [at * 1000, "GM", 0, name, seconds];
const look = (at, name, { guild = 0, friend = 0, cls = "WARRIOR" } = {}) => [at * 1000, "GL", "m", name, "d", 0, 0, "", guild, friend, 30, cls, 1];

const WALKER_GROUP = [
  [2000, "GP", 1, 8],
  look(3, "Birch-Vane", { guild: 1, cls: "PALADIN" }),
  look(4, "Fern-Wick", { friend: 1, cls: "HUNTER" }),
  look(5, "Cedar-Holt", { cls: "MAGE" }),
  look(6, "Dune-Marsh", { cls: "ROGUE" }),
  look(7, "Elm-Roe", { cls: "SHAMAN" }),
  look(8, "Gale-Thorn", { cls: "WARLOCK" }),
  look(9, MATE, { cls: "PRIEST" }),
  join(5, MATE),
  join(10, "Cedar-Holt"),
  join(10, "Dune-Marsh"),
  join(10, "Elm-Roe"),
  join(20, "Birch-Vane"),
  join(100, "Fern-Wick"),
  leave(700, "Fern-Wick", 600),
  leave(1810, "Dune-Marsh", 1800),
  leave(1810, "Elm-Roe", 1800),
  join(3000, "Gale-Thorn"),
  leave(3200, "Gale-Thorn", 200),
];

const MATE_GROUP = [
  [2000, "GP", 1, 2],
  look(3, "Dune-Marsh", { friend: 1, cls: "ROGUE" }),
  join(100, "Dune-Marsh"),
  leave(400, "Dune-Marsh", 300),
];

const piece = ({ level, seconds, kills, xp = 0, ups = [], money = [], walk = false, group = [] }) => [
  ...sessionStart("PRIEST", "Human", level),
  ...group,
  ...(walk ? WALK.map(([x, y], n) => [(10 + n * 5) * 1000, "P", ELWYNN, x, y, 0]) : []),
  ...Array.from({ length: kills }, (_, n) => [20_000 + n * 10_000, "K", 990000 + n, 1]),
  ...(xp > 0 ? [[30_000, "X", xp, xp, 34_000, "k", ""]] : []),
  ...ups.map(([at, reached]) => [at * 1000, "L", reached]),
  ...money.map(([at, copper, balance]) => [at * 1000, "M", copper, "", balance]),
  [seconds * 1000, "ES"],
];

/**
 * Each piece is `{ character, start, seconds, ... }`. The first run is the Walker for an hour with the Mate inside its span for
 * twenty minutes; the second a tie of twenty minutes each, the Walker starting first; the third the Gold character at level 60
 * for half an hour (earned 10g, spent 2g 50s); the fourth the Walker for ten minutes; the fifth the Walker for forty minutes, the only one with a walked route in Elwynn Forest.
 * Every run starts more than five minutes after the end of the one before it.
 */
export const BAND_PIECES = [
  { character: WALKER, start: BASE, seconds: 3600, lines: piece({ level: 30, seconds: 3600, kills: 20, xp: 7200, ups: [[1800, 31]], group: WALKER_GROUP }) },
  { character: MATE, start: BASE + 1200, seconds: 1200, lines: piece({ level: 25, seconds: 1200, kills: 10, xp: 600, group: MATE_GROUP }) },
  { character: WALKER, start: BASE + 20_000, seconds: 1200, lines: piece({ level: 31, seconds: 1200, kills: 6, xp: 2400 }) },
  { character: MATE, start: BASE + 20_100, seconds: 1200, lines: piece({ level: 25, seconds: 1200, kills: 4, xp: 300 }) },
  { character: GOLD, start: BASE + 40_000, seconds: 1800, lines: piece({ level: 60, seconds: 1800, kills: 5, money: [[300, 60_000, 560_000], [900, 40_000, 600_000], [1500, -25_000, 575_000]] }) },
  { character: WALKER, start: BASE + 60_000, seconds: 600, lines: piece({ level: 31, seconds: 600, kills: 1 }) },
  { character: WALKER, start: BASE + 80_000, seconds: 2400, lines: piece({ level: 31, seconds: 2400, kills: 12, xp: 3000, walk: true }) },
];

export const BAND_SESSIONS = BAND_PIECES.map(({ character, start, lines }) => ({ character, session: start, lines }));

export const BAND_RUNS = {
  cast: BASE,
  tie: BASE + 20_000,
  gold: BASE + 40_000,
  short: BASE + 60_000,
  solo: BASE + 80_000,
};
