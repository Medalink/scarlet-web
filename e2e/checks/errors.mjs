import fs from "node:fs";
import path from "node:path";
import { InstallClient } from "../client.mjs";
import { EXPECTED, FAULT_READER, FIRST_SESSION, MARKER, SECOND_SESSION } from "../errors-lines.mjs";
import { Jar, STRICT, Skip, expectStatus, loadFixture } from "../support.mjs";
import { upload } from "./goals.mjs";
import { form, linkToAccount, signIn, tokenIn } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const LABEL = "scarlet-web e2e errors install";
const PAGE = "/admin/errors";
const HTML = { Accept: "text/html" };
const SHOT_WIDTHS = [[1280, 900], [390, 844]];
const ERROR_WORDS = [MARKER, "Bags.lua", "Quest.lua", "attempt to index", "bad argument"];

const decode = (text) => text.replaceAll("&lt;", "<").replaceAll("&gt;", ">").replaceAll("&quot;", '"').replaceAll("&#039;", "'").replaceAll("&amp;", "&");
const clean = (html) => decode(textOf(html)).trim();

/**
 * An account that is signed in and is not the admin gets the answer /admin gives it, and /admin/errors gives the same:
 * 404, no cookie, nothing cached, the same page. The account is the development Battle.net identity before any check
 * links it to the development account, so this check runs first, and it drops the identity again so the key checks can link it.
 */
export async function aSignedInNonAdminGetsTheAnswerAdminGivesIt(ctx) {
  const jar = new Jar();
  const login = expectStatus(await ctx.http.request("/login", { jar, headers: HTML }), 200, "GET /login");
  if (!login.text.includes('action="/auth/development"')) {
    if (STRICT) throw new Error("the development sign-in is off, though E2E_STRICT=1 means the server was started with it");
    throw new Skip("the development sign-in is off: set SCARLET_DEV_LOGIN=true in the server's .env");
  }
  const signedIn = await ctx.http.request("/auth/development", { ...form({ _token: tokenIn(login.text), as: "battlenet" }), method: "POST", jar, redirect: "manual" });
  if (signedIn.status !== 302 || !(signedIn.headers.get("location") ?? "").endsWith("/account")) {
    throw new Error(`POST /auth/development as=battlenet: expected a redirect to /account, saw ${signedIn.status} ${signedIn.headers.get("location")}`);
  }

  const admin = await ctx.http.request("/admin", { jar, headers: HTML, redirect: "manual" });
  if (admin.status === 200) throw new Skip("the Battle.net identity is linked to the admin's account, as it is on a server an earlier run left");
  try {
    await refusedLikeAdmin(ctx, jar, admin);
  } finally {
    const settings = await ctx.http.request("/account/api-keys", { jar, headers: HTML });
    const dropped = await ctx.http.request("/auth/development/drop-battlenet", { ...form({ _token: tokenIn(settings.text) }), method: "POST", jar, redirect: "manual" });
    if (dropped.status !== 302) throw new Error(`POST /auth/development/drop-battlenet: expected a redirect that frees the identity for the keys checks, saw ${dropped.status}`);
  }
}

async function refusedLikeAdmin(ctx, jar, admin) {
  const errors = await ctx.http.request(PAGE, { jar, headers: HTML, redirect: "manual" });
  const shape = (answer) => JSON.stringify({
    status: answer.status,
    cookies: answer.headers.getSetCookie().map((cookie) => cookie.split("=")[0]),
    cache: answer.headers.get("cache-control"),
    robots: answer.headers.get("x-robots-tag"),
  });
  if (admin.status !== 404) throw new Error(`/admin for a signed-in account that is not the admin: expected 404, saw ${admin.status}`);
  if (shape(errors) !== shape(admin)) throw new Error(`${PAGE} should answer a signed-in non-admin like /admin does, ${shape(admin)}, saw ${shape(errors)}`);
  if (errors.text !== admin.text) throw new Error(`${PAGE} should show a signed-in non-admin the page /admin shows, which is ${admin.text.length} bytes, saw ${errors.text.length}`);
  if (errors.headers.getSetCookie().length > 0) throw new Error(`${PAGE}: a refused account should get no cookie, saw ${errors.headers.getSetCookie().join(", ")}`);
}

