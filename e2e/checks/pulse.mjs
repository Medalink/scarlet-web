import crypto from "node:crypto";
import { InstallClient } from "../client.mjs";
import { expectJson, expectStatus, rollupsRefreshed, sleep } from "../support.mjs";

const LABEL = "scarlet-web e2e pulse install";
const CHARACTER = "Pulse-Reader";
const DEAD = "Ember-Walker";
const GROUPS = ["core", "combat", "social"];
const ZONE = 1429;
const HOUR_S = 3600;
const SESSION_MS = 1_200_000;
const WAIT_MS = 100_000;
const POLL_MS = 5_000;

const line = (before, at, text) => `${at - before}\t${text}`;

function part(group, start, lines) {
  let before = 0;
  const rows = lines.map(([at, ...fields]) => {
    const row = line(before, at, fields.join("\t"));
    before = at;
    return row;
  });
  const text = [["scarlet-part", 1, CHARACTER, start, group].join("\t"), ...rows].join("\n") + "\n";
  const id = crypto.createHash("sha256").update(text).digest("hex");
  return { id, text, entry: { id, session: start, group, lines: rows.length, raw_bytes: Buffer.byteLength(text) } };
}

function sessionTwoHoursAgoThatPlaysDiesAndHearsANotice(start) {
  return [
    part("core", start, [
      [0, "S", "1.15.8", "WARRIOR", "Human", 25, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 777, 34000, 120, 60],
      [1000, "Z", ZONE, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
      [SESSION_MS, "ES"],
    ]),
    part("combat", start, [
      [600_000, "D"],
      [600_500, "DL", ZONE, 4500, 5200],
    ]),
    part("social", start, [[700_000, "HD", DEAD, 23, `${DEAD} has died at level 23`]]),
  ];
}

async function waitFor(what, read) {
  const deadline = Date.now() + WAIT_MS;
  let last = "nothing yet";
  for (;;) {
    const failure = await read().then(
      () => null,
      (error) => error,
    );
    if (failure === null) return;
    last = failure.message;
    if (Date.now() > deadline) throw new Error(`${what}: not true within ${WAIT_MS / 1000}s, last: ${last}`);
    await sleep(POLL_MS);
  }
}

function expectIn(text, needle, what) {
  if (!text.includes(needle)) throw new Error(`${what}: expected ${JSON.stringify(needle)}`);
}

function expectNotIn(text, needle, what) {
  if (text.includes(needle)) throw new Error(`${what}: did not expect ${JSON.stringify(needle)}`);
}

function panel(html, window) {
  const from = html.indexOf(`data-pulse-panel="${window}"`);
  if (from < 0) throw new Error(`the front page has no ${window} panel of Azeroth today`);
  const next = html.indexOf("data-pulse-panel=", from + 10);
  return html.slice(from, next < 0 ? undefined : next);
}

/**
 * The live pages: one session two whole hours ago lights the front page's "Azeroth today" (busiest zone, deadliest
 * zone, the latest hardcore death by its level and age only, never its name) and the 24-hour traffic of `/map/traffic`,
 * and the world map carries the Timelapse control where the personal map does not. The price mover shows its AHledger credit when prices have moved. Empty facts say so in plain words.
 */
export async function theWorldLooksLive(ctx) {
  const client = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, `POST /api/v1/installs for ${LABEL}`);
  try {
    const nowS = Math.floor(Date.now() / 1000);
    const start = Math.floor(nowS / HOUR_S) * HOUR_S - 2 * HOUR_S + 300;
    const parts = sessionTwoHoursAgoThatPlaysDiesAndHearsANotice(start);
    const opened = expectJson(expectStatus(await client.manifest(CHARACTER, GROUPS, parts.map((one) => one.entry)), 200, "the pulse manifest"), "the pulse manifest");
    const texts = new Map(parts.map((one) => [one.id, one.text]));
    if (opened.need.length > 0) expectStatus(await client.parts(opened.need.map((id) => texts.get(id))), 200, "the pulse parts");

    await rollupsRefreshed(ctx);

    await waitFor("the traffic of the last 24 hours holds the session's zone", async () => {
      const answer = expectStatus(await ctx.http.page("/map/traffic"), 200, "GET /map/traffic");
      const { data } = JSON.parse(answer.text);
      if (data.hours.length !== 24) throw new Error(`expected 24 hours, saw ${data.hours.length}`);
      if (data.hours[23] - data.hours[0] !== 23 * HOUR_S) throw new Error("the hours are not 24 consecutive whole hours");
      if (data.hours.some((hour) => hour % HOUR_S !== 0)) throw new Error("an hour does not start on the hour");
      const zone = data.zones.find((row) => row.id === ZONE);
      if (!zone) throw new Error(`zone ${ZONE} is not listed, saw ${JSON.stringify(data.zones.map((row) => row.id))}`);
      if (zone.seconds.length !== 24) throw new Error(`expected 24 values, saw ${zone.seconds.length}`);
      if (!(zone.seconds[22] >= 600)) throw new Error(`expected at least 600 s two hours ago, saw ${zone.seconds[22]}`);
      if (data.zones.some((row) => !row.seconds.some((seconds) => seconds > 0))) throw new Error("a listed zone has no play");
    });
    const anonymous = await fetch(`${String(ctx.base).replace(/\/+$/, "")}/map/traffic`, { headers: { Accept: "application/json" } });
    const cache = anonymous.headers.get("cache-control") ?? "";
    if (!cache.includes("s-maxage")) throw new Error(`the traffic should be cached like a page for an anonymous reader, saw cache-control ${JSON.stringify(cache)}`);
    const unknown = await ctx.http.page("/map/traffic?ruleset=no-such-ruleset");
    expectStatus(unknown, 404, "GET /map/traffic of an unknown ruleset");

    await waitFor("the front page shows Azeroth today", async () => {
      const html = expectStatus(await ctx.http.page("/"), 200, "GET /").text;
      expectIn(html, "Azeroth today", "the front page");
      const day = panel(html, "day");
      for (const label of ["Busiest zone", "Deadliest zone", "Most-run dungeon", "Biggest price mover", "Newest custom item", "Latest hardcore death"]) expectIn(day, label, "the 24 hour panel");
      expectNotIn(day, "No zone has enough play time yet.", "the 24 hour panel");
      expectNotIn(day, "No zone has enough deaths yet.", "the 24 hour panel");
      expectIn(day, `href="/zones/`, "the 24 hour panel");
      expectIn(day, "A level 23 character died", "the 24 hour panel");
      expectIn(day, 'href="/hardcore-deaths"', "the 24 hour panel");
      expectIn(day, "No dungeon has enough runs yet.", "the 24 hour panel");
      expectIn(day, "No new custom item yet.", "the 24 hour panel");
      expectNotIn(html, DEAD, "the front page, which must never name the player of a hardcore death");
      expectNotIn(html, DEAD.replace("-", " "), "the front page, which must never name the player of a hardcore death");
      expectIn(panel(html, "week"), "Busiest zone", "the 7 day panel");
      const mover = day.slice(day.indexOf("Biggest price mover"), day.indexOf("Newest custom item"));
      if (mover.includes("No auction prices moved yet.")) return;
      expectIn(mover, "→", "the price mover tile");
      expectIn(mover, "AHledger", "the price mover tile");
    });

    const world = expectStatus(await ctx.http.page("/map"), 200, "GET /map").text;
    expectIn(world, "data-map-lapse", "the world map");
    expectIn(world, "Timelapse", "the world map");
    expectIn(world, "data-lapse-play", "the world map");
    expectIn(world, "data-lapse-hour", "the world map");
    expectIn(world, "map\\/traffic", "the world map's spec names the traffic address");
    const personal = expectStatus(await ctx.http.page(`/map?character=${CHARACTER}`), 200, "GET /map of a character").text;
    expectNotIn(personal, "data-map-lapse", "a character's own map");
    expectNotIn(personal, "map\\/traffic", "a character's own map");
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the pulse install");
  }
}
