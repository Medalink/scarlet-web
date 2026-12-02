import fs from "node:fs";
import path from "node:path";
import { Browser, browserCommand, browserScratch } from "../cdp.mjs";
import { CLASS_CHARACTERS, NAME, PROBE, SHOWN, Skip, WARLOCK, failOn, pool, rollupsRefreshed } from "../support.mjs";

const CLASS_PAGES = Object.values(CLASS_CHARACTERS).map((name) => `/c/${name}`);
const WIDE = ["/", "/stats", "/map", "/camps", "/professions", "/stats/compare", "/professions/fishing", "/professions/mining", "/professions/cooking", "/professions/tailoring", "/leaderboards", "/atlas", "/atlas?view=creatures", "/bounties", `/compare?a=${NAME}&b=${WARLOCK}`, "/compare?class_a=warlock&class_b=mage", "/feats", "/feats/slayer", "/search?q=Testa", `/c/${NAME}`, `/c/${WARLOCK}`, ...CLASS_PAGES, "/spells/2660", "/encounters/1065", "/items/2862", "/talents", "/talents/specs", "/talents/legacy", "/talents/mage/frost", "/download", "/developers"];
const NARROW = ["/", "/stats", "/camps", "/professions/fishing", "/professions/cooking", "/feats", "/feats/slayer", ...CLASS_PAGES, "/spells/2660", "/encounters/1065", "/talents", "/talents/specs", "/talents/legacy", "/talents/mage/frost", "/download", "/developers"];
const TABS = 4;
const SUGGEST_MS = 5000;

export function browserOf(ctx) {
  if (!ctx.browser) throw new Skip("no browser is running: the window check did not pass");
  return ctx.browser;
}

export async function hasNoWindow(ctx) {
  ctx.browser ??= await Browser.start(browserScratch(), browserCommand(ctx.browserPath), (url) => ctx.http.count(url));
  if (process.platform !== "win32") {
    throw new Skip(`the window check reads the Windows window handle; on ${process.platform} the browser starts headless and is not asked`);
  }
  const handle = ctx.browser.windowHandle();
  if (handle !== "0") {
    ctx.browser.stopNow();
    ctx.browser = null;
    throw new Error(`the browser has a window (MainWindowHandle ${handle}); it was stopped at once and no browser check runs`);
  }
}

async function withScreenshot(ctx, tab, label, error) {
  try {
    fs.mkdirSync(ctx.keepDir, { recursive: true });
    const file = path.join(ctx.keepDir, `${label.replace(/[^a-z0-9]+/gi, "-").replace(/^-|-$/g, "")}.png`);
    fs.writeFileSync(file, await tab.screenshot());
    return `${error.message}\n    screenshot: ${file}`;
  } catch {
    return error.message;
  }
}

async function mapArtInstalled(ctx) {
  ctx.mapArt ??= (await ctx.http.request("/map-tiles/manifest.json")).status === 200;
  return ctx.mapArt;
}

export async function mapArtIsServed(ctx) {
  if (await mapArtInstalled(ctx)) return;
  if (process.env.E2E_MAP_ART === "1") throw new Error("the server has map art (E2E_MAP_ART=1), but /map-tiles/manifest.json does not answer 200");
  throw new Skip("this server has no map art (storage/app/maps/manifest.json), so the map art is not checked");
}

