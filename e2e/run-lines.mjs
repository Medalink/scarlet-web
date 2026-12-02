import { sessionStart } from "./lines-kit.mjs";

/**
 * Five Warriors of the first install who run dungeons for the run page checks (checks/run-page.mjs): three in one
 * dungeon with one run token, of which the last is made private by the check, and two in another dungeon who share
 * no token and whose boss kills fall within seconds of each other, and one more who joins the token's run in that dungeon forty-nine minutes after the first and kills only its last boss, and two in a third dungeon whose tokens differ although their boss
 * kills fall within seconds of each other. The three of the first dungeon receive loot and
 * see the same rolls, the winners named by pseudonyms that their social lines explain.
 */
export const ALPHA = "Run-Alpha";
export const BRAVO = "Run-Bravo";
export const HIDDEN = "Run-Hidden";
export const LATE = "Run-Late";
export const CEDAR = "Run-Cedar";
export const DELTA = "Run-Delta";
export const ECHO = "Run-Echo";
export const FOXTROT = "Run-Foxtrot";
export const GOLF = "Run-Golf";

export const TOKEN = "k4q7w2m5ab";

export const ARMORY = 189;
export const DEADMINES = 36;
export const STOCKADE = 34;
export const GNOMEREGAN = 90;
export const BOSSES = {
  [ARMORY]: [[1001, "Test Boss One"], [1002, "Test Boss Two"], [1003, "Test Boss Three"]],
  [DEADMINES]: [[2001, "Test Boss Four"], [2002, "Test Boss Five"]],
  [STOCKADE]: [[4001, "Test Boss Six"], [4002, "Test Boss Seven"]],
  [GNOMEREGAN]: [[6001, "Test Boss Eight"], [6002, "Test Boss Nine"]],
};
export const NAMES = { [ARMORY]: ["Scarlet Monastery", "Armory"], [DEADMINES]: ["The Deadmines", "Gilnid's Cave"], [STOCKADE]: ["Stormwind Stockade", "The Stockade"], [GNOMEREGAN]: ["Gnomeregan", "The Clockwerk Run"] };

const ELWYNN = 1429;
const FIRST = 1795800000;
const SECOND = 1795900000;
const THIRD = 1795980000;
const FOURTH = 1796060000;

export const KILLER = "Scarlet Defender";

export const SIGNET = [910100001, "Monastery Signet"];
export const SCRAP = [910100002, "Crimson Scrap"];
export const TRINKET = [910100003, "Hollow Trinket"];
export const SWORD = [910100011, "Monastery Greatsword"];
export const ROBE = [910100012, "Crimson Robe"];
export const GAUNTLETS = [910100013, "Scarlet Gauntlets"];
export const WORN = [910100014, "Worn Charm"];
export const SIGNET_COPPER = 31400;
export const STRANGER = "~zzzzzzzzzz";

/**
 * Kill places as [seconds after entering, creature, x, y, z] in tenths of a yard (z is 0 when left out, and none when it is null). The Armory's are
 * on its plan; the Clockwerk Run's three creatures die at one spot of Gnomeregan three levels apart, which the dungeon
 * page and the run page keep apart (docs/DESIGN.md, Maps, Kill places on plans): Grubbis twice at -150 yards high on
 * Level 1, Electrocutioner 6000 at -200 on Level 2 and a creature that is no boss at -250 on Level 3. Four more, with
 * no z, as the app writes them from the combat log, lie where the plans draw floor (the masks of e2e/maps/dungeons):
 * Test Boss Ten on Level 2 only, Clockwerk Sentry on Level 1 only, Clockwerk Welder (at -150, which Level 1 cuts under,
 * but where only Level 3 has floor) on Level 3, and Clockwerk Tinker where no plan has floor, so on all three frames.
 */
export const ARMORY_BOSS = [3002, "Herod"];
export const GRUBBIS = [5001, "Grubbis"];
export const ELECTROCUTIONER = [5002, "Electrocutioner 6000"];
export const GUARD = [5003, "Clockwerk Guard"];
export const TEST_BOSS_TEN = [5004, "Test Boss Ten"];
export const SENTRY = [5005, "Clockwerk Sentry"];
export const WELDER = [5006, "Clockwerk Welder"];
export const TINKER = [5007, "Clockwerk Tinker"];
const ALPHA_PLACES = [[100, 3001, 17000, -3000], [150, 3001, 17005, -2996], [300, ARMORY_BOSS[0], 17050, -2900], [650, 3003, 17200, -4000]];
const GOLF_PLACES = [[100, GRUBBIS[0], -6000, 3000, -1500], [150, GRUBBIS[0], -6000, 3000, -1510], [200, ELECTROCUTIONER[0], -6000, 3000, -2000], [300, GUARD[0], -6000, 3000, -2500],
  [400, TEST_BOSS_TEN[0], -6000, 5667, null], [450, SENTRY[0], -6000, 9167, null], [500, WELDER[0], -6000, 1667, -1500], [550, TINKER[0], -6000, 4167, null]];

