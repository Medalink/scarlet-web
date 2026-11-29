import crypto from "node:crypto";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { InstallClient } from "../client.mjs";
import { Jar, STRICT, Skip, expectError, expectJson, expectStatus, sleep, uncached } from "../support.mjs";
import { upload } from "./goals.mjs";
import { signIn } from "./pages.mjs";

const LABEL = "scarlet-web e2e plausibility install";
const FORGED = "Hollow-Braggart";
const CONTROL = "Plain-Walker";
const TWINS = "Double-Booked";
const LATE = "Late-Clock";
const ASCENT = "Quick-Ascent";
const FORGED_ITEM = crypto.randomInt(8_000_000, 9_000_000);
const CONTROL_ITEM = 9_990_101;
const DAY = 86_400;
const BOARD_WAIT_MS = 60_000;
const BOARD_POLL_MS = 500;
const GROUPS = fs.readFileSync(path.join(path.dirname(fileURLToPath(import.meta.url)), "..", "..", "docs", "groups.tsv"), "utf8")
  .split("\n").filter((line) => line && !line.startsWith("#") && !line.startsWith("key\t"))
  .flatMap((line) => line.split("\t")[2].split(" ").map((code) => [code, line.split("\t")[0]]));
const GROUP_OF = Object.fromEntries(GROUPS);
const HOUR = 3600;

function partsOf(name, session, lines) {
  const byGroup = new Map();
  for (const [at, code, ...fields] of lines) {
    const group = GROUP_OF[code];
    if (group === undefined) throw new Error(`no sharing group for the line code ${code}`);
    if (!byGroup.has(group)) byGroup.set(group, []);
    byGroup.get(group).push({ at, text: [code, ...fields].join("\t") });
  }
  return [...byGroup].map(([group, entries]) => {
    let before = 0;
    const rows = entries.sort((a, b) => a.at - b.at).map(({ at, text }) => {
      const row = `${at - before}\t${text}`;
      before = at;
      return row;
    });
    const text = [["scarlet-part", 1, name, session, group].join("\t"), ...rows].join("\n") + "\n";
    return { group, text, session, lines: rows.length };
  });
}

function fixtureOf(name, sessions) {
  const parts = new Map();
  const entries = [];
  for (const { start, lines } of sessions) {
    for (const part of partsOf(name, start, lines)) {
      const id = crypto.createHash("sha256").update(part.text).digest("hex");
      parts.set(id, part.text);
      entries.push({ group: part.group, id, lines: part.lines, raw_bytes: Buffer.byteLength(part.text), session: part.session });
    }
  }
  const groups = [...new Set(entries.map((part) => part.group))].sort();
  return { name, groups, manifest: { parts: entries }, parts, ids: [...parts.keys()], sessions: sessions.length };
}