function cleanPages(routes, width, strict) {
  return async (ctx) => {
    const browser = browserOf(ctx);
    const ordered = [...routes.filter((route) => !route.startsWith("/professions/")), ...routes.filter((route) => route.startsWith("/professions/"))];
    const problems = await pool(ordered, TABS, async (route) => {
      let tab;
      try {
        if (route.startsWith("/professions/")) await rollupsRefreshed(ctx);
        tab = await browser.open(ctx.base + route, { width, height: width > 600 ? 800 : 844 });
        const found = strict ? [...tab.problems] : [];
        const overflow = await tab.overflow(width);
        if (overflow > 0) found.push(`the page is ${overflow}px wider than the window`);
        if (found.length === 0) return null;
        return `${route} at ${width}: ${await withScreenshot(ctx, tab, `${route === "/" ? "home" : route}-${width}`, new Error(found.join(" | ")))}`;
      } catch (error) {
        return `${route} at ${width}: ${tab ? await withScreenshot(ctx, tab, `${route === "/" ? "home" : route}-${width}`, error) : error.message}`;
      } finally {
        await tab?.close();
      }
    });
    failOn(problems, ordered.length, `pages at ${width} wide`);
  };
}

export const pagesRunClean = cleanPages(WIDE, 1280, true);
export const narrowPagesFit = cleanPages(NARROW, 390, false);

