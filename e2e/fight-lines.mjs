import { nameLines, sessionStart, talentLines } from "./lines-kit.mjs";

/**
 * Three characters of the first install who log one boss fight together for the fight and player page checks
 * (checks/fights.mjs), each seeing a different set of players under different `p` numbers: Fight-Alpha with 26 trash fights
 * before it, so its player page runs to two pages, Fight-Bravo and Fight-Hidden, of which the last is made private by the
 * check. Mender-Ashgrove uploads nothing and is named by the logs of the first two, with gear, talents and stats.
 */
export const ALPHA = "Fight-Alpha";
export const BRAVO = "Fight-Bravo";
export const HIDDEN = "Fight-Hidden";
export const MENDER = "Mender-Ashgrove";

export const ENCOUNTER = 7001;
export const BOSS_NAME = "Test Boss Ten";
export const TRASH_FIGHTS = 26;
export const PAGE_SIZE = 25;
export const MENDER_ITEMS = ["Crimson Cowl", "Crimson Amulet", "Crimson Robe of Mending", "Hollow Charm", "Scarlet Greatstaff"];
export const MENDER_TALENTS = ["Test Strike", "Test Resolve"];
export const BOSS_SPELLS = { slam: "Boss Slam", lash: "Boss Lash" };

const INSTANCE = 189;
const INSTANCE_KEY = "4725-189-30001";
const BOSS_NPC = 6101;
const ADD_NPC = 6102;
const GUARD_NPC = 6103;
const ALPHA_SESSION = 1795700000;
const ENTER = 60;
const LEAVE = 960;
const BOSS_AT = ENTER * 1000 + 600_000;
const ELWYNN = 1429;

const CLEAVE = 910400001;
const BOLT = 910400002;
const FROST = 910400003;
const MEND = 910400004;
const WARD = 910400005;
const SMITE = 910400006;
const STAB = 910400007;
const PUMMEL = 910400010;
const CLEANSE = 910400011;
const SLAM = 910500001;
const LASH = 910500002;
const BOSS_CAST = 910500009;
const BOSS_CURSE = 910500010;
const BANNER = 910600001;
const ROT = 910600002;
const FORTITUDE = 910600003;
const STRIKE = 910300001;
const RESOLVE = 910300002;

const SPELL_NAMES = [
  [CLEAVE, "Test Cleave"], [BOLT, "Test Bolt"], [FROST, "Test Frost"], [MEND, "Test Mend"], [WARD, "Test Ward"], [SMITE, "Test Smite"],
  [STAB, "Test Stab"], [PUMMEL, "Test Pummel"], [CLEANSE, "Test Cleanse"], [SLAM, BOSS_SPELLS.slam], [LASH, BOSS_SPELLS.lash],
  [BOSS_CAST, "Boss Cast"], [BOSS_CURSE, "Boss Curse"], [BANNER, "Test Banner"], [ROT, "Test Rot"], [FORTITUDE, "Test Fortitude"],
  [STRIKE, MENDER_TALENTS[0]], [RESOLVE, MENDER_TALENTS[1]],
];

const ITEMS = {
  cowl: [910200001, MENDER_ITEMS[0]], amulet: [910200002, MENDER_ITEMS[1]], robe: [910200003, MENDER_ITEMS[2]], charm: [910200004, MENDER_ITEMS[3]],
  staff: [910200005, MENDER_ITEMS[4]], ruby: [910200021, "Ruby Facet"], helm: [910200011, "Scarlet Helm"], blade: [910200012, "Scarlet Blade"],
};
const ITEM_NAMES = Object.values(ITEMS);

const slot = (number, [item], enchant = "", gems = [], bonus = []) => `${number}:${item}:${enchant}:${gems.map(([id]) => id).join("+")}:${bonus.join("+")}`.replace(/:+$/, "");

const stats = (armor) => [310, 95, 280, 140, 60, 12, 8, 330, 45, 22, 18, 5, 260, 140, 0, 0, 7, 3, 0, 0, 0, armor].map((n) => (n === 0 ? "" : n)).join(",");