const opening = (level) => [
  [0, "S", "1.15.8", "WARRIOR", "Human", level, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 100, 9000, 5000, 60],
  [1000, "Z", 1429, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
];

function cleanSession(kills, minutes, extra = []) {
  const lines = [...opening(30)];
  for (let n = 0; n < kills; n += 1) {
    const at = 5000 + n * 20_000;
    lines.push([at, "K", 990_000 + n, 1], [at + 500, "X", 100, 100 * (n + 1), 9000, "k", 990_000 + n]);
  }
  return [...lines, ...extra, [minutes * 60_000, "ES"]];
}

function quickAscent() {
  const lines = [...opening(1), [1000, "TP", 1, 1]];
  for (let level = 2; level <= 60; level += 1) lines.push([(level - 1) * 20_400, "L", level]);
  return [...lines, [60 * 20_400, "ES"]];
}

function impossibleMinute() {
  const lines = [...opening(30)];
  for (let n = 0; n < 1000; n += 1) lines.push([2000 + n * 50, "K", 995_000 + n, 1]);
  return [
    ...lines,
    [2000, "W", "f", 1_000_000, 1, 0],
    [3000, "DM", "d", 100_000_000, 10_000_000, 10],
    [9000, "A", 1, 1_283_391, 1, 300, 1, ""],
    [10_000, "A", 0, 1_283_391, 99_999],
    [100, "IN", FORGED_ITEM, "Forged Blade"],
    [5000, "II", FORGED_ITEM, 2, 7, "INVTYPE_WEAPON", 60, 1, 100, 2, 1],
    [5001, "IQ", FORGED_ITEM, 99],
    [55_000, "D"],
    [55_100, "DR", 1, 9_000_000, "Forged Thing", 0, 1, 9_000_000, 100, 100, 0.5, 1, "", "", "", "", "", "", "", "", 0, 0, 0, "", ""],
    [60_000, "ES"],
  ];
}

const cleanItem = () => [[100, "IN", CONTROL_ITEM, "Plain Sword"], [5000, "II", CONTROL_ITEM, 2, 7, "INVTYPE_WEAPON", 60, 1, 100, 2, 1], [5001, "IQ", CONTROL_ITEM, 2]];

function fixtures(now) {
  const base = now - 3 * HOUR;
  return {
    control: fixtureOf(CONTROL, [{ start: base, lines: cleanSession(40, 20, cleanItem()) }]),
    forged: fixtureOf(FORGED, [{ start: base + 2000, lines: cleanSession(30, 20) }, { start: base + 6000, lines: impossibleMinute() }]),
    twins: fixtureOf(TWINS, [{ start: base + 9000, lines: cleanSession(45, 16) }, { start: base + 9100, lines: cleanSession(45, 16) }]),
    late: fixtureOf(LATE, [{ start: base, lines: cleanSession(35, 20) }, { start: now + 5 * DAY, lines: cleanSession(35, 20) }]),
    ascent: fixtureOf(ASCENT, [{ start: base, lines: quickAscent() }]),
  };
}

function aWindowPart(session) {
  const [part] = partsOf(FORGED, session, [...opening(30), [60_000, "ES"]]);
  const id = crypto.createHash("sha256").update(part.text).digest("hex");
  return { text: part.text, entry: { group: part.group, id, lines: part.lines, raw_bytes: Buffer.byteLength(part.text), session } };
}

async function windowIsEnforced(client, now) {
  for (const [what, session, partCode] of [
    ["the year 1999", 946_684_799, "invalid_batch"],
    ["two years ahead", now + 730 * DAY, "invalid_request"],
  ]) {
    const { text, entry } = aWindowPart(session);
    expectError(await client.manifest(FORGED, ["core"], [entry]), 422, "invalid_request", `a manifest with a session in ${what}`);
    expectError(await client.parts([text]), 422, partCode, `a part with a session in ${what}`);
  }
}

async function boardHas(ctx, route, name) {
  const answer = expectStatus(await ctx.http.api(uncached(route, 20 + Math.floor(Math.random() * 80))), 200, `GET ${route}`);
  return (expectJson(answer, route).data ?? []).some((row) => row.name === name || row.character === name);
}

async function eventually(what, test) {
  const deadline = Date.now() + BOARD_WAIT_MS;
  for (;;) {
    if (await test()) return;
    if (Date.now() > deadline) throw new Error(`${what} within ${BOARD_WAIT_MS / 1000}s`);
    await sleep(BOARD_POLL_MS);
  }
}

async function adminShows(ctx, jar, name) {
  const part = name.slice(0, 5).toLowerCase();
  const answer = await ctx.http.request(`/admin/characters?q=${part}`, { jar, headers: { Accept: "text/html" } });
  if (answer.status === 404) return null;
  expectStatus(answer, 200, `GET /admin/characters?q=${part}`);
  const at = answer.text.indexOf(name.replace("-", " "));
  if (at < 0) throw new Error(`/admin/characters?q=${part}: expected ${name} in the list`);
  return answer.text.slice(at, answer.text.indexOf("</tr>", at)).includes("Flagged");
}

async function featsOf(ctx, key) {
  const answer = expectStatus(await ctx.http.api(uncached(`/api/v1/public/feats/${key}`, 20 + Math.floor(Math.random() * 80))), 200, `GET /api/v1/public/feats/${key}`);
  const data = expectJson(answer, key).data ?? {};
  return [...(data.top ?? []), ...(data.recent ?? [])].map((row) => row.character);
}

async function heldTiers(ctx, name) {
  const route = `/api/v1/public/characters/${name}`;
  const answer = expectStatus(await ctx.http.api(uncached(route, 20 + Math.floor(Math.random() * 80))), 200, `GET ${route}`);
  const data = expectJson(answer, route).data ?? {};
  return (data.feats ?? []).filter((feat) => feat.tier > 0).map((feat) => feat.key);
}

/**
 * A session of the year 2000 or thirty days ahead is refused with 422 invalid_request by the manifest and by the parts
 * request. A character with one plausible session and one forged minute (a thousand kills, a million yards a second, a
 * hundred million damage, a camp aura of 99999 s, an item of quality 99, a nine million hit) and a character with two
 * plausible sessions that overlap for a minute and a half are decoded and flagged; neither is on the feat-score or the
 * most-kills board, in the top or the latest of the Slayer feat, in its holder counts, or with a feat tier on its public
 * answer, while a character with the
 * plausible kills of the same lane is on all of them; the item of the forged session (a fresh id on every run, since an item a
 * session names stays in the shared table) has no page and the item of the plausible one has. Then the install removes everything it uploaded.
 */
export async function forgedUploadsAreRefusedOrFlaggedAndNeverRank(ctx) {
  const client = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  const now = Math.floor(Date.now() / 1000);
  const registered = await client.register();
  if (registered.status !== 200 && registered.status !== 201) expectStatus(registered, 201, "POST /api/v1/installs for the plausibility install");
  try {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the plausibility install, for what an earlier run left");
    await windowIsEnforced(client, now);
    const made = fixtures(now);
    for (const fixture of [made.control, made.forged, made.twins, made.late, made.ascent]) await upload(client, fixture, fixture.name);

    const jar = new Jar();
    await signIn(ctx.http, jar);
    await eventually(`${CONTROL} should be on the most-kills board`, () => boardHas(ctx, "/api/v1/public/leaderboards/most-kills", CONTROL));
    await eventually(`${CONTROL} should be in the top of the Slayer feat`, async () => (await featsOf(ctx, "slayer")).includes(CONTROL));
    for (const name of [FORGED, TWINS, LATE, ASCENT]) {
      if (await boardHas(ctx, "/api/v1/public/leaderboards/most-kills", name)) throw new Error(`${name} is flagged and must not be on the most-kills board`);
      if (await boardHas(ctx, "/api/v1/public/leaderboards/feat-score", name)) throw new Error(`${name} is flagged and must not be on the feat-score board`);
      if (await boardHas(ctx, "/api/v1/public/leaderboards/fastest-to-60", name)) throw new Error(`${name} is flagged and must not be on the fastest-to-60 board`);
      if ((await featsOf(ctx, "slayer")).includes(name)) throw new Error(`${name} is flagged and must not be in the Slayer feat's top or latest`);
    }
    await eventually(`${CONTROL} should hold a feat tier on its public answer`, async () => (await heldTiers(ctx, CONTROL)).length > 0);
    for (const name of [FORGED, TWINS, LATE, ASCENT]) {
      const held = await heldTiers(ctx, name);
      if (held.length > 0) throw new Error(`${name} is flagged and must hold no feat tier on its public answer, holds ${held.join(", ")}`);
    }
    for (const [name, flagged] of [[FORGED, true], [TWINS, true], [LATE, true], [ASCENT, true], [CONTROL, false]]) {
      const shown = await adminShows(ctx, jar, name);
      if (shown === null) {
        if (STRICT) throw new Error("the development admin is not in SCARLET_ADMINS (E2E_STRICT=1 means e2e/boot.mjs set it)");
        throw new Skip("the development sign-in is not an admin here, so the Flagged tag is not read");
      }
      if (shown !== flagged) throw new Error(`/admin/characters should ${flagged ? "" : "not "}tag ${name} Flagged`);
    }
    expectStatus(await ctx.http.page(`/items/${CONTROL_ITEM}`), 200, `the page of the plausible item ${CONTROL_ITEM}`);
    expectStatus(await ctx.http.page(`/items/${FORGED_ITEM}`), 404, `the page of the forged item ${FORGED_ITEM}`);
  } finally {
    await client.remove();
  }
}
