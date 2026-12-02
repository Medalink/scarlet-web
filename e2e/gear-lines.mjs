import { sessionStart } from "./lines-kit.mjs";

const END = 1_800_000;
const LOGIN = 6000;

const ITEMS = [
  [91001, "Sentinel Greathelm", 4, 60, 40, 5000, 1],
  [91011, "Sentinel Crown", 4, 64, 40, 5600, 1],
  [91002, "Ashen Pendant", 2, 55, 40, 1250, 2],
  [91003, "Dusty Mantle", 0, 40, 30, 90, 0],
  [91005, "Wanderer's Tunic", 1, 45, 30, 400, 2],
  [91006, "Cinder Belt", 3, 58, 40, 3100, 1],
  [91015, "Cloak of Dust", 3, 50, 35, 800, 2],
  [91016, "Emberfang", 5, 62, 40, 98000, 1],
  [91021, "Bastion Helm", 3, 50, 40, 2000, 1],
  [91022, "Bastion Visor", 3, 52, 40, 2400, 1],
  [91023, "Marsh Gloves", 2, 44, 35, 700, 2],
  [91031, "Lantern Hood", 1, 30, 20, 300, 0],
  [91032, "Rope Belt", 1, 32, 20, 350, 0],
];

const GEMS = [
  [91101, "Azure Sapphire"],
  [91102, "Ruby Shard"],
];

const HEAD_TIP = "Sentinel Greathelm | Binds when picked up | Head | Plate | 120 Armor | +24 Strength | +12 Stamina | Azure Sapphire";
const CHEST_TIP = "Wanderer's Tunic | Binds when equipped | Chest | Cloth | 24 Armor | +4 All Stats";
const MAIN_TIP = "Emberfang | Binds when picked up | One-Hand | Sword | 84 - 157 Damage | Speed 2.60 | +20 Agility";

const names = (ids) => [
  ...ids.map(([id, name], at) => [100 + at, "IN", id, name]),
  ...ids.map(([id, , , level, required, price, bind], at) => [200 + at * 2, "II", id, 4, 0, "", level, required, price, bind, 1]),
  ...ids.map(([id, , quality], at) => [201 + at * 2, "IQ", id, quality]),
];

const nameLines = (wanted) => names(ITEMS.filter(([id]) => wanted.includes(id)));

const gems = GEMS.map(([id, name], at) => [150 + at, "IN", id, name]);

const stat = (at, reason, key, value) => [LOGIN + at, "SC", reason, key, value];

const FIRST_STATS = [
  ...[["str", 100], ["agi", 80], ["sta", 150], ["int", 20], ["spi", 25], ["armor", 1204], ["hp", 2400], ["mp", 1800], ["ap", 200], ["rap", 150], ["sp", 120], ["heal", 140]].map(([key, value], at) => stat(100 + at, "s", key, value)),
  ...[["crit", 5.25], ["rcrit", 4.5], ["scrit", 7.8], ["hit", 1.5], ["shit", 3], ["haste", 0], ["rhaste", 0], ["shaste", 0], ["dodge", 4.12], ["parry", 5], ["block", 6.5]].map(([key, value], at) => stat(120 + at, "s", key, value)),
  ...[["exp", 3], ["swing", 2.6], ["regen", 14.2], ["rholy", 0], ["rfire", 10], ["rnature", 0], ["rfrost", 5], ["rshadow", 25], ["rarcane", 0], ["ilvl", 53]].map(([key, value], at) => stat(140 + at, "s", key, value)),
  stat(160, "g", "str", 130),
  stat(161, "a", "ap", 260),
  stat(162, "s", "bogus", 99),
];

const SECOND_STATS = [stat(30, "g", "sta", 160), stat(40, "l", "str", 140), stat(50, "t", "armor", 1300), stat(60, "a", "crit", 5.5)];