const PLAYERS = {
  alpha: {
    name: ALPHA, guid: "Player-4725-0A000001", cls: "WARRIOR", spec: 71, level: 37, active: 58.2, stats: stats(2210),
    gear: [slot(1, ITEMS.helm), slot(16, ITEMS.blade)].join(","), talents: "", auras: `${BANNER}`,
    spells: [["d", "", CLEAVE, 24000, 0, 30, 6, 0, 0], ["d", "", 0, 12000, 0, 40, 4, 3, 0], ["t", BOSS_NPC, SLAM, 8000, 0, 8, 0, 0, 0]],
    actions: [["i", PUMMEL, BOSS_CAST, 2]],
    auras_up: [["b", BANNER, 60.0, 1, ""], ["d", ROT, 20.5, 3, 3]],
  },
  bravo: {
    name: BRAVO, guid: "Player-4725-0A000002", cls: "MAGE", spec: 62, level: 37, active: 59.0, stats: stats(1500),
    gear: slot(1, ITEMS.helm), talents: "", auras: "",
    spells: [["d", "", BOLT, 31000, 0, 25, 8, 0, 0], ["d", "", FROST, 9000, 0, 6, 1, 0, 0], ["t", BOSS_NPC, SLAM, 3000, 0, 3, 0, 0, 0]],
    actions: [],
    auras_up: [],
  },
  mender: {
    name: MENDER, guid: "Player-4725-0A000003", cls: "PRIEST", spec: 257, level: 38, active: 55.0, stats: stats(1800),
    gear: [slot(1, ITEMS.cowl, 2543, [ITEMS.ruby], [4800]), slot(2, ITEMS.amulet), slot(5, ITEMS.robe, 1891), slot(13, ITEMS.charm), slot(16, ITEMS.staff, 2564)].join(","),
    talents: "5101:6101:1,5102:6102:2", auras: `${FORTITUDE},${BANNER}:2`,
    spells: [["h", "", MEND, 30000, 4000, 30, 5, 0, 0], ["a", "", WARD, 5000, 0, 5, 0, 0, 0], ["d", "", SMITE, 3000, 0, 4, 0, 0, 0], ["t", BOSS_NPC, SLAM, 2000, 0, 2, 0, 0, 0]],
    actions: [["x", CLEANSE, BOSS_CURSE, 3]],
    auras_up: [["b", FORTITUDE, 60.0, 1, ""]],
  },
  hidden: {
    name: HIDDEN, guid: "Player-4725-0A000004", cls: "ROGUE", spec: 259, level: 36, active: 50.0, stats: stats(1400),
    gear: slot(1, ITEMS.helm), talents: "", auras: "",
    spells: [["d", "", STAB, 18000, 0, 35, 5, 0, 0], ["t", BOSS_NPC, SLAM, 1000, 0, 1, 0, 0, 0]],
    actions: [],
    auras_up: [],
  },
};

export const FIGURES = { [ALPHA]: { damage: 36000, healing: 0 }, [BRAVO]: { damage: 40000, healing: 0 }, [HIDDEN]: { damage: 18000, healing: 0 }, [MENDER]: { damage: 3000, healing: 35000 } };

const empty = (value) => (value === 0 ? "" : value);

const bossFight = ({ roster, start, logger, no }) => {
  let n = 0;
  const at = (...line) => [start + ++n, ...line];
  const p = (key) => roster.indexOf(key) + 1;
  const dies = roster.includes("mender") ? [at("FD", no, p("mender"), 40.0, "", "", "", `${SLAM}:5000:1200:${BOSS_NPC},${LASH}:800::p${p("bravo")}`)] : [];
  return [
    [start, "FT", no, "e", ENCOUNTER, 1, 5, 1, "62.4", INSTANCE_KEY, 40, BOSS_NAME],
    ...roster.map((key, i) => at("FP", no, i + 1, PLAYERS[key].guid, PLAYERS[key].name, PLAYERS[key].cls, PLAYERS[key].spec, PLAYERS[key].level, PLAYERS[key].active, key === logger ? 1 : "")),
    ...roster.map((key, i) => at("FZ", no, i + 1, PLAYERS[key].stats, PLAYERS[key].talents, PLAYERS[key].gear, PLAYERS[key].auras)),
    ...roster.flatMap((key, i) => PLAYERS[key].spells.map(([kind, by, spell, amount, over, count, crits, misses, absorbed]) => at("FS", no, kind, i + 1, by, spell, amount, empty(over), count, empty(crits), empty(misses), empty(absorbed)))),
    at("FE", no, BOSS_NPC, 1, 1, 80000),
    at("FE", no, ADD_NPC, 3, 3, 5000),
    ...roster.flatMap((key, i) => PLAYERS[key].actions.map(([kind, spell, extra, count]) => at("FI", no, kind, i + 1, spell, extra, count))),
    ...dies,
    ...roster.flatMap((key, i) => PLAYERS[key].auras_up.map(([type, spell, seconds, applies, stacks]) => at("FA", no, i + 1, type, spell, seconds, applies, stacks))),
  ];
};

