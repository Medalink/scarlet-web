import crypto from "node:crypto";
import { InstallClient, xorDigest } from "../client.mjs";
import { ENCOUNTER, HIDDEN } from "../fight-lines.mjs";
import { ECHO, Jar, expectError, expectJson, expectStatus, loadFixture } from "../support.mjs";
import { linkToAccount } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const PRIVACY = "/account/privacy";
const COMPONENT = "account.claims";
const FIRST = "battlenet";
const SECOND = "battlenet-2";
const HIDDEN_ID = 167772164;
const HIDDEN_WRONG_ID = 167772165;
const UNSEEN = "Claimed-Nobody";
const UNSEEN_ID = 167772200;
const LABEL_PLAYER = "a player";
const LINKED_LABEL = "scarlet-web e2e claims linked install";
const STRANGER_LABEL = "scarlet-web e2e claims stranger install";
const FORM = { "Content-Type": "application/x-www-form-urlencoded", Accept: "text/html" };
const shown = (name) => name.replace("-", " ");
const CLAIM_ROW = /wire:key="c-(\d+)"><b>(?:<!--\[if BLOCK\]><!\[endif\]-->)?([^<]+)/g;

const tokenIn = (html) => {
  const token = html.match(/name="_token" value="([^"]+)"/)?.[1] ?? html.match(/data-csrf="([^"]+)"/)?.[1];
  if (!token) throw new Error(`the page carries no CSRF token to send back: ${html.slice(0, 200)}`);
  return token;
};

async function signInAs(ctx, jar, as) {
  const login = expectStatus(await ctx.http.request("/login", { jar, headers: { Accept: "text/html" } }), 200, "GET /login");
  const body = new URLSearchParams({ _token: tokenIn(login.text), as }).toString();
  const answer = await ctx.http.request("/auth/development", { method: "POST", headers: FORM, body, jar, redirect: "manual" });
  if (answer.status !== 302 || !(answer.headers.get("location") ?? "").endsWith("/account")) {
    throw new Error(`POST /auth/development as=${as}: expected a redirect to /account, saw ${answer.status} ${answer.headers.get("location")}: ${answer.text.slice(0, 200)}`);
  }
}

async function claim(ctx, jar, characters) {
  const page = expectStatus(await ctx.http.request(PRIVACY, { jar, headers: { Accept: "text/html" } }), 200, `GET ${PRIVACY}`);
  const answer = await ctx.http.request("/auth/development/claim", {
    method: "POST",
    jar,
    headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": tokenIn(page.text) },
    body: JSON.stringify({ characters }),
  });
  return expectJson(expectStatus(answer, 200, "POST /auth/development/claim"), "the claim answer").claimed;
}

async function listed(ctx, jar) {
  const page = expectStatus(await ctx.http.request(PRIVACY, { jar, headers: { Accept: "text/html" } }), 200, `GET ${PRIVACY}`);
  return new Map([...page.text.matchAll(CLAIM_ROW)].map(([, id, name]) => [name, Number(id)]));
}

async function switchState(ctx, jar, name) {
  const page = expectStatus(await ctx.http.request(PRIVACY, { jar, headers: { Accept: "text/html" } }), 200, `GET ${PRIVACY}`);
  const id = (await listed(ctx, jar)).get(name);
  const row = page.text.split(`wire:key="c-${id}"`)[1]?.split("sc-set-row")[0] ?? "";
  const input = row.match(/<input[^>]*type="checkbox"[^>]*>/)?.[0] ?? "";
  return { state: row.match(/class="sc-state[^"]*">([^<]+)</)?.[1], on: /\schecked/.test(input), label: input.match(/aria-label="([^"]+)"/)?.[1], body: row.includes("Off: other players") };
}

async function setHidden(ctx, jar, name, hidden) {
  const id = (await listed(ctx, jar)).get(name);
  if (id === undefined) throw new Error(`the privacy page lists no claim of ${name} to switch`);
  const page = expectStatus(await ctx.http.request(PRIVACY, { jar, headers: { Accept: "text/html" } }), 200, `GET ${PRIVACY}`);
  const csrf = page.text.match(/data-csrf="([^"]+)"/)?.[1];
  const uri = page.text.match(/data-update-uri="([^"]+)"/)?.[1];
  const snapshot = [...page.text.matchAll(/wire:snapshot="([^"]+)"/g)]
    .map(([, text]) => text.replaceAll("&quot;", '"').replaceAll("&#039;", "'").replaceAll("&amp;", "&"))
    .find((text) => text.includes(`"${COMPONENT}"`));
  if (!csrf || !uri || !snapshot) throw new Error(`${PRIVACY} does not carry the ${COMPONENT} component`);
  const answer = await ctx.http.request(new URL(uri, "http://local.invalid").pathname, {
    method: "POST",
    jar,
    headers: { "Content-Type": "application/json", "X-Livewire": "1", Accept: "application/json" },
    body: JSON.stringify({ _token: csrf, components: [{ snapshot, updates: {}, calls: [{ path: "", method: "setShown", params: [id, !hidden] }] }] }),
  });
  expectStatus(answer, 200, `the Livewire call setShown of ${name}`);
}

