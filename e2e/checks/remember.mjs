import { Jar, Skip, expectStatus } from "../support.mjs";
import { form, signIn, tokenIn } from "./pages.mjs";

const REMEMBER_MINUTES = 60 * 24 * 30;
const TOLERANCE_MS = 10 * 60_000;
const REAL_REMEMBER_COOKIE = /^(remember_web_[0-9a-f]{40})=([^;]*)/;
const PUBLIC_ROUTES = ["/", "/stats", "/professions/fishing", "/camps"];
const EDGE_CACHE_CONTROL = /^max-age=0, public, s-maxage=60, stale-while-revalidate=\d+$/;
const HTML = { Accept: "text/html" };

function rememberCookieOf(answer) {
  const line = answer.headers.getSetCookie().find((cookie) => REAL_REMEMBER_COOKIE.test(cookie));
  if (!line) return null;
  const [, name, value] = line.match(REAL_REMEMBER_COOKIE);
  return { line, name, value };
}

function attribute(line, name) {
  return line.split(";").slice(1).map((part) => part.trim()).find((part) => part.toLowerCase().startsWith(`${name.toLowerCase()}=`))?.split("=").slice(1).join("=");
}

function requireSignedIn(ctx) {
  if (!ctx.remembered) throw new Skip("the sign-in check did not leave a remember cookie");
  return ctx.remembered;
}

function readAccountWith(ctx, cookies) {
  return ctx.http.request("/account", { headers: { ...HTML, Cookie: cookies }, redirect: "manual" });
}

function expectClosed(answer, what) {
  const location = answer.headers.get("location") ?? "";
  if (answer.status !== 302 || new URL(location, "http://x").pathname !== "/login") {
    throw new Error(`${what}: expected a redirect to /login, saw ${answer.status} ${location}: ${answer.text.slice(0, 300)}`);
  }
}

/** The development sign-in the pages lane made, or one of its own where that lane did not run. */
async function developmentSignIn(ctx) {
  if (ctx.signInAnswer) return ctx.signInAnswer;
  return signIn(ctx.http, new Jar());
}

/** The development sign-in sets an HttpOnly remember cookie that lasts 30 days. */
export async function signInSetsRememberCookie(ctx) {
  const answer = await developmentSignIn(ctx);
  const cookie = rememberCookieOf(answer);
  if (!cookie) throw new Error(`POST /auth/development set no remember_web_ cookie: ${answer.headers.getSetCookie().join(" | ")}`);

  const problems = [];
  if (!/;\s*httponly/i.test(cookie.line)) problems.push(`not HttpOnly (${cookie.line})`);
  const sent = new Date(answer.headers.get("date") ?? Date.now()).getTime();
  const expires = Date.parse(attribute(cookie.line, "expires") ?? "");
  const wanted = sent + REMEMBER_MINUTES * 60_000;
  if (Number.isNaN(expires) || Math.abs(expires - wanted) > TOLERANCE_MS) problems.push(`expires ${attribute(cookie.line, "expires")}, wanted about ${new Date(wanted).toUTCString()}`);
  const maxAge = Number(attribute(cookie.line, "max-age"));
  if (Math.abs(maxAge - REMEMBER_MINUTES * 60) > TOLERANCE_MS / 1000) problems.push(`Max-Age ${maxAge}, wanted about ${REMEMBER_MINUTES * 60}`);
  if (problems.length > 0) throw new Error(`the remember cookie ${cookie.name}: ${problems.join(", ")}`);
  ctx.remembered = cookie;
}

/** With the session cookie gone, the remember cookie alone still opens /account. */
export async function rememberCookieAloneSignsIn(ctx) {
  const remembered = requireSignedIn(ctx);
  const answer = await readAccountWith(ctx, `${remembered.name}=${remembered.value}`);
  expectStatus(answer, 200, "GET /account with only the remember cookie");
  if (!answer.text.includes('action="/logout"')) throw new Error(`the remember cookie alone should open the signed-in /account, saw ${answer.text.slice(0, 300)}`);
  const jar = new Jar();
  jar.store(answer);
  remembered.reopened = { jar, token: tokenIn(answer.text) };
}

/** Signing out clears the remember cookie, and the old cookie no longer signs in. */
export async function signOutEndsTheRememberedSignIn(ctx) {
  const remembered = requireSignedIn(ctx);
  if (!remembered.reopened) throw new Skip("the remember cookie did not open /account");
  const { jar, token } = remembered.reopened;
  const sent = form({ _token: token });
  const out = await ctx.http.request("/logout", { ...sent, headers: { ...sent.headers, Cookie: `${jar.header()}; ${remembered.name}=${remembered.value}` }, method: "POST", redirect: "manual" });
  expectStatus(out, 302, "POST /logout");
  const cleared = out.headers.getSetCookie().find((line) => line.startsWith(`${remembered.name}=`));
  if (!cleared) throw new Error(`POST /logout did not clear ${remembered.name}: ${out.headers.getSetCookie().join(" | ")}`);
  const gone = Date.parse(attribute(cleared, "expires") ?? "") <= Date.now() || attribute(cleared, "max-age") === "0";
  if (!gone || cleared.startsWith(`${remembered.name}=${remembered.value}`)) throw new Error(`POST /logout should expire ${remembered.name}, it sent ${cleared}`);

  const replay = await readAccountWith(ctx, `${remembered.name}=${remembered.value}`);
  expectClosed(replay, "GET /account replaying the old remember cookie after sign-out");
}

/** A visitor with no cookies reads the public pages, and they keep the edge cache headers and set no cookie. */
export async function visitorKeepsTheEdgeCache(ctx) {
  const problems = [];
  for (const route of PUBLIC_ROUTES) {
    const answer = await ctx.http.request(route, { headers: HTML });
    if (answer.status !== 200) {
      problems.push(`${route}: expected 200, saw ${answer.status}`);
      continue;
    }
    const cacheControl = answer.headers.get("cache-control") ?? "";
    if (!EDGE_CACHE_CONTROL.test(cacheControl)) problems.push(`${route}: Cache-Control ${JSON.stringify(cacheControl)}`);
    if (answer.headers.getSetCookie().length > 0) problems.push(`${route}: Set-Cookie ${answer.headers.getSetCookie().join(", ")}`);
  }
  if (problems.length > 0) throw new Error(problems.join("\n"));
}
