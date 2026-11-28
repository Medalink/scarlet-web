import crypto from "node:crypto";
import { InstallClient, xorDigest } from "../client.mjs";
import { expectJson, expectStatus, sleep } from "../support.mjs";

const OWNER_LABEL = "scarlet-web e2e rename install";
const OTHER_LABEL = "scarlet-web e2e rename stranger install";
const OLD = "Dawn-Lantern";
const NEW = "Dusk-Lantern";
const OTHER = "Marsh-Keeper";
const GUID = "Player-6001-00A1B2C3";
const GROUPS = ["core"];
const STARTS = [1795100000, 1795200000, 1795300000, 1795400000, 1795500000, 1795600000];
const SESSION_MS = 1_200_000;
const DECODE_WAIT_MS = 30_000;
const DECODE_POLL_MS = 250;

function part(name, start) {
  const lines = [
    [0, "S", "1.15.8", "WARRIOR", "Human", 25, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 777, 34000, 120, 60],
    [1000, "Z", 1429, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
    [SESSION_MS, "ES"],
  ];
  let before = 0;
  const rows = lines.map(([at, ...fields]) => {
    const row = `${at - before}\t${fields.join("\t")}`;
    before = at;
    return row;
  });
  const text = [["scarlet-part", 1, name, start, "core"].join("\t"), ...rows].join("\n") + "\n";
  const id = crypto.createHash("sha256").update(text).digest("hex");
  return { id, text, entry: { id, session: start, group: "core", lines: rows.length, raw_bytes: Buffer.byteLength(text) } };
}

async function install(ctx, label) {
  const client = new InstallClient(ctx.base, label, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, `POST /api/v1/installs for ${label}`);
  return client;
}

async function statusOf(client, what) {
  return expectJson(expectStatus(await client.status(), 200, `${what}: GET /api/v1/upload/status`), `${what}: the status`).characters ?? [];
}

async function settled(client, name, sessions, what) {
  const deadline = Date.now() + DECODE_WAIT_MS;
  for (;;) {
    const seen = (await statusOf(client, what)).find((character) => character.name === name);
    if (seen && seen.sessions === sessions && seen.sessions_waiting === 0) return;
    if (Date.now() > deadline) throw new Error(`${what}: ${name} was not decoded to ${sessions} sessions within ${DECODE_WAIT_MS / 1000}s, the status says ${JSON.stringify(seen)}`);
    await sleep(DECODE_POLL_MS);
  }
}

async function manifest(client, name, parts, guid, what) {
  const answer = await client.manifest(name, GROUPS, parts.map((one) => one.entry), guid);
  return expectJson(expectStatus(answer, 200, what), what);
}

async function sendNeeded(client, answer, parts, what) {
  const texts = new Map(parts.map((one) => [one.id, one.text]));
  if (answer.need.length > 0) expectStatus(await client.parts(answer.need.map((id) => texts.get(id))), 200, `${what}: the parts`);
}

function expectNeed(answer, ids, what) {
  if (JSON.stringify(answer.need) !== JSON.stringify(ids)) throw new Error(`${what}: expected need ${JSON.stringify(ids)}, saw ${JSON.stringify(answer)}`);
}

async function expectPage(ctx, route, what) {
  const page = expectStatus(await ctx.http.page(route), 200, `${what}: GET ${route}`);
  return page.text;
}

async function expectMoved(ctx, from, to, what, { api = false } = {}) {
  const answer = await (api ? ctx.http.api(from, { redirect: "manual" }) : ctx.http.page(from, { redirect: "manual" }));
  const location = answer.headers.get("location")?.replace(/^https?:\/\/[^/]+/, "") ?? null;
  if (answer.status !== 301 || location !== to) throw new Error(`${what}: GET ${from} expected 301 to ${to}, saw ${answer.status} ${location}`);
}

async function expectNames(client, names, what) {
  const seen = (await statusOf(client, what)).map((character) => character.name).sort();
  if (JSON.stringify(seen) !== JSON.stringify([...names].sort())) throw new Error(`${what}: expected the install to list ${JSON.stringify(names)}, saw ${JSON.stringify(seen)}`);
}

/**
 * A character sent under a new name with the GUID it had keeps its history. Install one uploads Dawn-Lantern with a GUID
 * and two sessions, then the same character as Dusk-Lantern with a third: the answer asks for the third part only, the page
 * of the new name and its session page show all three, and the old name's addresses answer 301 to the new ones, the API's
 * included. A sync that still names the old name matches the character, and a manifest that still names it renames nothing
 * back. A second install of no account that sends the same GUID under another name gets a character of its own and renames
 * nothing; a malformed GUID is ignored; once that install sends the old name without a GUID, the name is its own character's
 * and no longer redirects. A part of the renamed character that still names the old name stores to it after another
 * character holds that name, and a manifest of the old name with the GUID still reaches the renamed character.
 */
export async function aRenamedCharacterKeepsItsHistory(ctx) {
  const owner = await install(ctx, OWNER_LABEL);
  const other = await install(ctx, OTHER_LABEL);
  try {
    const first = part(OLD, STARTS[0]);
    const second = part(OLD, STARTS[1]);
    const third = part(NEW, STARTS[2]);

    const opened = await manifest(owner, OLD, [first, second], GUID, "the first manifest");
    expectNeed(opened, [first.id, second.id], "the first manifest");
    await sendNeeded(owner, opened, [first, second], "the first upload");
    await settled(owner, OLD, 2, "the first upload");
    await expectPage(ctx, `/c/${OLD}`, "before the rename");

    const renamed = await manifest(owner, NEW, [first, second, third], GUID, "the manifest of the new name");
    expectNeed(renamed, [third.id], "the manifest of the new name");
    if (renamed.present !== 2 || renamed.removed !== 0) throw new Error(`the manifest of the new name should find the two parts held and remove none, saw ${JSON.stringify(renamed)}`);
    await sendNeeded(owner, renamed, [third], "the third session");
    await settled(owner, NEW, 3, "after the rename");
    await expectNames(owner, [NEW], "after the rename");

    const page = await expectPage(ctx, `/c/${NEW}`, "after the rename");
    if (!page.includes(NEW) && !page.includes(NEW.replace("-", " "))) throw new Error(`/c/${NEW} does not show its name`);
    for (const start of STARTS.slice(0, 3)) await expectPage(ctx, `/c/${NEW}/sessions/${start}`, "the history under the new name");

    await expectMoved(ctx, `/c/${OLD}`, `/c/${NEW}`, "the old page");
    await expectMoved(ctx, `/c/${OLD}/sessions/${STARTS[0]}`, `/c/${NEW}/sessions/${STARTS[0]}`, "the old session page");
    await expectMoved(ctx, `/c/${OLD}?as=visitor`, `/c/${NEW}?as=visitor`, "the old page with its query");
    await expectMoved(ctx, `/api/v1/public/characters/${OLD}`, `/api/v1/public/characters/${NEW}`, "the old API address", { api: true });

    const all = [first, second, third];
    const synced = expectJson(expectStatus(await owner.sync(OLD, GROUPS, all.length, xorDigest(all.map((one) => one.id))), 200, "a sync of the old name"), "a sync of the old name");
    if (synced.match !== true) throw new Error(`a sync that names the old name should match the renamed character, saw ${JSON.stringify(synced)}`);
    expectNeed(await manifest(owner, OLD, all, GUID, "a manifest of the old name"), [], "a manifest of the old name");
    await expectNames(owner, [NEW], "after a manifest of the old name");
    await expectPage(ctx, `/c/${NEW}`, "after a manifest of the old name");

    expectNeed(await manifest(owner, OLD, all, undefined, "a manifest of the old name without a GUID"), [], "a manifest of the old name without a GUID");
    await expectNames(owner, [NEW], "after a manifest of the old name without a GUID");
    await expectMoved(ctx, `/c/${OLD}`, `/c/${NEW}`, "the old page after a manifest without a GUID");
    const cached = await ctx.http.page(`/c/${OLD}`, { redirect: "manual" });
    const directives = (cached.headers.get("cache-control") ?? "").split(",").map((d) => d.trim());
    if (!directives.includes("public") || !directives.includes("max-age=86400")) throw new Error(`the 301 of an old name should carry public and max-age=86400, saw ${cached.headers.get("cache-control")}`);

    const old = part(OLD, STARTS[4]);
    const resent = await manifest(owner, NEW, [...all, old], GUID, "the manifest with a part that names the old name");
    expectNeed(resent, [old.id], "the manifest with a part that names the old name");
    await sendNeeded(owner, resent, [old], "a part that names the old name");
    await settled(owner, NEW, 4, "a part that names the old name");
    await expectNames(owner, [NEW], "after a part that names the old name");
    await expectPage(ctx, `/c/${NEW}/sessions/${STARTS[4]}`, "the session of the part that names the old name");
    all.push(old);

    const own = part(OTHER, STARTS[0]);
    const mine = await manifest(other, OTHER, [own], GUID, "the other install's manifest");
    expectNeed(mine, [own.id], "the other install's manifest");
    await sendNeeded(other, mine, [own], "the other install");
    await settled(other, OTHER, 1, "the other install");
    await expectNames(other, [OTHER], "the other install");
    await expectNames(owner, [NEW], "the first install after the other one sent its GUID");
    await expectPage(ctx, `/c/${OTHER}`, "the other install's own character");
    await expectPage(ctx, `/c/${NEW}`, "the renamed character after the other install sent its GUID");
    expectNeed(await manifest(owner, NEW, all, GUID, "the first install again"), [], "the first install again");

    const stray = await manifest(other, "Reed-Mender", [part("Reed-Mender", STARTS[1])], "Player-1-nonsense", "a malformed GUID");
    if (stray.need.length !== 1) throw new Error(`a malformed GUID should be ignored, saw ${JSON.stringify(stray)}`);

    const taken = part(OLD, STARTS[3]);
    const free = await manifest(other, OLD, [taken], undefined, "the old name sent by another install without a GUID");
    expectNeed(free, [taken.id], "the old name sent by another install without a GUID");
    await sendNeeded(other, free, [taken], "the old name of the other install");
    await settled(other, OLD, 1, "the old name of the other install");
    await expectNames(other, [OLD, OTHER], "the install that never sent the renamed character");
    await expectPage(ctx, `/c/${OLD}`, "the old name held again");
    await expectNames(owner, [NEW], "the first install after the old name was held again");

    const late = part(OLD, STARTS[5]);
    const held = await manifest(owner, NEW, [...all, late], GUID, "a part that names the old name once another character holds it");
    expectNeed(held, [late.id], "a part that names the old name once another character holds it");
    await sendNeeded(owner, held, [late], "a part that names the old name once another character holds it");
    await settled(owner, NEW, 5, "a part that names the old name once another character holds it");
    await expectNames(owner, [NEW], "after a part that names the held old name");
    await expectPage(ctx, `/c/${NEW}/sessions/${STARTS[5]}`, "the session of the part that names the held old name");
    await settled(other, OLD, 1, "the other install's old name after the renamed character's part");

    expectNeed(await manifest(owner, OLD, [...all, late], GUID, "the old name with the GUID once another character holds it"), [], "the old name with the GUID once another character holds it");
    await expectNames(owner, [NEW], "after the old name with the GUID once another character holds it");
    await expectNames(other, [OLD, OTHER], "the other install after the renamed character sent its old name with the GUID");
  } finally {
    expectStatus(await owner.remove(), 200, "DELETE /api/v1/upload of the rename install");
    expectStatus(await other.remove(), 200, "DELETE /api/v1/upload of the rename stranger install");
  }
  for (const name of [NEW, OLD, OTHER]) {
    const gone = await ctx.http.page(`/c/${name}`);
    if (gone.status !== 404) throw new Error(`/c/${name} should be a 404 page once the rename installs are removed, saw ${gone.status}`);
  }
}