async function bossFight(ctx) {
  const page = expectStatus(await ctx.http.page(`/encounters/${ENCOUNTER}`), 200, `GET /encounters/${ENCOUNTER}`);
  const ids = [...new Set([...page.text.matchAll(/href="\/fights\/(\d+)"/g)].map(([, id]) => id))];
  if (ids.length !== 1) throw new Error(`/encounters/${ENCOUNTER} should list the one boss fight, saw ${JSON.stringify(ids)}`);
  return `/fights/${ids[0]}`;
}

async function fightText(ctx, route) {
  const page = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  return { html: page.text, text: textOf(page.text) };
}

async function forgetAll(ctx, jars) {
  for (const jar of jars) await claim(ctx, jar, []);
}

/**
 * A claimed name that the player hides leaves the pages of other players: its player page is a 404 and the boss fight it
 * fought shows "a player", with no name and no link, and still counts its 18,000 damage. A claim whose id is not the tail of
 * the log's GUID hides the name too, since a log's GUID is its uploader's word, and showing the name brings the page back.
 */
export async function aHiddenClaimedNameLeavesTheFightAndThePlayerPage(ctx) {
  const jar = new Jar();
  await signInAs(ctx, jar, FIRST);
  const route = await bossFight(ctx);
  try {
    expectStatus(await ctx.http.page(`/players/${HIDDEN}`), 200, `GET /players/${HIDDEN} before any claim`);
    const before = await fightText(ctx, route);
    if (!before.text.includes(shown(HIDDEN)) || !before.html.includes(`href="/players/${HIDDEN}"`)) throw new Error(`${route} should name ${shown(HIDDEN)} before any claim`);

    if ((await claim(ctx, jar, [{ id: HIDDEN_WRONG_ID, name: HIDDEN }])) !== 1) throw new Error("the claim of one character should say it claimed 1");
    const fresh = await switchState(ctx, jar, HIDDEN);
    if (fresh.state !== "Shown" || !fresh.on || !fresh.body || !String(fresh.label).startsWith("Show ")) throw new Error(`a new claim should read Shown with its switch on, a Show label and the visible Off line, saw ${JSON.stringify(fresh)}`);
    await setHidden(ctx, jar, HIDDEN, true);
    const wrong = await fightText(ctx, route);
    if (wrong.text.includes(shown(HIDDEN))) throw new Error(`${route} should hide ${shown(HIDDEN)} even when the claim's id is not the tail of the log's GUID`);

    await claim(ctx, jar, [{ id: HIDDEN_ID, name: HIDDEN }]);
    await setHidden(ctx, jar, HIDDEN, true);
    expectStatus(await ctx.http.page(`/players/${HIDDEN}`), 404, `GET /players/${HIDDEN} while hidden`);
    const off = await switchState(ctx, jar, HIDDEN);
    if (off.state !== "Hidden" || off.on) throw new Error(`a hidden claim should read Hidden with its switch off, saw ${JSON.stringify(off)}`);
    const hidden = await fightText(ctx, route);
    if (hidden.text.includes(shown(HIDDEN))) throw new Error(`${route} should not print ${shown(HIDDEN)} while hidden`);
    if (hidden.html.includes(`/players/${HIDDEN}`)) throw new Error(`${route} should not link /players/${HIDDEN} while hidden`);
    if (!hidden.text.includes(LABEL_PLAYER)) throw new Error(`${route} should print "${LABEL_PLAYER}" in place of the hidden name`);
    if (!hidden.text.includes("18,000")) throw new Error(`${route} should still show the 18,000 damage of the hidden player`);

    await setHidden(ctx, jar, HIDDEN, false);
    expectStatus(await ctx.http.page(`/players/${HIDDEN}`), 200, `GET /players/${HIDDEN} after it is shown again`);
    const back = await fightText(ctx, route);
    if (!back.text.includes(shown(HIDDEN)) || !back.html.includes(`href="/players/${HIDDEN}"`)) throw new Error(`${route} should name ${shown(HIDDEN)} again once it is shown`);
  } finally {
    await forgetAll(ctx, [jar]);
  }
  expectStatus(await ctx.http.page(`/players/${HIDDEN}`), 200, `GET /players/${HIDDEN} with no claim`);
}

