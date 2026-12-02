import { InstallClient } from "../client.mjs";
import { GEAR_SESSIONS, GLOVES_TIP, ORDER_SESSIONS } from "../gear-lines.mjs";
import { BARE, GEAR, ORDER, PLAIN, RANGE, expectStatus, loadFixture } from "../support.mjs";
import { upload } from "./goals.mjs";
import { textOf } from "./professions.mjs";

const LABEL = "scarlet-web e2e gear install";
const [OLDER, NEWER] = GEAR_SESSIONS.map(({ session }) => session);

const LEFT = [1, 2, 3, 15, 5, 4, 19, 9];
const RIGHT = [10, 6, 7, 8, 11, 12, 13, 14];
const WEAPONS = [16, 17, 18];
const LABELS = { 1: "Head", 2: "Neck", 3: "Shoulder", 4: "Shirt", 5: "Chest", 6: "Waist", 7: "Legs", 8: "Feet", 9: "Wrist", 10: "Hands", 11: "Finger", 12: "Finger", 13: "Trinket", 14: "Trinket", 15: "Back", 16: "Main hand", 17: "Off hand", 18: "Ranged", 19: "Tabard" };

const lines = (...texts) => texts.map((text) => [text, text.startsWith("+")]);

const AFTER_OLDER = {
  1: { q: "q4", name: "Sentinel Greathelm", sub: "Enchanted · Azure Sapphire", tip: lines("Sentinel Greathelm", "Binds when picked up", "Head", "Plate", "120 Armor", "+24 Strength", "+12 Stamina", "Azure Sapphire") },
  2: { q: "q2", name: "Ashen Pendant", sub: null, built: ["Ashen Pendant", "Binds when equipped", "Requires Level 40", "Item Level 55"] },
  3: { q: "q0", name: "Dusty Mantle", sub: null, built: ["Dusty Mantle", "Item Level 40"] },
  5: { q: "q1", name: "Wanderer's Tunic", sub: null, built: ["Wanderer's Tunic", "Binds when equipped", "Item Level 45"] },
  6: { q: "q3", name: "Cinder Belt", sub: "Azure Sapphire · Ruby Shard", built: ["Cinder Belt", "Binds when picked up", "Item Level 58"], notes: ["Azure Sapphire", "Ruby Shard"] },
  15: { q: "q3", name: "Cloak of Dust", sub: null, built: ["Cloak of Dust", "Binds when equipped", "Item Level 50"] },
  16: { q: "q5", name: "Emberfang", sub: "Enchanted", tip: lines("Emberfang", "Binds when picked up", "One-Hand", "Sword", "84 - 157 Damage", "Speed 2.60", "+20 Agility") },
};

const AFTER_NEWER = {
  ...AFTER_OLDER,
  1: { q: "q4", name: "Sentinel Crown", sub: null, built: ["Sentinel Crown", "Binds when picked up", "Requires Level 40", "Item Level 64"] },
  5: { q: "q1", name: "Wanderer's Tunic", sub: "Enchanted", tip: lines("Wanderer's Tunic", "Binds when equipped", "Chest", "Cloth", "24 Armor", "+4 All Stats") },
};

