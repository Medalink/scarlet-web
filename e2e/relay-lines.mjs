import { sessionStart } from "./lines-kit.mjs";

/** A Priest of the first install whose play is four pieces: three within five minutes of each other, which the app shows as one run, and a fourth two hours later. */
export const RELAY = "Relay-Runner";

const FIRST = 1794500000;

const piece = ({ level, seconds, kills, xp, ups = [] }) => [
  ...sessionStart("PRIEST", "Human", level),
  ...Array.from({ length: kills }, (_, n) => [20_000 + n * 10_000, "K", 990000 + n, 1]),
  [30_000, "X", xp, xp, 34_000, "k", ""],
  ...ups.map(([at, reached]) => [at * 1000, "L", reached]),
  [seconds * 1000, "ES"],
];

/** Each piece starts after the end of the one before it: 15 seconds, 30 seconds and two hours later. */
export const RELAY_PIECES = [
  { start: FIRST, played: 600, lines: piece({ level: 20, seconds: 600, kills: 10, xp: 100 }) },
  { start: FIRST + 615, played: 300, lines: piece({ level: 20, seconds: 300, kills: 5, xp: 200, ups: [[200, 21]] }) },
  { start: FIRST + 945, played: 600, lines: piece({ level: 21, seconds: 600, kills: 8, xp: 300, ups: [[300, 22]] }) },
  { start: FIRST + 8745, played: 300, lines: piece({ level: 22, seconds: 300, kills: 4, xp: 400 }) },
];

export const RELAY_SESSIONS = RELAY_PIECES.map(({ start, lines }) => ({ session: start, lines }));