/** A second account that claims a name the first one holds takes it, and the first account's claim of it is gone. */
export async function aSecondAccountsClaimMovesTheName(ctx) {
  const first = new Jar();
  const second = new Jar();
  await signInAs(ctx, first, FIRST);
  await signInAs(ctx, second, SECOND);
  const holders = async () => `first ${(await listed(ctx, first)).has(UNSEEN)}, second ${(await listed(ctx, second)).has(UNSEEN)}`;
  try {
    await claim(ctx, first, [{ id: UNSEEN_ID, name: UNSEEN }]);
    if ((await holders()) !== "first true, second false") throw new Error(`only the first account should hold ${UNSEEN}, saw ${await holders()}`);
    await claim(ctx, second, [{ id: UNSEEN_ID, name: UNSEEN }]);
    if ((await holders()) !== "first false, second true") throw new Error(`the second account's claim should move ${UNSEEN} off the first, saw ${await holders()}`);
    await claim(ctx, first, []);
    if ((await holders()) !== "first false, second true") throw new Error(`an empty claim list of the first account should not take ${UNSEEN} from the second, saw ${await holders()}`);
  } finally {
    await forgetAll(ctx, [first, second]);
  }
}

/**
 * A claimed name may be uploaded only by an install of the claimant's account: an install of nobody's account is refused with
 * 409 name_held, an install of the claimant's account is not, and the claim moving to another account turns the first away.
 */
export async function anInstallOfAnotherAccountCannotUploadAClaimedName(ctx) {
  const fixture = loadFixture(ECHO);
  const ids = fixture.ids;
  const ask = (app) => app.sync(UNSEEN, fixture.groups, ids.length, xorDigest(ids));
  const first = new Jar();
  const second = new Jar();
  await signInAs(ctx, first, FIRST);
  await signInAs(ctx, second, SECOND);
  const linked = new InstallClient(ctx.base, LINKED_LABEL, ctx.http.fetch);
  const stranger = new InstallClient(ctx.base, STRANGER_LABEL, ctx.http.fetch);
  try {
    for (const app of [linked, stranger]) {
      const registered = await app.register();
      if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, "POST /api/v1/installs for a claims install");
    }
    const me = expectJson(expectStatus(await linked.me(), 200, "GET /api/v1/installs/me"), "installs/me");
    if (me.linked !== true) await linkToAccount(ctx.http, first, linked);

    await claim(ctx, first, [{ id: UNSEEN_ID, name: UNSEEN }]);
    expectError(await ask(stranger), 409, "name_held", `an install of nobody's account syncing the claimed ${UNSEEN}`);
    const own = await ask(linked);
    if (own.status === 409) throw new Error(`an install of the claimant's account should not be refused ${UNSEEN}, saw ${own.text.slice(0, 200)}`);

    await claim(ctx, second, [{ id: UNSEEN_ID, name: UNSEEN }]);
    expectError(await ask(linked), 409, "name_held", `an install of the account that lost the claim syncing ${UNSEEN}`);
  } finally {
    await forgetAll(ctx, [first, second]);
  }
}

/**
 * A new player's app uploads before they sign in, so the claim at their first sign-in takes the name from their own unlinked
 * install, which then holds no character. Once they link it, its next manifest is answered and the install holds the
 * character again, on the claimant's account.
 */
export async function anUnlinkedInstallGetsItsClaimedNameBackOnceLinked(ctx) {
  const fixture = loadFixture(ECHO);
  const name = `Newcomer-${crypto.randomBytes(5).toString("hex").replace(/[0-9]/g, (digit) => "abcdefghij"[digit])}`;
  const jar = new Jar();
  const app = new InstallClient(ctx.base, `scarlet-web e2e claims newcomer ${crypto.randomBytes(6).toString("hex")}`, ctx.http.fetch);
  const held = async () => expectJson(expectStatus(await app.me(), 200, "GET /api/v1/installs/me"), "installs/me").characters;
  try {
    expectStatus(await app.register(), 201, "POST /api/v1/installs for the newcomer install");
    expectStatus(await app.manifest(name, fixture.groups, []), 200, `the newcomer install's manifest of ${name}`);
    if ((await held()) !== 1) throw new Error(`the newcomer install should hold ${name} before the claim`);

    await signInAs(ctx, jar, SECOND);
    await claim(ctx, jar, [{ id: UNSEEN_ID + 1, name }]);
    if ((await held()) !== 0) throw new Error(`the claim should take ${name} from the unlinked install`);

    await linkToAccount(ctx.http, jar, app);
    expectStatus(await app.manifest(name, fixture.groups, []), 200, `the linked newcomer install's manifest of ${name}`);
    if ((await held()) !== 1) throw new Error(`the linked install should hold ${name} again after its manifest`);
    if (!(await listed(ctx, jar)).has(name)) throw new Error(`${name} should stay claimed by the account`);
  } finally {
    await forgetAll(ctx, [jar]);
    await app.remove();
  }
}
