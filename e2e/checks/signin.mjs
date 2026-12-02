import crypto from "node:crypto";
import { InstallClient } from "../client.mjs";
import { ECHO, Jar, expectError, expectJson, expectStatus, loadFixture } from "../support.mjs";
import { form, linkToAccount, signIn, tokenIn } from "./pages.mjs";

const HTML = { Accept: "text/html" };
const BATTLENET_ROW = /wire:key="m-battlenet"[\s\S]{0,600}?<\/div>/;

async function postDevelopment(ctx, jar, page, as) {
  const answer = await ctx.http.request("/auth/development", { ...form({ _token: tokenIn(page.text), as }), method: "POST", jar, redirect: "manual" });
  if (answer.status !== 302 || !(answer.headers.get("location") ?? "").endsWith("/account")) {
    throw new Error(`POST /auth/development as=${as}: expected a redirect to /account, saw ${answer.status} ${answer.headers.get("location")}`);
  }
}

async function signInAsSecondBattlenet(ctx, jar) {
  await postDevelopment(ctx, jar, expectStatus(await ctx.http.request("/login", { jar, headers: HTML }), 200, "GET /login"), "battlenet-2");
}

async function linkFirstBattlenet(ctx, jar) {
  await postDevelopment(ctx, jar, expectStatus(await ctx.http.request("/account/api-keys", { jar, headers: HTML }), 200, "GET /account/api-keys"), "battlenet");
}

async function dropBattlenet(ctx, jar) {
  const page = expectStatus(await ctx.http.request("/account/api-keys", { jar, headers: HTML }), 200, "GET /account/api-keys");
  const answer = await ctx.http.request("/auth/development/drop-battlenet", { ...form({ _token: tokenIn(page.text) }), method: "POST", jar, redirect: "manual" });
  if (answer.status !== 302) throw new Error(`POST /auth/development/drop-battlenet: expected a redirect, saw ${answer.status}`);
}

async function holdsBattlenet(ctx, jar) {
  const page = expectStatus(await ctx.http.request("/account", { jar, headers: HTML }), 200, "GET /account");
  const row = page.text.match(BATTLENET_ROW)?.[0];
  if (row === undefined) throw new Error("/account lists no Battle.net sign-in row");
  return row.includes("sc-state on");
}

async function privacyLists(ctx, jar, name) {
  const page = expectStatus(await ctx.http.request("/account/privacy", { jar, headers: HTML }), 200, "GET /account/privacy");
  return page.text.includes(name);
}

/** /login offers Battle.net and no Google, and the Google redirect and callback are 404. */
export async function loginOffersBattlenetAlone(ctx) {
  const login = expectStatus(await ctx.http.request("/login", { headers: HTML }), 200, "GET /login");
  if (/google/i.test(login.text)) throw new Error("/login should not mention Google");
  if (!login.text.includes("Continue with Battle.net")) throw new Error("/login should offer Continue with Battle.net");
  for (const path of ["/auth/google/redirect", "/auth/google/callback?code=x&state=y"]) {
    const answer = await ctx.http.request(path, { headers: HTML, redirect: "manual" });
    if (answer.status !== 404) throw new Error(`GET ${path}: expected 404, saw ${answer.status}`);
  }
  const jar = new Jar();
  await signIn(ctx.http, jar);
  const methods = expectStatus(await ctx.http.request("/account", { jar, headers: HTML }), 200, "GET /account").text;
  if (/google|Unlink/.test(methods)) throw new Error("/account should show no Google row and no Unlink button");
}

/**
 * An install of an account with no Battle.net sign-in (the plain development account) can be linked again by an account
 * that has one, and the characters it sent move along; an install of an account with Battle.net stays with it.
 */
export async function aLinkMovesAnInstallOfAnAccountWithoutBattlenet(ctx) {
  const fixture = loadFixture(ECHO);
  const plain = new Jar();
  const battlenet = new Jar();
  const name = `Mover-${crypto.randomBytes(5).toString("hex").replace(/[0-9]/g, (digit) => "abcdefghij"[digit])}`;
  const app = new InstallClient(ctx.base, `scarlet-web e2e signin ${crypto.randomBytes(6).toString("hex")}`, ctx.http.fetch);
  await signIn(ctx.http, plain);
  const hadBattlenet = await holdsBattlenet(ctx, plain);
  await dropBattlenet(ctx, plain);
  try {
    expectStatus(await app.register(), 201, "POST /api/v1/installs for the signin install");
    await linkToAccount(ctx.http, plain, app);
    expectStatus(await app.manifest(name, fixture.groups, []), 200, "the signin install's manifest");
    if (!(await privacyLists(ctx, plain, name))) throw new Error(`${name} should be on the plain account before the move`);

    await signInAsSecondBattlenet(ctx, battlenet);
    const { code, redeem } = await linkToAccount(ctx.http, battlenet, app);
    const me = expectJson(expectStatus(await app.me(), 200, "GET /api/v1/installs/me"), "installs/me");
    if (me.linked !== true) throw new Error(`the install should be linked after the move, saw ${JSON.stringify(me)}`);
    if (!(await privacyLists(ctx, battlenet, name))) throw new Error(`${name} should move to the account that linked the install`);
    if (await privacyLists(ctx, plain, name)) throw new Error(`${name} should leave the plain account`);

    expectError(await app.linkCode(), 409, "already_linked", "a link code for an install of an account with Battle.net");
    const page = expectStatus(await ctx.http.request(`/link?redeem=${encodeURIComponent(redeem)}`, { jar: plain, headers: HTML }), 200, "GET /link");
    const refused = await ctx.http.request("/link", { ...form({ _token: tokenIn(page.text), code, redeem }), method: "POST", jar: plain, redirect: "manual" });
    const back = new URL(refused.headers.get("location") ?? "/", "http://x");
    const shown = await ctx.http.request(back.pathname + back.search, { jar: plain, headers: HTML });
    if (!shown.text.includes("already linked to another account")) throw new Error(`an install of an account with Battle.net should answer "linked to another account", saw ${shown.text.slice(0, 300)}`);
  } finally {
    await app.remove();
    if (hadBattlenet) await linkFirstBattlenet(ctx, plain);
  }
}

/**
 * Battle.net sign-in and the claim button both ask for `openid wow.profile`, so every sign-in can claim. Where no client id
 * is set, the redirect answers 503 and /login shows the button disabled, and there is no URL to read.
 */
export async function battlenetSignInAsksForTheCharacterList(ctx) {
  const jar = new Jar();
  await signIn(ctx.http, jar);
  for (const [path, who] of [["/auth/battlenet/redirect", new Jar()], ["/auth/battlenet/claim", jar]]) {
    const answer = await ctx.http.request(path, { jar: who, headers: HTML, redirect: "manual" });
    if (answer.status === 503) {
      const login = expectStatus(await ctx.http.request("/login", { headers: HTML }), 200, "GET /login");
      if (!/<button type="button" disabled>(?:(?!<\/button>)[\s\S])*Continue with Battle\.net/.test(login.text)) throw new Error(`GET ${path} answered 503, but /login does not show the Battle.net button disabled`);
      continue;
    }
    if (answer.status !== 302) throw new Error(`GET ${path}: expected a redirect to Battle.net, saw ${answer.status}`);
    const scope = new URL(answer.headers.get("location") ?? "").searchParams.get("scope");
    if (scope !== "openid wow.profile") throw new Error(`GET ${path}: expected scope "openid wow.profile", saw ${JSON.stringify(scope)}`);
  }
}
