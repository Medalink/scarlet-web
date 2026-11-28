import { NAME, STRICT, Skip, WARLOCK } from "../support.mjs";
import { AGED_HOURS, age, owner } from "./account.mjs";
import { browserOf } from "./browser.mjs";

const DARK = "rgb(0, 0, 0)";
const CLEAR = "rgba(0, 0, 0, 0)";
const STACK_CLASSES = ["s1", "s2", "s3", "s4", "s5", "o"];
const REPLAY_MS = 6000;
const STILL_MS = 800;
const QUIET_MS = 400;
const CHARTS_MS = 10_000;

const CHARTS_DRAWN = `document.querySelector("#groups").childElementCount > 0`;

const PROBE = `(() => {
  const plot = document.querySelector("#groups");
  return {
    stacks: [...plot.querySelectorAll("rect.stk")].map((node) => [node.getAttribute("class").replace(/^stk /, ""), getComputedStyle(node).fill]),
    thin: [...document.querySelectorAll(".plot .ln.thin")].map((node) => getComputedStyle(node).strokeWidth),
    swatches: [...document.querySelectorAll(".key li > i")].map((swatch) => [swatch.className, getComputedStyle(swatch).backgroundColor]),
  };
})()`;

/** The stacked bars the sharing-group chart of /admin/ingest drew and the swatches of its key take their colours, so no bar is drawn black and no key shows an empty square. The chart ends on yesterday, so the check first makes the parts of Testa-Fixture 72 hours older and puts them back after. */
export async function adminStacksAndKeysArePainted(ctx) {
  const jar = await owner(ctx);
  await age(ctx, jar, NAME, AGED_HOURS);
  try {
    await readIngestChart(ctx, jar);
  } finally {
    await age(ctx, jar, NAME, -AGED_HOURS);
  }
}

async function readIngestChart(ctx, jar) {
  const tab = await browserOf(ctx).open(`${ctx.base}/admin/ingest`, { width: 1280, height: 800, cookies: jar.entries() });
  try {
    if (!(await tab.evaluate(`Boolean(document.querySelector("#groups"))`))) {
      const off = "/admin/ingest has no sharing-group chart: the development sign-in is not in SCARLET_ADMINS on this server";
      if (STRICT) throw new Error(`${off} (E2E_STRICT=1 means e2e/boot.mjs started it with that setting)`);
      throw new Skip(off);
    }
    await tab.until(CHARTS_DRAWN, CHARTS_MS, "the charts of /admin/ingest were not drawn");
    const read = await tab.evaluate(PROBE);
    const faults = [];
    if (read.stacks.length === 0) faults.push("the sharing-group chart drew no stacked bar although the lane uploaded parts today");
    const fillOf = new Map();
    for (const [name, fill] of read.stacks) {
      if (!fillOf.has(name)) fillOf.set(name, new Set());
      fillOf.get(name).add(fill);
    }
    const black = [...fillOf].filter(([, fills]) => fills.has(DARK)).map(([name]) => name);
    if (black.length > 0) faults.push(`stacked bars of ${black.join(", ")} fill black`);
    const inconsistent = [...fillOf].filter(([, fills]) => fills.size > 1).map(([name]) => name);
    if (inconsistent.length > 0) faults.push(`bars of one stack class differ in colour: ${inconsistent.join(", ")}`);
    const colours = [...fillOf.values()].map((fills) => [...fills][0]);
    if (new Set(colours).size !== colours.length) faults.push(`the drawn stack classes ${[...fillOf.keys()].join(", ")} should differ in colour, saw ${colours.join(" ")}`);
    const unknown = [...fillOf.keys()].filter((name) => !STACK_CLASSES.includes(name));
    if (unknown.length > 0) faults.push(`stacked bars of unknown classes ${unknown.join(", ")}`);
    if (read.thin.length === 0) faults.push("the page drew no thin line");
    const wrongThin = read.thin.filter((width) => width !== "1.4px");
    if (wrongThin.length > 0) faults.push(`a thin line should be 1.4px wide, saw ${wrongThin[0]}`);
    const groups = read.swatches.filter(([name]) => /\bc-/.test(name));
    const unpainted = groups.filter(([, colour]) => colour === CLEAR).map(([name]) => name);
    if (unpainted.length > 0) faults.push(`key swatches with no colour: ${unpainted.join(", ")}`);
    const keyed = groups.map(([name]) => name.match(/\bc-(s\d|o)\b/)?.[1]).filter(Boolean);
    const unkeyed = [...fillOf.keys()].filter((name) => !keyed.includes(name));
    if (unkeyed.length > 0) faults.push(`the key has no swatch for the drawn stacks ${unkeyed.join(", ")}, saw ${JSON.stringify(read.swatches)}`);
    if (faults.length > 0) throw new Error(`/admin/ingest: ${faults.join("; ")}`);
  } finally {
    await tab.close();
  }
}

