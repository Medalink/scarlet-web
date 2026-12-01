import { sessionStart } from "./lines-kit.mjs";
import { TREE_SPELL_NAMES, talentLines } from "./mage-tree.mjs";

/**
 * Three hardcore characters of one install (e2e/checks/hardcore.mjs): a Warrior that made it to level 60, a Mage that died at
 * level 31 with a recap of four hits and its position, and a Priest that died at level 31 to the world and is made private.
 * Each session opens with the `GR` line whose hardcore flag files it under Hardcore.
 */

export const SURVIVOR = "Stone-Survivor";
export const FALLEN = "Ember-Fallen";
export const HIDDEN = "Veil-Hidden";

export const KILLER = "Defias Pillager";
export const KILLER_NPC = 990501;
export const PLAYER_PSEUDONYM = "~7f3a7f3a7f";
export const SPELL_HIT = "Shadow Bolt";

const SHADOW_BOLT = 686;
const QUEST = 101;
const MINUTE = 60_000;

const hardcore = [500, "GR", 1, 1];

const kills = (count, from, to) => Array.from({ length: count }, (_, n) => [Math.round(from + ((to - from) * n) / count), "K", 990000 + n, 1]);

const hit = ({ at, spell = 0, amount, source, pos, hp, before, school = 1, kind = "", level = "", classification = "", hits = "", event = "", npc = "", environmental = 0, environmentalType = "" }) => [
  at,
  "DR",
  spell,
  amount,
  source,
  environmental,
  pos,
  -1,
  hp,
  600,
  before,
  school,
  kind,
  level,
  classification,
  "",
  "",
  hits,
  event,
  environmentalType,
  0,
  0,
  0,
  "",
  npc,
];

const SURVIVOR_LINES = [
  ...sessionStart("WARRIOR", "Human", 58, [hardcore]),
  [10 * MINUTE, "L", 59],
  [30 * MINUTE, "L", 60],
  [60 * MINUTE, "ES"],
];

const DEATH_AT = 40 * MINUTE;

const FALLEN_LINES = [
  ...sessionStart("MAGE", "Gnome", 30, [hardcore, [600, "SN", SHADOW_BOLT, SPELL_HIT], [610, "N", KILLER_NPC, KILLER]]),
  ...TREE_SPELL_NAMES.map(([id, name], at) => [700 + at, "SN", id, name]),
  ...talentLines({ held: [[2001, 1], [2002, 1], [2003, 1], [2208, 1]], spent: [4, 0, 13] }),
  ...kills(20, 30_000, 19 * MINUTE),
  [19 * MINUTE + 40_000, "C", SHADOW_BOLT, 1.5],
  [20 * MINUTE, "L", 31],
  [25 * MINUTE, "Q", 2, QUEST, 0, 0],
  [30 * MINUTE, "Q", 2, QUEST + 1, 0, 0],
  [DEATH_AT, "D"],
  [DEATH_AT + 100, "DL", 1429, 4500, 6000],
  hit({ at: DEATH_AT + 200, amount: 90, source: PLAYER_PSEUDONYM, pos: 4, hp: 410, before: 9.5, kind: "p" }),
  hit({ at: DEATH_AT + 210, spell: SHADOW_BOLT, amount: 150, source: "Defias Conjurer", pos: 3, hp: 260, before: 6.0, school: 32 }),
  hit({ at: DEATH_AT + 220, amount: 110, source: KILLER, pos: 2, hp: 150, before: 3.0 }),
  hit({ at: DEATH_AT + 230, amount: 140, source: KILLER, pos: 1, hp: 10, before: 0, kind: "c", level: 14, classification: "normal", hits: 4, event: "SWING_DAMAGE", npc: KILLER_NPC }),
  [45 * MINUTE, "ES"],
];

const HIDDEN_LINES = [
  ...sessionStart("PRIEST", "Human", 30, [hardcore]),
  [20 * MINUTE, "L", 31],
  [DEATH_AT, "D"],
  [DEATH_AT + 100, "DL", 1429, 4000, 5000],
  hit({ at: DEATH_AT + 200, amount: 700, source: "", pos: 1, hp: 0, before: 0, event: "ENVIRONMENTAL_DAMAGE", environmental: 1, environmentalType: "Falling" }),
  [45 * MINUTE, "ES"],
];

export const HARDCORE_SESSIONS = [
  { character: SURVIVOR, session: 1796020000, lines: SURVIVOR_LINES },
  { character: HIDDEN, session: 1796030000, lines: HIDDEN_LINES },
  { character: FALLEN, session: 1796040000, lines: FALLEN_LINES },
];
