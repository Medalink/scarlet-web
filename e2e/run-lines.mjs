import { sessionStart } from "./lines-kit.mjs";

/**
 * Five Warriors of the first install who run dungeons for the run page check (checks/run-page.mjs): three in one
 * dungeon with one run token, of which the last is made private by the check, and two in another dungeon who share
 * no token and whose boss kills fall within seconds of each other.
 */
export const ALPHA = "Run-Alpha";
export const BRAVO = "Run-Bravo";
export const HIDDEN = "Run-Hidden";
export const CEDAR = "Run-Cedar";
export const DELTA = "Run-Delta";

export const TOKEN = "k4q7w2m5ab";

export const ARMORY = 189;
export const DEADMINES = 36;
export const BOSSES = {
  [ARMORY]: [[1001, "Test Boss One"], [1002, "Test Boss Two"], [1003, "Test Boss Three"]],
  [DEADMINES]: [[2001, "Test Boss Four"], [2002, "Test Boss Five"]],
};
export const NAMES = { [ARMORY]: ["Scarlet Monastery", "Armory"], [DEADMINES]: ["The Deadmines", "Gilnid's Cave"] };

const ELWYNN = 1429;
const FIRST = 1795800000;
const SECOND = 1795900000;

export const KILLER = "Scarlet Defender";

const ALPHA_PLACES = [[100, 3001, 159000, 158000], [150, 3001, 159050, 158040], [300, 3002, 159500, 159000], [650, 3003, 160200, 157000]];

const THEM = [
  { character: ALPHA, session: FIRST, level: 37, instance: ARMORY, enter: 60, leave: 2460, kills: [600, 1200, 2100], deaths: [[720, KILLER]], places: ALPHA_PLACES, token: TOKEN },
  { character: BRAVO, session: FIRST + 20, level: 37, instance: ARMORY, enter: 60, leave: 1860, kills: [480, 900, 1680], deaths: [], token: TOKEN },
  { character: HIDDEN, session: FIRST + 40, level: 36, instance: ARMORY, enter: 60, leave: 3060, kills: [700, 1300, 2500], deaths: [[100, null]], token: TOKEN },
  { character: CEDAR, session: SECOND, level: 22, instance: DEADMINES, enter: 60, leave: 1260, kills: [300, 900], deaths: [], token: null },
  { character: DELTA, session: SECOND + 10, level: 22, instance: DEADMINES, enter: 60, leave: 1310, kills: [298, 898], deaths: [], token: null },
];

const lines = ({ level, instance, enter, leave, kills, deaths, places = [], token }) => {
  const [zone, sub] = NAMES[instance];
  return [
    ...sessionStart("WARRIOR", "Human", level),
    [enter * 1000, "Z", "", instance, "party", 1, zone, sub],
    ...(token === null ? [] : [[(enter + 5) * 1000, "RJ", token, instance, "s"]]),
    ...kills.map((after, at) => [(enter + after) * 1000, "B", ...BOSSES[instance][at]]),
    ...places.map(([after, npc, x, y]) => [(enter + after) * 1000, "KP", npc, instance, x, y, 0]),
    ...deaths.flatMap(([after, killer]) => [
      [(enter + after) * 1000, "D"],
      ...(killer === null ? [] : [[(enter + after) * 1000, "DR", 100, 500, killer, 0, 1, 20, 0, 800, 0.5, 1, "c", 37, "", "", "", 1, "", "", 0, 0, 0, "", 0]]),
    ]),
    [leave * 1000, "Z", ELWYNN, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
    [(leave + 10) * 1000, "ES"],
  ];
};

export const RUN_SESSIONS = THEM.map((one) => ({ character: one.character, session: one.session, lines: lines(one) }));

export const entryOf = (character) => {
  const one = THEM.find((row) => row.character === character);
  return one.session + one.enter;
};
export const pageOf = (character) => `/c/${character}/runs/${entryOf(character)}`;