function rowOf(html, one) {
  const code = `<code>${one.place}</code>`;
  const at = html.indexOf(code);
  if (at < 0) throw new Error(`${PAGE}: expected a row for ${one.place}`);
  const start = html.lastIndexOf("<tr", at);
  const stackAt = html.indexOf("Latest stack", at);
  const cells = [...html.slice(start, stackAt).matchAll(/<td[^>]*>([\s\S]*?)<\/td>/g)].map(([, cell]) => clean(cell));
  const stack = clean(html.slice(stackAt, html.indexOf("</details>", stackAt))).replace(/^Latest stack Latest stack, innermost frame first /, "");
  return { cells, stack, at };
}

function expectErrorsPage(html) {
  const figures = clean(html.slice(html.indexOf('aria-label="Totals"'), html.indexOf('id="h-errors"')));
  const totals = EXPECTED.reduce((sum, one) => sum + one.times, 0);
  for (const phrase of ["Errors 3", `Times raised ${totals}`, "Sessions 2", "Characters 1"]) {
    if (!figures.includes(phrase)) throw new Error(`${PAGE}: the figures should read "${phrase}", saw ${figures}`);
  }
  let before = -1;
  for (const one of EXPECTED) {
    const row = rowOf(html, one);
    const [error, kind, times, sessions, characters, versions] = row.cells;
    const wrong = [];
    if (error !== `${one.place} ${one.message}`) wrong.push(`error ${JSON.stringify(error)}`);
    if (kind !== one.kindLabel) wrong.push(`kind ${JSON.stringify(kind)}`);
    if (times !== String(one.times)) wrong.push(`times ${times}, expected the highest count of each session added: ${one.times}`);
    if (sessions !== String(one.sessions)) wrong.push(`sessions ${sessions}`);
    if (characters !== "1") wrong.push(`characters ${characters}`);
    if (versions !== one.versions) wrong.push(`versions ${JSON.stringify(versions)}`);
    if (row.stack !== one.stack) wrong.push(`stack ${JSON.stringify(row.stack)}`);
    if (wrong.length > 0) throw new Error(`${PAGE}: the row of ${one.place} should read ${JSON.stringify(one)}, but has ${wrong.join(", ")}`);
    if (row.at < before) throw new Error(`${PAGE}: ${one.place} is listed above a row that was seen after it; the newest last seen comes first`);
    before = row.at;
  }
  if (html.includes(`<i>${MARKER}tag</i>`) || !html.includes(`&lt;i&gt;${MARKER}tag&lt;/i&gt;`)) throw new Error(`${PAGE}: a tag in an error's text should be printed as text, not as markup`);
}

function expectNoErrorText(what, text) {
  const found = ERROR_WORDS.filter((word) => text.includes(word));
  if (found.length > 0) throw new Error(`${what} shows error text (${found.join(", ")}): ${text.slice(Math.max(0, text.indexOf(found[0]) - 120), text.indexOf(found[0]) + 160)}`);
}

async function shoot(ctx, jar) {
  if (!ctx.browser) return [];
  fs.mkdirSync(ctx.keepDir, { recursive: true });
  const files = [];
  for (const [width, height] of SHOT_WIDTHS) {
    const tab = await ctx.browser.open(ctx.base + PAGE, { width, height, cookies: jar.entries() });
    try {
      const wide = await tab.overflow(width);
      if (wide > 0) throw new Error(`${PAGE} at ${width} is ${wide}px wider than the window`);
      if (tab.problems.length > 0) throw new Error(`${PAGE} at ${width} has problems: ${tab.problems.join(" | ")}`);
      await tab.evaluate('document.querySelectorAll("table.data details").forEach((one) => (one.open = true))');
      const file = path.join(ctx.keepDir, `admin-errors-${width}.png`);
      fs.writeFileSync(file, await tab.screenshot());
      files.push(file);
    } finally {
      await tab.close();
    }
  }
  return files;
}

/**
 * Fault-Reader (e2e/errors-lines.mjs) uploads two sessions with `ER` lines. The admin's /admin/errors lists each error
 * with the highest count of each session added, its sessions, addon versions and the stack of its last line, and prints a
 * tag in an error's text as text; the screenshots at 1280 and 390 are kept in the --keep folder. It runs in the removal lane, after the lane removed the main upload, because removing an install removes every character of its account. No page of the character, the public API
 * with a key or the account that owns it shows any of the text, and the account sees the group only by name and size.
 */