const FIRST = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...gems,
  ...nameLines([91001, 91002, 91003, 91005, 91006, 91015, 91016]),
  [LOGIN, "G", 1, 91001, 0, "", 0, 2544, "91101"],
  [LOGIN + 5, "EN", 1, 91001, 2544, "91101", "", ""],
  [LOGIN + 10, "GT", 1, 91001, HEAD_TIP],
  [LOGIN + 20, "G", 2, 91002, 0, "", 0, 0, ""],
  [LOGIN + 30, "G", 3, 91003, 0, "", 0, "", ""],
  [LOGIN + 40, "G", 5, 91005, 0, "", 0, 0, ""],
  [LOGIN + 50, "G", 6, 91006, 0, "", 0, 0, "91101,91102"],
  [LOGIN + 60, "G", 15, 91015, 0, "", 0],
  [LOGIN + 70, "G", 16, 91016, 0, "", 0, 3225, ""],
  [LOGIN + 75, "GT", 16, 91016, MAIN_TIP],
  [LOGIN + 80, "G", 17, 0, 0, "", 0, "", ""],
  ...FIRST_STATS,
  [END, "ES"],
];

const SECOND = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...nameLines([91011, 91002, 91005]),
  [LOGIN, "G", 1, 91011, 0, "", 0],
  [LOGIN + 10, "G", 2, 91002, 0, "", 0],
  [LOGIN + 20, "EN", 5, 91005, 1891, "", 0, ""],
  [LOGIN + 25, "GT", 5, 91005, CHEST_TIP],
  ...SECOND_STATS,
  [END, "ES"],
];

const PLAIN = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...nameLines([91003]),
  [LOGIN, "G", 3, 91003, 0, "", 0, "", ""],
  [END, "ES"],
];

const BARE = [...sessionStart("WARRIOR", "Human", 25), [END, "ES"]];

export const GLOVES_TIP = "Marsh Gloves | Binds when equipped | Hands | Cloth | 12 Armor | +3 Agility";

const ENCHANTED_HELM = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...nameLines([91021, 91022, 91023]),
  [LOGIN, "G", 1, 91021, 0, "", 0, 2544, ""],
  [LOGIN + 100, "GT", 10, 91023, GLOVES_TIP],
  [LOGIN + 600, "EN", 10, 91023, 1887, "", 0, ""],
  [END, "ES"],
];

const OTHER_HELM = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...nameLines([91022]),
  [LOGIN, "G", 1, 91022, 0, "", 0],
  [END, "ES"],
];

const HELM_AGAIN = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...nameLines([91021]),
  [LOGIN, "G", 1, 91021, 0, "", 0],
  [END, "ES"],
];

const OUT_OF_RANGE = [
  ...sessionStart("WARRIOR", "Human", 25),
  ...gems,
  ...nameLines([91031, 91032]),
  [LOGIN, "G", 1, 91031, 0, "", 0, 0, ""],
  [LOGIN + 10, "G", 8, 4000000000, 0, "", 0, 0, ""],
  [LOGIN + 20, "G", 7, 91031, 0, "", 0, 5000000000, ""],
  [LOGIN + 30, "G", 6, 91032, 0, "", 0, 0, "91101,91102,91101,91102,91101,4000000000,0,-3"],
  [END, "ES"],
];

export const GEAR_SESSIONS = [
  { session: 1796100000, lines: FIRST },
  { session: 1796200000, lines: SECOND },
];

export const BARE_SESSIONS = [{ session: 1795980000, lines: BARE }];

export const PLAIN_SESSIONS = [{ session: 1795990000, lines: PLAIN }];

export const ORDER_SESSIONS = [
  { session: 1795965000, lines: ENCHANTED_HELM },
  { session: 1795975000, lines: OTHER_HELM },
  { session: 1795985000, lines: HELM_AGAIN },
];

export const RANGE_SESSIONS = [{ session: 1795995000, lines: OUT_OF_RANGE }];
