import crypto from "node:crypto";
import { InstallClient, xorDigest } from "../client.mjs";
import { ECHO, Jar, expectJson, expectStatus, loadFixture } from "../support.mjs";
import { upload } from "./goals.mjs";
import { linkToAccount, signIn } from "./pages.mjs";
import { decoded } from "./upload.mjs";

const SECOND_LABEL = "scarlet-web e2e second pc install";

async function secondPc(ctx) {
  const jar = new Jar();
  await signIn(ctx.http, jar);
  const second = new InstallClient(ctx.base, SECOND_LABEL, ctx.http.fetch);
  const registered = await second.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, "POST /api/v1/installs for the second PC");
  for (const app of [ctx.client, second]) {
    const me = expectJson(expectStatus(await app.me(), 200, "GET /api/v1/installs/me"), "installs/me");
    if (me.linked !== true) await linkToAccount(ctx.http, jar, app);
  }
  return second;
}

async function manifest(app, fixture, parts, what) {
  const answer = expectStatus(await app.manifest(fixture.name, fixture.groups, parts), 200, what);
  return expectJson(answer, what);
}

async function sync(app, fixture, ids, what) {
  const answer = expectStatus(await app.sync(fixture.name, fixture.groups, ids.length, xorDigest(ids)), 200, what);
  return expectJson(answer, what);
}

async function heldParts(ctx, fixture, what) {
  const status = expectJson(expectStatus(await ctx.client.status(), 200, "GET /api/v1/upload/status"), "the status");
  const seen = (status.characters ?? []).find((character) => character.name === fixture.name);
  if (!seen) throw new Error(`${what}: the status lists no ${fixture.name}`);
  return seen.parts;
}

function expectAnswer(body, expected, what) {
  for (const [key, value] of Object.entries(expected)) {
    if (JSON.stringify(body[key]) !== JSON.stringify(value)) throw new Error(`${what}: expected ${key} ${JSON.stringify(value)}, saw ${JSON.stringify(body)}`);
  }
}

/**
 * One character played on two PCs of one account. The second PC lists only the first session, which the first PC
 * also holds: that sync removes nothing of the first PC's, each PC's own sync still matches, and a part only the first PC
 * lists goes away when the first PC drops it.
 */
export async function twoInstallsKeepEachOthersParts(ctx) {
  const fixture = loadFixture(ECHO);
  const total = fixture.ids.length;
  const firstSession = fixture.manifest.parts[0].session;
  const shared = fixture.manifest.parts.filter((part) => part.session === firstSession);
  const only = fixture.manifest.parts.filter((part) => part.session !== firstSession);
  if (shared.length === 0 || only.length < 2) throw new Error(`${ECHO} needs two sessions with parts for this check`);
  const sharedIds = shared.map((part) => part.id);
  const second = await secondPc(ctx);

  expectAnswer(await manifest(second, fixture, shared, "the second PC's manifest"), { need: [], present: shared.length, removed: 0 }, "the second PC lists one session");
  const kept = await heldParts(ctx, fixture, "after the second PC listed one session");
  if (kept !== total) throw new Error(`the second PC's sync should leave all ${total} parts of ${ECHO}, the status says ${kept}`);

  expectAnswer(await sync(second, fixture, sharedIds, "the second PC's sync"), { match: true, count: shared.length }, "the second PC's sync matches what it listed");
  expectAnswer(await sync(ctx.client, fixture, fixture.ids, "the first PC's sync"), { match: true, count: total }, "the first PC's sync still matches all its parts");

  expectAnswer(await manifest(second, fixture, shared.slice(1), "the second PC's shorter manifest"), { need: [], removed: 0 }, "the second PC drops a part the first PC lists");
  const afterDrop = await heldParts(ctx, fixture, "after the second PC dropped a part");
  if (afterDrop !== total) throw new Error(`a part the first PC lists should stay when the second PC drops it: ${total} parts expected, the status says ${afterDrop}`);

  const lost = only[only.length - 1];
  const without = fixture.manifest.parts.filter((part) => part.id !== lost.id);
  expectAnswer(await manifest(ctx.client, fixture, without, "the first PC's shorter manifest"), { need: [], removed: 1 }, "the first PC drops a part nobody else lists");
  const afterLoss = await heldParts(ctx, fixture, "after the first PC dropped its own part");
  if (afterLoss !== total - 1) throw new Error(`a part only the first PC listed should go when it drops it: ${total - 1} parts expected, the status says ${afterLoss}`);

  expectAnswer(await manifest(ctx.client, fixture, fixture.manifest.parts, "the first PC's full manifest"), { need: [lost.id], removed: 0 }, "the first PC lists the part again");
  const stored = expectJson(expectStatus(await ctx.client.parts([fixture.parts.get(lost.id)]), 200, "the part sent again"), "the part sent again");
  if (stored.created !== 1) throw new Error(`the part sent again should be created once, saw ${JSON.stringify(stored)}`);
  await decoded(ctx);
}