const THEM = [
  {
    character: ALPHA, session: FIRST, level: 37, instance: ARMORY, enter: 60, leave: 2460, kills: [600, 1200, 2100], deaths: [[720, KILLER]], places: ALPHA_PLACES, names: [ARMORY_BOSS], token: TOKEN,
    loot: [[620, SIGNET, 1]], rolls: [[640, ALPHA, SWORD, 1, 88], [650, STRANGER, ROBE, 2, 51], [660, "~pbpbpbpbpb", GAUNTLETS, 2, 64], [670, "~phphphphph", WORN, 1, 72]],
    pseudonyms: [["~pbpbpbpbpb", BRAVO], ["~phphphphph", HIDDEN]],
  },
  {
    character: BRAVO, session: FIRST + 20, level: 37, instance: ARMORY, enter: 60, leave: 1860, kills: [480, 900, 1680], deaths: [], token: TOKEN,
    loot: [[500, SCRAP, 3]], rolls: [[641, "~papapapapa", SWORD, 1, 88], [651, "~zqzqzqzqzq", ROBE, 2, 51], [661, BRAVO, GAUNTLETS, 2, 64]],
    pseudonyms: [["~papapapapa", ALPHA]],
  },
  {
    character: HIDDEN, session: FIRST + 40, level: 36, instance: ARMORY, enter: 60, leave: 3060, kills: [700, 800, 2500], deaths: [[100, null]], token: TOKEN,
    loot: [[720, TRINKET, 1]], rolls: [[671, HIDDEN, WORN, 1, 72]],
  },
  { character: LATE, session: FIRST + 3000, level: 36, instance: ARMORY, enter: 60, leave: 660, kills: [[300, 2]], deaths: [], token: TOKEN },
  { character: CEDAR, session: SECOND, level: 22, instance: DEADMINES, enter: 60, leave: 1260, kills: [300, 900], deaths: [], token: null },
  { character: DELTA, session: SECOND + 10, level: 22, instance: DEADMINES, enter: 60, leave: 1310, kills: [298, 898], deaths: [], token: null },
  { character: ECHO, session: THIRD, level: 30, instance: STOCKADE, enter: 60, leave: 1260, kills: [300, 900], deaths: [], token: "m3n5p7q2rs" },
  { character: FOXTROT, session: THIRD + 10, level: 30, instance: STOCKADE, enter: 60, leave: 1310, kills: [298, 898], deaths: [], token: "t2u3v4w5xy" },
  { character: GOLF, session: FOURTH, level: 28, instance: GNOMEREGAN, enter: 60, leave: 1260, kills: [300, 900], deaths: [], places: GOLF_PLACES, names: [GRUBBIS, ELECTROCUTIONER, GUARD, TEST_BOSS_TEN, SENTRY, WELDER, TINKER], token: null },
];

const lines = ({ level, instance, enter, leave, kills, deaths, places = [], names = [], token, loot = [], rolls = [], pseudonyms = [] }) => {
  const [zone, sub] = NAMES[instance];
  return [
    ...sessionStart("WARRIOR", "Human", level),
    [enter * 1000, "Z", "", instance, "party", 1, zone, sub],
    ...(token === null ? [] : [[(enter + 5) * 1000, "RJ", token, instance, "s"]]),
    ...kills.map((kill, n) => {
      const [after, boss] = Array.isArray(kill) ? kill : [kill, n];
      return [(enter + after) * 1000, "B", ...BOSSES[instance][boss]];
    }),
    ...names.map(([id, name], at) => [10 + at, "N", id, name]),
    ...places.map(([after, npc, x, y, z = 0]) => [(enter + after) * 1000, "KP", npc, instance, x, y, ...(z === null ? [] : [z])]),
    ...deaths.flatMap(([after, killer]) => [
      [(enter + after) * 1000, "D"],
      ...(killer === null ? [] : [[(enter + after) * 1000, "DR", 100, 500, killer, 0, 1, 20, 0, 800, 0.5, 1, "c", 37, "", "", "", 1, "", "", 0, 0, 0, "", 0]]),
    ]),
    ...loot.flatMap(([after, [id, name], quantity]) => [[100 + id % 100, "IN", id, name], [(enter + after) * 1000, "O", id, quantity]]),
    ...rolls.flatMap(([after, who, [id, name], kind, number]) => [[200 + id % 100, "IN", id, name], [(enter + after) * 1000, "LD", "w", who, id, kind, number]]),
    ...pseudonyms.map(([pseudonym, name]) => [1, "pn", pseudonym, name]),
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