const trashFight = (index) => {
  const start = ENTER * 1000 + 10_000 + 20_000 * index;
  const no = index + 1;
  const guard = PLAYERS.alpha;
  return [
    [start, "FT", no, "t", "", "", "", "", "20.0", INSTANCE_KEY, 12, ""],
    [start + 1, "FP", no, 1, guard.guid, guard.name, guard.cls, "", guard.level, 18.0, 1],
    [start + 2, "FS", no, "d", 1, "", CLEAVE, 4000 + index * 10, "", 5, "", "", ""],
    [start + 3, "FE", no, GUARD_NPC, 2, 2, 4000 + index * 10],
  ];
};

const session = ({ cls, level, fights, extra = [] }) => [
  ...sessionStart(cls, "Human", level, [
    ...nameLines({ spells: SPELL_NAMES, items: ITEM_NAMES }),
    [200, "N", BOSS_NPC, BOSS_NAME], [201, "N", ADD_NPC, "Test Add"], [202, "N", GUARD_NPC, "Test Guard"],
    ...extra,
  ]),
  [ENTER * 1000, "Z", "", INSTANCE, "party", 1, "Scarlet Monastery", "Armory"],
  ...fights,
  [LEAVE * 1000, "Z", ELWYNN, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
  [(LEAVE + 10) * 1000, "ES"],
];

const talents = talentLines({
  tree: 9100,
  classId: 1,
  hash: "9f3e2b1a",
  spec: "Arms",
  tabs: [[161, "Arms"], [163, "Fury"], [164, "Protection"]],
  nodes: [
    { node: 5101, spell: STRIKE, ranks: 1, held: 1, tab: 161 },
    { node: 5102, spell: RESOLVE, ranks: 2, held: 2, tab: 161 },
  ],
  spent: [3, 0, 0],
});

export const FIGHT_SESSIONS = [
  {
    character: ALPHA,
    session: ALPHA_SESSION,
    lines: session({
      cls: "WARRIOR",
      level: 37,
      extra: talents,
      fights: [
        ...Array.from({ length: TRASH_FIGHTS }, (_, index) => trashFight(index)).flat(),
        ...bossFight({ roster: ["alpha", "bravo", "mender", "hidden"], start: BOSS_AT, logger: "alpha", no: TRASH_FIGHTS + 1 }),
        [BOSS_AT + 62_000, "B", ENCOUNTER, BOSS_NAME],
      ],
    }),
  },
  {
    character: BRAVO,
    session: ALPHA_SESSION + 20,
    lines: session({ cls: "MAGE", level: 37, fights: bossFight({ roster: ["bravo", "alpha", "mender"], start: BOSS_AT + 3000 - 20_000, logger: "bravo", no: 1 }) }),
  },
  {
    character: HIDDEN,
    session: ALPHA_SESSION + 40,
    lines: session({ cls: "ROGUE", level: 36, fights: bossFight({ roster: ["hidden", "alpha"], start: BOSS_AT + 2000 - 40_000, logger: "hidden", no: 1 }) }),
  },
];

export const ALPHA_BOSS_AT = ALPHA_SESSION + BOSS_AT / 1000;
export const ALPHA_RUN_AT = ALPHA_SESSION + ENTER;
