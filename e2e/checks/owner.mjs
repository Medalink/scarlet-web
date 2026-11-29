import { Jar, PROBE, Skip, expectStatus } from "../support.mjs";
import { hasNoWindow } from "./browser.mjs";
import { linkToAccount, signIn } from "./pages.mjs";

const TOAST_MS = 5000;
const HEARD_MS = 10_000;
const OPEN_TOAST = `document.querySelector(".feat-toast")`;
const SERVER_HEARD = `performance.getEntriesByType("resource").some((entry) => entry.initiatorType === "fetch" && entry.name.includes("livewire") && entry.responseEnd > 0)`;

/** Links the lane's install to the account once and lets every owner-lane check await that, so checks running side by side do not race on the link. */
export async function linkedInstall(ctx) {
  ctx.linking ??= (async () => {
    const jar = new Jar();
    await signIn(ctx.http, jar);
    await linkToAccount(ctx.http, jar, ctx.client);
  })();
  await ctx.linking;
}

export async function browserFor(ctx) {
  ctx.browserStart ??= hasNoWindow(ctx).catch((error) => {
    if (!(error instanceof Skip)) throw error;
  });
  await ctx.browserStart;
  if (!ctx.browser) throw new Skip("no browser is running: the window check did not pass");
  return ctx.browser;
}

/**
 * Probe-Lane holds one feat nobody was shown. Its owner gets one toast for it, the server hears which tier showed, and
 * the next load of the page carries no toast. A visitor's page never carries one.
 */
export async function ownerSeesNewFeatOnce(ctx) {
  const route = `/c/${PROBE}`;
  const visitor = expectStatus(await ctx.http.page(route), 200, `GET ${route} as a visitor`);
  if (visitor.text.includes("feat-toast")) throw new Error(`${route} as a visitor carries toast markup`);

  const browser = await browserFor(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  await linkedInstall(ctx);

  const tab = await browser.open(ctx.base + route, { width: 1280, height: 800, cookies: jar.entries() });
  try {
    await tab.until(`${OPEN_TOAST}?.id === "feat-toast-seasoned"`, TOAST_MS, `the owner's ${route} did not show the Seasoned toast (${tab.problems.join(" | ") || "no page errors"})`);
    const said = await tab.evaluate(`${OPEN_TOAST}.innerText.replace(/\\s+/g, " ").trim()`);
    if (!/^Feat earned Seasoned ?Uncommon/.test(said)) throw new Error(`the toast should say "Feat earned Seasoned Uncommon", it says ${JSON.stringify(said)}`);
    await tab.until(SERVER_HEARD, HEARD_MS, "the page did not tell the server which toast showed");

    await tab.navigate(ctx.base + route);
    const left = await tab.evaluate(`[document.querySelectorAll(".feat-toasts").length, document.querySelectorAll(".feat-toast").length].join()`);
    if (left !== "0,0") throw new Error(`after a reload the owner's page should carry no toast stack and no toast (0,0), saw ${left}`);
    if (tab.problems.length > 0) throw new Error(tab.problems.join(" | "));
  } finally {
    await tab.close();
  }
}