const entities = (text) => text.replace(/&#0?39;|&#x27;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&amp;/g, "&");

function gearOf(html) {
  const start = html.indexOf('id="gear"');
  if (start < 0) return null;
  const next = html.indexOf("<section", html.indexOf('class="gear-wpn', start));
  return html.slice(start, next < 0 ? html.length : next);
}

function statsOf(section) {
  const groups = [...section.matchAll(/<section>\s*<h4>([^<]*)<\/h4>\s*<dl>([\s\S]*?)<\/dl>/g)];
  return groups.map(([, title, body]) => [title, [...body.matchAll(/<dt>([^<]*)<\/dt>\s*<dd>([^<]*)<\/dd>/g)].map(([, label, value]) => [label, value])]);
}

const FIRST_STATS = [
  ["Base", [["Strength", "130"], ["Agility", "80"], ["Stamina", "150"], ["Intellect", "20"], ["Spirit", "25"], ["Armor", "1,204"], ["Health", "2,400"], ["Power", "1,800"], ["Item level", "53"]]],
  ["Melee", [["Attack power", "260"], ["Crit chance", "5.25%"], ["Hit chance", "1.50%"], ["Haste", "0.00%"], ["Expertise", "3"], ["Swing time", "2.60"]]],
  ["Ranged", [["Attack power", "150"], ["Crit chance", "4.50%"], ["Haste", "0.00%"]]],
  ["Spell", [["Spell power", "120"], ["Healing power", "140"], ["Crit chance", "7.80%"], ["Hit chance", "3.00%"], ["Haste", "0.00%"], ["Mana regeneration", "14.20"]]],
  ["Defenses", [["Dodge chance", "4.12%"], ["Parry chance", "5.00%"], ["Block chance", "6.50%"]]],
  ["Resistances", [["Holy", "0"], ["Fire", "10"], ["Nature", "0"], ["Frost", "5"], ["Shadow", "25"], ["Arcane", "0"]]],
];

const BOTH_STATS = [
  ["Base", [["Strength", "140"], ["Agility", "80"], ["Stamina", "160"], ["Intellect", "20"], ["Spirit", "25"], ["Armor", "1,300"], ["Health", "2,400"], ["Power", "1,800"], ["Item level", "53"]]],
  ["Melee", FIRST_STATS[1][1].map(([label, value]) => (label === "Crit chance" ? [label, "5.50%"] : [label, value]))],
  ...FIRST_STATS.slice(2),
];

const NEWER_ALONE_STATS = [
  ["Base", [["Strength", "140"], ["Stamina", "160"], ["Armor", "1,300"]]],
  ["Melee", [["Crit chance", "5.50%"]]],
];

function tileOf(chunk) {
  const item = chunk.split("</li>")[0];
  const grab = (pattern) => pattern.exec(item)?.[1];
  const classes = grab(/^class="([^"]*)"/) ?? "";
  return {
    slot: Number(grab(/data-slot="(\d+)"/)),
    classes: classes.split(/\s+/),
    name: entities(grab(/class="gear-name"[^>]*>([^<]*)</) ?? ""),
    sub: grab(/<span class="gear-sub">([^<]*)</) ?? null,
    aria: entities(grab(/aria-label="([^"]*)"/) ?? ""),
    tip: [...item.matchAll(/<p(?: class="([^"]*)")?>([^<]*)<\/p>/g)].map(([, cls, text]) => [entities(text), (cls ?? "").split(/\s+/).includes("ench")]),
  };
}

function columnsOf(section) {
  const chunks = section.split('<ul class="').slice(1);
  const column = (marker) => (chunks.find((chunk) => chunk.startsWith(marker)) ?? "").split("<li ").slice(1).map(tileOf);
  const mid = section.slice(section.indexOf('<div class="gear-mid">'), section.indexOf("</div>", section.indexOf('<div class="gear-mid">')));
  return { left: column("gear-col left"), right: column("gear-col right"), weapons: column("gear-wpn"), mid: textOf(mid) };
}

function problemsOf(tile, want) {
  if (want === undefined) {
    const label = LABELS[tile.slot];
    const empty = tile.classes.includes("empty") && tile.name === label && tile.aria === `${label}, empty` && tile.tip.length === 0 && tile.sub === null;
    return empty ? [] : [`slot ${tile.slot} should be the empty tile of ${label}, saw ${JSON.stringify(tile)}`];
  }
  const found = [];
  if (!tile.classes.includes(want.q) || tile.classes.includes("empty")) found.push(`slot ${tile.slot} should carry ${want.q}, saw ${tile.classes.join(" ")}`);
  if (tile.name !== want.name) found.push(`slot ${tile.slot} should be named ${want.name}, saw ${tile.name}`);
  if (tile.aria !== `${LABELS[tile.slot]}: ${want.name}`) found.push(`slot ${tile.slot} should be labelled "${LABELS[tile.slot]}: ${want.name}", saw "${tile.aria}"`);
  if (tile.sub !== want.sub) found.push(`slot ${tile.slot} should show the line ${JSON.stringify(want.sub)}, saw ${JSON.stringify(tile.sub)}`);
  if (want.tip && JSON.stringify(tile.tip) !== JSON.stringify(want.tip)) found.push(`slot ${tile.slot} should show the stored tooltip ${JSON.stringify(want.tip)}, saw ${JSON.stringify(tile.tip)}`);
  const texts = tile.tip.map(([text]) => text);
  for (const text of want.built ?? []) if (!texts.includes(text)) found.push(`slot ${tile.slot} should show the built tooltip line ${JSON.stringify(text)}, saw ${JSON.stringify(texts)}`);
  if (want.built && !texts.at(-1)?.startsWith("Sell Price: ")) found.push(`slot ${tile.slot} should end its built tooltip with a sell price, saw ${JSON.stringify(texts)}`);
  for (const text of want.notes ?? []) if (!tile.tip.some(([line, note]) => line === text && note)) found.push(`slot ${tile.slot} should mark ${JSON.stringify(text)} as an enchant or gem line`);
  return found;
}

function expectGear(section, want, what, stats) {
  if (section === null) throw new Error(`/c/${GEAR} ${what}: no Gear section`);
  const { left, right, weapons, mid } = columnsOf(section);
  const problems = [];
  for (const [name, tiles, slots] of [["left", left, LEFT], ["right", right, RIGHT], ["weapons", weapons, WEAPONS]]) {
    const seen = tiles.map((tile) => tile.slot);
    if (JSON.stringify(seen) !== JSON.stringify(slots)) problems.push(`the ${name} column should hold slots ${slots.join(",")}, saw ${seen.join(",")}`);
    for (const tile of tiles) problems.push(...problemsOf(tile, want[tile.slot]));
  }
  for (const phrase of [GEAR.replace("-", " "), "Human", "Warrior"]) if (!mid.toLowerCase().includes(phrase.toLowerCase())) problems.push(`the centre should say ${phrase}, saw ${mid}`);
  for (const phrase of ["Items worn", "Average item level"]) if (mid.includes(phrase)) problems.push(`the centre should not say ${phrase}, saw ${mid}`);
  const seen = statsOf(section);
  if (JSON.stringify(seen) !== JSON.stringify(stats)) problems.push(`the centre should show the stats ${JSON.stringify(stats)}, saw ${JSON.stringify(seen)}`);
  if (stats.length === 0 && section.includes("gear-stats")) problems.push("the centre should hold no stat groups");
  if (problems.length > 0) throw new Error(`/c/${GEAR} ${what}:\n  ${problems.join("\n  ")}`);
}

function only(fixture, sessions) {
  const parts = fixture.manifest.parts.filter((part) => sessions.includes(part.session));
  const texts = new Map(parts.map((part) => [part.id, fixture.parts.get(part.id)]));
  return { ...fixture, groups: [...new Set(parts.map((part) => part.group))].sort(), manifest: { ...fixture.manifest, parts }, parts: texts, ids: [...texts.keys()], sessions: sessions.length };
}

async function pageOf(ctx, name) {
  const page = expectStatus(await ctx.http.page(`/c/${name}`), 200, `GET /c/${name}`);
  return page.text;
}

async function registered(ctx, label) {
  const client = new InstallClient(ctx.base, `${LABEL}, ${label}`, ctx.http.fetch);
  const answer = await client.register();
  if (answer.status !== 201 && answer.status !== 200) expectStatus(answer, 201, "POST /api/v1/installs for the gear install");
  return client;
}

async function uploadedBy(ctx, first) {
  const fixture = loadFixture(GEAR);
  const client = await registered(ctx, first === OLDER ? "older session first" : "newer session first");
  try {
    await upload(client, only(fixture, [first]), `${first === OLDER ? "the older" : "the newer"} session alone`);
    const alone = await pageOf(ctx, GEAR);
    await upload(client, fixture, "both sessions");
    return { alone, both: await pageOf(ctx, GEAR) };
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the gear install");
  }
}

/**
 * Mantle-Wearer wears seven items over two sessions. The page shows each slot in its column with its quality, name, enchant
 * and gem line and tooltip, the older session first and then the newer one, and the same slots when the newer session is decoded
 * before the older one.
 */
export async function gearShowsWhatTheCharacterWears(ctx) {
  const inOrder = await uploadedBy(ctx, OLDER);
  expectGear(gearOf(inOrder.alone), AFTER_OLDER, "after the older session", FIRST_STATS);
  expectGear(gearOf(inOrder.both), AFTER_NEWER, "after the newer session", BOTH_STATS);
  if (!inOrder.both.includes('href="#gear"')) throw new Error(`/c/${GEAR} should list Gear in its section links`);
  if (!inOrder.both.includes('id="overview"')) throw new Error(`/c/${GEAR} should still show its overview`);

  const reversed = await uploadedBy(ctx, NEWER);
  expectGear(gearOf(reversed.alone), { 1: AFTER_NEWER[1], 2: { ...AFTER_OLDER[2], built: ["Ashen Pendant", "Item Level 55"] }, 5: AFTER_NEWER[5] }, "after the newer session alone", NEWER_ALONE_STATS);
  if (gearOf(reversed.both) !== gearOf(inOrder.both)) {
    throw new Error(`/c/${GEAR} should show the same gear when the newer session is decoded first:\n  in order ${JSON.stringify(columnsOf(gearOf(inOrder.both)))}\n  reversed ${JSON.stringify(columnsOf(gearOf(reversed.both) ?? ""))}`);
  }
}

/** A character with gear and no `SC` lines shows its gear and the centre without stat groups. */
export async function characterWithGearAndNoStatsShowsNoStatGroups(ctx) {
  const client = await registered(ctx, "no stats");
  try {
    await upload(client, loadFixture(PLAIN), "the character without stats");
    const section = gearOf(await pageOf(ctx, PLAIN));
    if (section === null) throw new Error(`/c/${PLAIN} read gear and should show a Gear section`);
    if (!section.includes('data-slot="3"') || !section.includes("Dusty Mantle")) throw new Error(`/c/${PLAIN} should show its shoulder item`);
    if (section.includes("gear-stats") || statsOf(section).length > 0) throw new Error(`/c/${PLAIN} read no stats and should show no stat group`);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the gear install");
  }
}

/** A character whose sessions read no gear has no Gear section and no link to it, and its other sections still show. */
export async function characterWithoutGearHasNoGearSection(ctx) {
  const client = await registered(ctx, "no gear");
  try {
    await upload(client, loadFixture(BARE), "the character without gear");
    const html = await pageOf(ctx, BARE);
    if (gearOf(html) !== null || html.includes('href="#gear"')) throw new Error(`/c/${BARE} read no gear and should show no Gear section`);
    if (!html.includes('id="overview"')) throw new Error(`/c/${BARE} should show its overview`);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the gear install");
  }
}

const BY_ITEM_CACHE = ["max-age=300", "public"];

const directives = (header) => (header ?? "").split(",").map((part) => part.trim()).filter(Boolean).sort();

/** The icon of an item by id is the game's art or a 404 where the install has no art for it, never a drawn stand-in, and both are cached for five minutes. */
export async function itemIconByIdAnswersArtOr404(ctx) {
  for (const route of ["/item-icons/item/91001.png", "/item-icons/item/1.png", "/item-icons/item/0.png"]) {
    const answer = await ctx.http.page(route);
    if (answer.status !== 200 && answer.status !== 404) throw new Error(`${route}: expected art or a 404, saw ${answer.status}`);
    const cache = answer.headers.get("cache-control");
    if (JSON.stringify(directives(cache)) !== JSON.stringify(BY_ITEM_CACHE)) throw new Error(`${route}: a ${answer.status} should be cached as public, max-age=300, saw ${cache}`);
    const type = answer.headers.get("content-type") ?? "";
    if (answer.status === 200 && !type.startsWith("image/png")) throw new Error(`${route}: a 200 should be an image/png, saw ${type}`);
  }
  for (const route of ["/item-icons/item/abc.png", "/item-icons/item/12345678.png"]) expectStatus(await ctx.http.page(route), 404, `GET ${route}`);
}

async function uploadedInOrder(ctx, name, first, label) {
  const fixture = loadFixture(name);
  const client = await registered(ctx, label);
  try {
    await upload(client, only(fixture, [first]), `${label}: the first session alone`);
    await upload(client, fixture, `${label}: all sessions`);
    return gearOf(await pageOf(ctx, name));
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the gear install");
  }
}

function tileAt(section, slot) {
  const { left, right, weapons } = columnsOf(section);
  return [...left, ...right, ...weapons].find((tile) => tile.slot === slot);
}

/**
 * Order-Weaver wears an enchanted helm in its first session, another helm in its second and, in its third, the first helm again
 * with the enchant unread. Whichever session is stored first, the helm is the third session's reading whole, the unread enchant
 * is not carried over from the first, and a glove tooltip read just before the enchant line that changes its link stays.
 */
export async function gearOfSessionsDoesNotDependOnTheirOrder(ctx) {
  const [first, , third] = ORDER_SESSIONS.map(({ session }) => session);
  const oldestFirst = await uploadedInOrder(ctx, ORDER, first, "oldest session first");
  const newestFirst = await uploadedInOrder(ctx, ORDER, third, "newest session first");
  if (oldestFirst === null || newestFirst === null) throw new Error(`/c/${ORDER} should show a Gear section in both orders`);
  if (oldestFirst !== newestFirst) throw new Error(`/c/${ORDER} should show the same gear in both orders:\n  oldest first ${JSON.stringify(columnsOf(oldestFirst))}\n  newest first ${JSON.stringify(columnsOf(newestFirst))}`);
  const problems = [
    ...problemsOf(tileAt(oldestFirst, 1), { q: "q3", name: "Bastion Helm", sub: null }),
    ...problemsOf(tileAt(oldestFirst, 10), { q: "q2", name: "Marsh Gloves", sub: "Enchanted", tip: lines(...GLOVES_TIP.split(" | ")) }),
  ];
  if (tileAt(oldestFirst, 1).tip.some(([text]) => text === "Enchanted")) problems.push("slot 1 should not show the enchant of the first session, which the third did not read");
  if (problems.length > 0) throw new Error(`/c/${ORDER}:\n  ${problems.join("\n  ")}`);
}

/** A session with an item id, an enchant id and gem ids too large for their columns still stores, drops the lines it cannot hold and keeps four gems. */
export async function oversizedIdsAndGemListsStoreAndThePageAnswers(ctx) {
  const client = await registered(ctx, "oversized ids");
  try {
    await upload(client, loadFixture(RANGE), "the session with oversized ids");
    const section = gearOf(await pageOf(ctx, RANGE));
    if (section === null) throw new Error(`/c/${RANGE} should show a Gear section`);
    const problems = [
      ...problemsOf(tileAt(section, 1), { q: "q1", name: "Lantern Hood", sub: null }),
      ...problemsOf(tileAt(section, 6), { q: "q1", name: "Rope Belt", sub: "Azure Sapphire · Ruby Shard · Azure Sapphire · Ruby Shard" }),
      ...problemsOf(tileAt(section, 7), undefined),
      ...problemsOf(tileAt(section, 8), undefined),
    ];
    if (problems.length > 0) throw new Error(`/c/${RANGE}:\n  ${problems.join("\n  ")}`);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the gear install");
  }
}