export async function adminReadsTheErrorsAndNoOneElseDoes(ctx) {
  const client = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, "POST /api/v1/installs for the errors install");
  const jar = new Jar();
  const fixture = loadFixture(FAULT_READER);
  try {
    await upload(client, fixture, `the upload of ${FAULT_READER}`);
    await signIn(ctx.http, jar);
    await linkToAccount(ctx.http, jar, client);

    const first = await ctx.http.request("/admin", { jar, headers: HTML });
    if (first.status === 404) {
      const off = "the development account is not in SCARLET_ADMINS on this server";
      if (STRICT) throw new Error(`${off} (E2E_STRICT=1 means e2e/boot.mjs started it with that setting)`);
      throw new Skip(off);
    }
    const answer = expectStatus(await ctx.http.request(PAGE, { jar, headers: HTML }), 200, `GET ${PAGE} as the admin`);
    const cache = answer.headers.get("cache-control") ?? "";
    if (!cache.includes("no-store") || !cache.includes("private")) throw new Error(`${PAGE}: expected Cache-Control private, no-store, saw ${cache}`);
    if (!(answer.headers.get("x-robots-tag") ?? "").includes("noindex")) throw new Error(`${PAGE}: expected X-Robots-Tag noindex`);
    expectErrorsPage(answer.text);
    if (!answer.text.includes('href="/admin/errors"') || !clean(answer.text).includes("Ingest Errors")) throw new Error(`${PAGE}: the admin nav should list Errors after Ingest`);
    const nav = expectStatus(await ctx.http.request("/admin", { jar, headers: HTML }), 200, "GET /admin as the admin");
    if (!nav.text.includes('href="/admin/errors"')) throw new Error("/admin: the admin nav should link to /admin/errors");

    expectStatus(await client.request("DELETE", "/api/v1/upload/groups/errors"), 200, "DELETE groups/errors");
    const removed = expectStatus(await ctx.http.request(PAGE, { jar, headers: HTML }), 200, `GET ${PAGE} once the errors group is removed`);
    expectNoErrorText(`${PAGE} once the errors group is removed`, removed.text);
    expectStatus(await client.manifest(fixture.name, fixture.groups, fixture.manifest.parts), 409, "the manifest of an install whose errors group was removed");
    expectStatus(await client.request("PUT", "/api/v1/upload/groups/errors"), 200, "PUT groups/errors");
    await upload(client, fixture, "the errors group sent again");
    expectErrorsPage(expectStatus(await ctx.http.request(PAGE, { jar, headers: HTML }), 200, `GET ${PAGE} once the errors group is back`).text);

    const pages = [`/c/${FAULT_READER}`, `/c/${FAULT_READER}/sessions/${FIRST_SESSION}`, `/c/${FAULT_READER}/sessions/${SECOND_SESSION}`];
    const owned = ["/account", "/account/privacy", "/account/storage", "/account/storage/history", "/account/api-keys", "/professions?scope=mine", "/camps?scope=mine", "/map?scope=mine", "/feats?scope=mine", ...pages];
    const seen = [];
    for (const route of pages) {
      const visitor = await ctx.http.request(route, { headers: HTML });
      if (visitor.status === 200) seen.push(route);
      expectNoErrorText(`${route} for a visitor`, visitor.text);
      const origin = await ctx.http.page(route);
      expectNoErrorText(`${route} read at the origin`, origin.text);
    }
    if (!seen.includes(pages[0])) throw new Error(`${pages[0]} should be a public page for a visitor, so the check reads what a visitor reads`);
    for (const route of owned) {
      const own = await ctx.http.request(route, { jar, headers: HTML });
      if (route.startsWith("/account")) expectStatus(own, 200, `GET ${route} as the owner`);
      expectNoErrorText(`${route} for the owner`, own.text);
    }
    const storage = (await ctx.http.request("/account/storage", { jar, headers: HTML })).text;
    if (!clean(storage).includes("Scarlet errors")) throw new Error("/account/storage should list the Scarlet errors group among the groups it holds");
    const privacy = (await ctx.http.request("/account/privacy", { jar, headers: HTML })).text;
    if (!clean(privacy).includes("Scarlet errors") || !clean(privacy).includes("Only the site's admin sees them")) throw new Error("/account/privacy should list the Scarlet errors switch and say who sees what it holds");

    const api = `/api/v1/public/characters/${FAULT_READER}`;
    const routes = [api, `${api}/sessions`, `${api}/sessions/${FIRST_SESSION}`, `${api}/sessions/${SECOND_SESSION}`, ...["levelling", "xp", "deaths", "dungeons", "activity", "sessions"].map((series) => `${api}/series/${series}`)];
    expectStatus(await ctx.http.api(api), 200, `GET ${api} with a key`);
    for (const route of routes) expectNoErrorText(`GET ${route} with an API key`, (await ctx.http.api(route)).text);

    const files = await shoot(ctx, jar);
    if (files.length > 0) console.log(`  screenshots: ${files.join(", ")}`);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the errors install");
  }
}