const UNLINK_LABEL = "scarlet-web e2e unlink install";
const REMOVE_LABEL = "scarlet-web e2e remove character install";
const NEIGHBOUR_LABEL = "scarlet-web e2e remove character neighbour install";
const FIRST_SESSION = 1795200000;

function tinyCharacter(name, offset) {
  const session = FIRST_SESSION + offset;
  const rows = ["0\tS\t1.15.8\tWARRIOR\tHuman\t10\tAlliance\t0.9.0\t1\tForever\t1\t11508\t100\t1000\t120\t60", "1000\tZ\t1429\t0\tnone\t0\tElwynn Forest\tNorthshire Valley", "1000\tES"];
  const text = [["scarlet-part", 1, name, session, "core"].join("\t"), ...rows].join("\n") + "\n";
  const id = crypto.createHash("sha256").update(text).digest("hex");
  const part = { group: "core", id, lines: rows.length, raw_bytes: Buffer.byteLength(text), session };
  return { name, manifest: { parts: [part] }, parts: new Map([[id, text]]), groups: ["core"], sessions: 1, ids: [id] };
}

async function freshInstall(ctx, label) {
  const client = new InstallClient(ctx.base, label, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, `POST /api/v1/installs for ${label}`);
  return client;
}

async function listed(client, what) {
  const status = expectJson(expectStatus(await client.status(), 200, `GET /api/v1/upload/status ${what}`), `the status ${what}`);
  return (status.characters ?? []).map((character) => character.name).sort();
}

function expectNames(seen, wanted, what) {
  if (JSON.stringify(seen) !== JSON.stringify([...wanted].sort())) throw new Error(`${what}: expected ${JSON.stringify(wanted)}, saw ${JSON.stringify(seen)}`);
}

async function linkedState(client) {
  return expectJson(expectStatus(await client.me(), 200, "GET /api/v1/installs/me"), "installs/me").linked;
}

/**
 * An install linked to the account uploads two characters, then unlinks. The answer says it unlinked, installs/me says it
 * is no longer linked, the install lists none of the account's characters and cannot remove one, their page still answers, a second unlink
 * changes nothing, and linking again gives the install the account's characters back. It runs after the first install's removal,
 * because removing a linked install removes every character of its account.
 */
