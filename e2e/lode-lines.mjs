const ELWYNN = 1429;
const WESTFALL = 1436;
const MINING = 186;
const HERBALISM = 182;
const LEATHERWORKING = 165;
const MINING_CAST = 2575;
const HERB_CAST = 2366;
const ORE_VEIN = 1731;
const HERB_NODE = 1617;
const VENDOR = 78;

const EMBER_ORE = 90101;
const FROST_ORE = 90102;
const SLATE_PEBBLE = 90103;
const DAWNLEAF = 90111;
const MOSSROOT = 90112;
const EMBER_THREAD = 90121;
const STITCHED_POUCH = 90131;
const POUCH_PLAIN = 90141;
const POUCH_THREADED = 90142;

/** [id, name, quality, sell price in copper]; Slate Pebble and Ember Thread have no price, and no market lists any of them. */
const ITEMS = [
  [EMBER_ORE, "Ember Ore", 1, 90],
  [FROST_ORE, "Frost Ore", 2, 250],
  [SLATE_PEBBLE, "Slate Pebble", 0, 0],
  [DAWNLEAF, "Dawnleaf", 1, 60],
  [MOSSROOT, "Mossroot", 1, 150],
  [EMBER_THREAD, "Ember Thread", 1, 0],
  [STITCHED_POUCH, "Stitched Pouch", 1, 400],
];

/** [map, x, y, attempts, seconds between attempts, item, units of it from each attempt] */
const MINING_PLACES = [
  [ELWYNN, 4200, 4100, 24, 20, EMBER_ORE, 1],
  [ELWYNN, 4600, 5200, 15, 30, FROST_ORE, 1],
  [ELWYNN, 5000, 4700, 30, 12, EMBER_ORE, 2],
  [ELWYNN, 3600, 5900, 40, 25, EMBER_ORE, 1],
  [WESTFALL, 5500, 4800, 12, 31, FROST_ORE, 1],
  [WESTFALL, 5300, 5100, 20, 21, EMBER_ORE, 1],
  [WESTFALL, 5800, 4900, 10, 35, SLATE_PEBBLE, 1],
  [ELWYNN, 4900, 3900, 17, 21, EMBER_ORE, 1],
  [ELWYNN, 3900, 4400, 8, 20, EMBER_ORE, 1],
  [WESTFALL, 5600, 5300, 6, 25, FROST_ORE, 1],
  [ELWYNN, 5400, 5600, 22, 18, EMBER_ORE, 1],
  [WESTFALL, 5200, 4600, 14, 28, EMBER_ORE, 2],
];

const HERB_PLACES = [
  [ELWYNN, 4100, 5600, 20, 20, DAWNLEAF, 1],
  [ELWYNN, 4500, 3800, 14, 25, MOSSROOT, 1],
  [WESTFALL, 5450, 5200, 10, 20, DAWNLEAF, 1],
  [ELWYNN, 5100, 5100, 24, 15, DAWNLEAF, 2],
];

const TRAVEL_MS = 15_000;

function run(spell, node, start, places) {
  const lines = [];
  let at = start;
  for (const [map, x, y, attempts, step, item, units] of places) {
    at += TRAVEL_MS;
    for (let n = 0; n < attempts; n++) {
      lines.push([at, "P", map, x + (n % 3), y + (n % 2), 0], [at + 500, "C", spell, 3.0], [at + 1100, "LO", "g", node, 1, `${item}x${units}`, 0]);
      at += step * 1000;
    }
  }
  return { lines, end: at };
}

const mining = run(MINING_CAST, ORE_VEIN, 60_000, MINING_PLACES);
const herbs = run(HERB_CAST, HERB_NODE, mining.end + 120_000, HERB_PLACES);

const craftAt = herbs.end + 120_000;
const craft = (item, recipe) => ["CR", item, 1, 0, 0, recipe, "", "", "", "", "", "", 0];

/**
 * One session of a miner and herbalist who works twelve mining places and four herb places in Elwynn Forest and Westfall,
 * each for about five minutes or less, so the places rank differently by gold per hour, total gold and time spent and
 * three of them are too short to have a rate, then makes Stitched Pouches: two from a recipe whose reagent has a value and
 * one from a recipe whose reagent has none, and shares `economy` with one vendor list so its sales rows are built.
 */
export const LODE_LINES = [
  [0, "S", "1.15.8", "WARRIOR", "Human", 3, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 300, 1400, 120, 60],
  [1000, "Z", ELWYNN, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
  ...ITEMS.flatMap(([id, name, quality, sellPrice]) => [
    [100, "IN", id, name],
    [110, "II", id, 7, 0, "", 1, 1, sellPrice, 0, 20],
    [111, "IQ", id, quality],
  ]),
  [120, "SN", POUCH_PLAIN, "Stitched Pouch"],
  [120, "SN", POUCH_THREADED, "Threaded Pouch"],
  [130, "RQ", POUCH_PLAIN, STITCHED_POUCH, 1, 1, `${EMBER_ORE}:2`, 0, 1],
  [131, "RQ", POUCH_THREADED, STITCHED_POUCH, 1, 1, `${EMBER_THREAD}:1`, 0, 1],
  [500, "SL", MINING, 40, 75, 0, "s"],
  [520, "SL", HERBALISM, 35, 75, 0, "s"],
  [540, "SL", LEATHERWORKING, 20, 75, 0, "s"],
  [900, "VS", VENDOR, 3, `${EMBER_ORE}:90:5:-1:`],
  ...mining.lines,
  ...herbs.lines,
  [craftAt, "TS", 1, LEATHERWORKING, "Leatherworking", 20, 75, 0, ""],
  [craftAt + 1000, "CB", POUCH_PLAIN],
  [craftAt + 4000, ...craft(STITCHED_POUCH, POUCH_PLAIN)],
  [craftAt + 6000, "CB", POUCH_PLAIN],
  [craftAt + 9000, ...craft(STITCHED_POUCH, POUCH_PLAIN)],
  [craftAt + 11000, "CB", POUCH_THREADED],
  [craftAt + 14000, ...craft(STITCHED_POUCH, POUCH_THREADED)],
  [craftAt + 15000, "CS", 0],
  [craftAt + 16000, "TS", 0],
  [craftAt + 20000, "ES"],
];