const TITLE = /^(Mon|Tue|Wed|Thu|Fri|Sat|Sun) (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{1,2} \d{4}( \d{1,2}:\d{2}:\d{2} (AM|PM))?$/;
const TEXT = [
  /^(just now|\d+ seconds? ago|\d+ minutes? ago|\d+ hours? ago|yesterday|\d+ days ago|in \d+ (seconds?|minutes?|hours?|days?))$/,
  /^((Mon|Tue|Wed|Thu|Fri|Sat|Sun) )?(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{1,2}( \d{4})?( \d{1,2}:\d{2}(:\d{2})? (AM|PM))?$/,
  /^\d{1,2}:\d{2}(:\d{2})? (AM|PM)$/,
];

export async function datesReadInTheBrowser(ctx) {
  const browser = browserOf(ctx);
  const faults = [];
  for (const route of [`/c/${NAME}`, `/c/${NAME}/sessions/1795000000`]) {
    const tab = await browser.open(ctx.base + route, { width: 1280, height: 800 });
    try {
      const dates = await tab.evaluate(`[...document.querySelectorAll("time[datetime][data-when]")].map((node) => [node.textContent, node.title])`);
      if (dates.length === 0) faults.push(`${route} has no dated element`);
      for (const [text, title] of dates) {
        if (!TEXT.some((shape) => shape.test(text))) faults.push(`${route}: "${text}" is not one of the date forms`);
        if (!TITLE.test(title)) faults.push(`${route}: the hover text "${title}" is not an exact date`);
      }
    } finally {
      await tab.close();
    }
  }
  if (faults.length > 0) throw new Error(faults.join("\n  "));
}

const SLIDE_MS = 10000;
const SINCE = /^Since (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{1,2}, \d{4}$/;

async function slideTo(tab, selector, value) {
  await tab.evaluate(`(() => {
    const range = document.querySelector(${JSON.stringify(selector)});
    range.value = range.max === "0" ? "0" : String(${value === "max" ? "Number(range.max)" : value});
    range.dispatchEvent(new Event("input", { bubbles: true }));
  })()`);
}

/**
 * The personal map's trail slider opens at Full history, asks for `since` a step left and keeps it in the address,
 * and the character page's route card hides its oldest cells a step left; both draw everything again at the right end.
 */
export async function trailSlidersTrimTheTrail(ctx) {
  const browser = browserOf(ctx);
  await rollupsRefreshed(ctx);
  const map = await browser.open(`${ctx.base}/map?character=${NAME}`, { width: 1280, height: 800 });
  try {
    const box = "[data-map-history]";
    await map.until(`!document.querySelector("${box}").hidden`, SLIDE_MS, `/map?character=${NAME} never showed its trail slider (${map.problems.join(" | ") || "no page errors"})`);
    const read = () => map.evaluate(`(() => { const box = document.querySelector("${box}"); const range = box.querySelector("input"); return { value: range.value, max: range.max, label: box.querySelector("output").value, spoken: range.getAttribute("aria-valuetext"), address: location.search }; })()`);
    const opened = await read();
    if (opened.label !== "Full history" || opened.value !== opened.max || opened.spoken !== "Full history") throw new Error(`/map?character=${NAME} should open its trail slider at Full history, saw ${JSON.stringify(opened)}`);
    await slideTo(map, `${box} input`, 0);
    const newest = await read();
    if (!SINCE.test(newest.label) || !/[?&]since=\d{4}-\d{2}-\d{2}/.test(newest.address)) throw new Error(`a step left on /map?character=${NAME} should read "Since <day>" and keep since in the address, saw ${JSON.stringify(newest)}`);
    await map.until(`performance.getEntriesByType("resource").some((entry) => entry.name.includes("/map/trails") && entry.name.includes("since="))`, SLIDE_MS, `/map?character=${NAME} never asked for its trails since a day`);
    await slideTo(map, `${box} input`, "max");
    const back = await read();
    if (back.label !== "Full history" || back.address.includes("since=")) throw new Error(`/map?character=${NAME} back at the right end should read Full history and drop since, saw ${JSON.stringify(back)}`);
    if (map.problems.length > 0) throw new Error(`/map?character=${NAME}: ${map.problems.join(" | ")}`);
  } catch (error) {
    throw new Error(await withScreenshot(ctx, map, "map-trail-slider", error));
  } finally {
    await map.close();
  }

  const page = await browser.open(`${ctx.base}/c/${NAME}`, { width: 1280, height: 1000 });
  try {
    await page.until(`document.querySelector(".rt-history input") !== null`, SLIDE_MS, `/c/${NAME} never showed its route card's trail slider (${page.problems.join(" | ") || "no page errors"})`);
    await page.until(`document.querySelectorAll('[data-route] [visibility="hidden"]').length === 0`, SLIDE_MS, `/c/${NAME} is still drawing its route in`);
    const read = () => page.evaluate(`(() => { const cells = [...document.querySelectorAll("[data-route] [data-walk] rect")]; return { label: document.querySelector(".rt-history output").value, hidden: cells.filter((cell) => cell.style.display === "none").length, cells: cells.length }; })()`);
    const opened = await read();
    if (opened.label !== "Full history" || opened.hidden !== 0) throw new Error(`/c/${NAME} should open its route card at Full history with every cell drawn, saw ${JSON.stringify(opened)}`);
    await slideTo(page, ".rt-history input", 0);
    const newest = await read();
    if (!SINCE.test(newest.label) || newest.hidden === 0 || newest.hidden === newest.cells) throw new Error(`a step left on /c/${NAME} should hide some of its oldest cells and read "Since <day>", saw ${JSON.stringify(newest)}`);
    await slideTo(page, ".rt-history input", "max");
    const back = await read();
    if (back.label !== "Full history" || back.hidden !== 0) throw new Error(`/c/${NAME} back at the right end should draw every cell again, saw ${JSON.stringify(back)}`);
    if (page.problems.length > 0) throw new Error(`/c/${NAME}: ${page.problems.join(" | ")}`);
  } catch (error) {
    throw new Error(await withScreenshot(ctx, page, "route-trail-slider", error));
  } finally {
    await page.close();
  }
}

export async function searchSuggestsWhileTyping(ctx) {
  const browser = browserOf(ctx);
  const tab = await browser.open(ctx.base + "/search", { width: 1280, height: 800 });
  try {
    await tab.evaluate(`document.querySelector("#sq").focus()`);
    await tab.send("Input.insertText", { text: "Testa" });
    await tab.until(
      `[...document.querySelectorAll(".find-opt")].some((option) => option.textContent.includes(${JSON.stringify(SHOWN)}))`,
      SUGGEST_MS,
      `typing Testa into the search box never listed ${SHOWN} in the suggestions (${tab.problems.join(" | ") || "no page errors"})`,
    );
  } catch (error) {
    throw new Error(await withScreenshot(ctx, tab, "search-typing", error));
  } finally {
    await tab.close();
  }
}