export async function unlinkKeepsTheAccountsCharactersAndAllowsLinkingAgain(ctx) {
  const app = await freshInstall(ctx, UNLINK_LABEL);
  const jar = new Jar();
  const [alpha, beta] = [tinyCharacter("Unlink-Alpha", 1), tinyCharacter("Unlink-Beta", 2)];
  let signedIn = false;
  try {
    await signIn(ctx.http, jar);
    signedIn = true;
    if ((await linkedState(app)) !== true) await linkToAccount(ctx.http, jar, app);
    await upload(app, alpha, "the first character");
    await upload(app, beta, "the second character");
    expectNames(await listed(app, "while linked"), [alpha.name, beta.name], "a linked install lists its characters");

    const unlinked = expectJson(expectStatus(await app.unlinkAccount(), 200, "DELETE /api/v1/installs/me/link"), "the unlink");
    expectAnswer(unlinked, { linked: false, unlinked: true }, "the unlink answer");
    if ((await linkedState(app)) !== false) throw new Error("installs/me should say linked: false after the unlink");
    expectNames(await listed(app, "after the unlink"), [], "an unlinked install lists none of the account's characters");

    const refused = expectJson(expectStatus(await app.removeCharacter(alpha.name), 200, "DELETE the account's character from the unlinked install"), "the removal");
    expectAnswer(refused, { removed: false, parts_removed: 0 }, "an unlinked install cannot remove the account's character");

    const again = expectJson(expectStatus(await app.unlinkAccount(), 200, "the second DELETE /api/v1/installs/me/link"), "the second unlink");
    expectAnswer(again, { linked: false, unlinked: false }, "a second unlink changes nothing");

    expectStatus(await ctx.http.page(`/c/${alpha.name}`), 200, "the page of an account character after its install unlinked");

    await linkToAccount(ctx.http, jar, app);
    if ((await linkedState(app)) !== true) throw new Error("installs/me should say linked: true after linking again");
    const syncAfterRelink = expectJson(expectStatus(await app.sync(beta.name, beta.groups, beta.ids.length, beta.ids[0]), 200, "sync beta after relink"), "sync after relink");
    if (syncAfterRelink.match !== false) throw new Error(`expected match: false after unlink cleared part_claims, saw ${JSON.stringify(syncAfterRelink)}`);
    await upload(app, beta, "re-sync beta after relink");
    expectNames(await listed(app, "after relink and re-sync"), [beta.name], "re-syncing after relink restores the character on the install");
    const regained = expectJson(expectStatus(await app.removeCharacter(alpha.name), 200, "DELETE the account's character after linking again"), "the removal after linking again");
    expectAnswer(regained, { character: alpha.name, removed: true, parts_removed: 1 }, "the account's character stayed on the account through the unlink and is the install's again");
  } finally {
    if (signedIn && (await linkedState(app)) !== true) await linkToAccount(ctx.http, jar, app);
    if (signedIn) expectStatus(await app.remove(), 200, "DELETE /api/v1/upload of the unlink install");
  }
}

/**
 * An install removes one of its two characters: only that one goes, its name is free for another install to upload, a
 * name nobody holds answers `removed: false`, and a character of another install is neither removed nor listed.
 */
export async function removingOneCharacterKeepsTheRest(ctx) {
  const owner = await freshInstall(ctx, REMOVE_LABEL);
  const neighbour = await freshInstall(ctx, NEIGHBOUR_LABEL);
  const [gone, kept, other] = [tinyCharacter("Remove-Gone", 3), tinyCharacter("Remove-Kept", 4), tinyCharacter("Remove-Other", 5)];
  try {
    expectStatus(await owner.remove(), 200, "initial DELETE /api/v1/upload of the remove-character install");
    expectStatus(await neighbour.remove(), 200, "initial DELETE /api/v1/upload of the neighbour install");
    await upload(owner, gone, "the character to remove");
    await upload(owner, kept, "the character to keep");
    await upload(neighbour, other, "the neighbour's character");

    const missing = expectJson(expectStatus(await owner.removeCharacter("Nobody-Here"), 200, "DELETE a name nobody holds"), "the removal of a missing name");
    expectAnswer(missing, { character: "Nobody-Here", removed: false, parts_removed: 0, rows_removed: 0 }, "a name nobody holds");
    const foreign = expectJson(expectStatus(await owner.removeCharacter(other.name), 200, "DELETE another install's character"), "the removal of a foreign character");
    expectAnswer(foreign, { removed: false, parts_removed: 0 }, "another install's character");
    expectNames(await listed(neighbour, "after the foreign removal"), [other.name], "the neighbour keeps its character");

    const removed = expectJson(expectStatus(await owner.removeCharacter(gone.name), 200, "DELETE an owned character"), "the removal");
    expectAnswer(removed, { character: gone.name, removed: true, parts_removed: 1 }, "an owned character");
    expectNames(await listed(owner, "after the removal"), [kept.name], "only the removed character is gone");
    const removedAgain = expectJson(expectStatus(await owner.removeCharacter(gone.name), 200, "the second DELETE of the same character"), "the second removal");
    expectAnswer(removedAgain, { character: gone.name, removed: false, parts_removed: 0, rows_removed: 0 }, "a second removal changes nothing");

    await upload(neighbour, gone, "the freed name taken by another install");
    expectNames(await listed(neighbour, "after taking the freed name"), [gone.name, other.name], "the neighbour holds the freed name");
  } finally {
    expectStatus(await owner.remove(), 200, "DELETE /api/v1/upload of the remove-character install");
    expectStatus(await neighbour.remove(), 200, "DELETE /api/v1/upload of the neighbour install");
  }
}