const RECORDER = `(() => {
  window.__rec = [];
  const snap = () => {
    const root = document.querySelector("[data-replay]");
    if (!root) return null;
    const cells = [...root.querySelectorAll("[data-route] [data-walk] rect")];
    const rule = root.querySelector(".sc-rule60");
    return {
      t: Math.round(performance.now()),
      counts: [...root.querySelectorAll("[data-count]")].map((node) => [Number((node.firstChild?.nodeValue ?? "").replace(/,/g, "")), Number(node.dataset.count)]),
      shown: cells.filter((cell) => cell.getAttribute("visibility") !== "hidden").length,
      cells: cells.length,
      rule: rule ? parseFloat(rule.style.getPropertyValue("--at")) : null,
    };
  };
  const ours = (change) => {
    if (change.type === "characterData") return Boolean(change.target.parentElement?.hasAttribute("data-count"));
    if (change.attributeName === "visibility") return change.target.closest("[data-walk]") !== null;
    return change.target.classList.contains("sc-rule60");
  };
  new MutationObserver((changes) => {
    if (document.readyState !== "loading" && changes.some(ours)) window.__rec.push(snap());
  }).observe(document, { subtree: true, characterData: true, attributes: true, attributeFilter: ["visibility", "style"] });
  window.__snap = snap;
})()`;

const DRAWN = `document.readyState === "complete" && (window.__snap()?.cells ?? 0) > 0`;
const FINISHED = `window.__rec.length > 0 && (() => { const row = window.__rec.at(-1); return row.counts.every(([value, full]) => value === full) && row.shown === row.cells && performance.now() - row.t > ${QUIET_MS}; })()`;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function record(ctx, motion) {
  const tab = await browserOf(ctx).open(`${ctx.base}/up`, { width: 1280, height: 800 });
  try {
    await tab.send("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: motion }] });
    await tab.send("Page.addScriptToEvaluateOnNewDocument", { source: RECORDER });
    await tab.navigate(`${ctx.base}/c/${WARLOCK}`);
    await tab.until(DRAWN, 10_000, `/c/${WARLOCK} drew no walked cell (the head has no [data-replay] route)`);
    if (motion === "reduce") await sleep(STILL_MS);
    else {
      await tab.until(FINISHED, REPLAY_MS, `/c/${WARLOCK}: the head's figures and cells never reached their full values and all cells`).catch(async (error) => {
        throw new Error(`${error.message}, last states ${JSON.stringify(await tab.evaluate("window.__rec.slice(-3)"))}`);
      });
    }
    return { rec: await tab.evaluate("window.__rec"), end: await tab.evaluate("window.__snap()") };
  } finally {
    await tab.close();
  }
}

const climbs = (values) => values.every((value, at) => at === 0 || value >= values[at - 1]);
const isFinished = (row) => row.counts.every(([value, full]) => value === full) && row.shown === row.cells;

/** A character's head plays its history back when the page opens: the figures count up to their full values while the walked cells draw in, and a viewer who asks for reduced motion gets the finished head at once. */
export async function characterPlaysItsHistoryBack(ctx) {
  const at = `/c/${WARLOCK}`;
  const { rec, end } = await record(ctx, "no-preference");
  if (end.counts.length === 0) throw new Error(`${at}: no figure of the head carries a count to play back (no [data-replay] with [data-count])`);
  if (end.cells === 0) throw new Error(`${at}: the head has no walked cells to draw in`);
  const biggest = end.counts.reduce((best, [, target], index) => (target > end.counts[best][1] ? index : best), 0);
  const target = end.counts[biggest][1];
  if (target < 10) throw new Error(`${at}: the largest counted figure is ${target}, too small to see counting`);
  if (rec.length < 2) throw new Error(`${at}: the head changed ${rec.length} times, a replay changes it on every frame`);
  const first = rec[0];
  if (!first.counts.some(([value, full]) => value < full)) throw new Error(`${at}: the replay's first state already shows the full figures ${JSON.stringify(first.counts)}`);
  if (first.shown >= first.cells) throw new Error(`${at}: the replay's first state already draws all ${first.cells} walked cells`);
  if (!isFinished(end)) throw new Error(`${at}: the head should end on its full figures and all cells, saw ${JSON.stringify(end)}`);
  const values = [...new Set(rec.map((row) => row.counts[biggest][0]))];
  if (values.length < 4) throw new Error(`${at}: the figure ${target} should count through several values, saw ${values.join(", ")}`);
  const backwards = end.counts.some((_, index) => !climbs(rec.map((row) => row.counts[index][0]))) || !climbs(rec.map((row) => row.shown)) || !climbs(rec.map((row) => row.rule ?? 0));
  if (backwards) throw new Error(`${at}: the figures, cells and level rule should only rise during the replay, saw ${JSON.stringify(rec.map((row) => [row.counts.map(([value]) => value), row.shown, row.rule]))}`);
  if (end.rule !== null && !(first.rule < end.rule)) throw new Error(`${at}: the level rule should grow from ${first.rule}% to ${end.rule}%`);

  const still = await record(ctx, "reduce");
  if (still.end.counts.length === 0 || still.end.cells === 0) throw new Error(`${at}: the reduced-motion page has no counted figure or walked cell`);
  const moved = [...still.rec, still.end].filter((row) => !isFinished(row) || row.rule !== still.end.rule);
  if (moved.length > 0) throw new Error(`${at}: with reduced motion the head should be finished from the first moment, saw ${JSON.stringify(moved[0])}`);
  if (JSON.stringify(still.end.counts) !== JSON.stringify(end.counts) || still.end.rule !== end.rule || still.end.cells !== end.cells) {
    throw new Error(`${at}: the replay ends on ${JSON.stringify([end.counts, end.rule, end.cells])} but the finished page shows ${JSON.stringify([still.end.counts, still.end.rule, still.end.cells])}`);
  }
}
