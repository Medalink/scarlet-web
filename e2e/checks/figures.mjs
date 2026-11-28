import { Jar, STRICT, Skip, WARLOCK } from "../support.mjs";
import { browserOf } from "./browser.mjs";
import { signIn } from "./pages.mjs";

const PLAY_MS = 4500;
const DARK = "rgb(0, 0, 0)";
const CLEAR = "rgba(0, 0, 0, 0)";

const PROBE = `(() => {
  const plot = document.querySelector("#groups");
  if (!plot) return null;
  const paint = (name, className) => {
    const node = document.createElementNS("http://www.w3.org/2000/svg", name);
    node.setAttribute("class", className);
    plot.append(node);
    const style = getComputedStyle(node);
    const read = { fill: style.fill, stroke: style.stroke, width: style.strokeWidth };
    node.remove();
    return read;
  };
  return {
    stacks: ["stk s1", "stk s2", "stk s3", "stk s4", "stk s5", "stk o"].map((name) => paint("rect", name).fill),
    bar: paint("rect", "bar").fill,
    flatBar: paint("rect", "bar t").fill,
    thin: paint("polyline", "ln b thin").width,
    swatches: [...document.querySelectorAll(".key li > i")].map((swatch) => [swatch.className, getComputedStyle(swatch).backgroundColor]),
  };
})()`;

/** The stacked bars of the admin charts and the swatches of their keys take their colours, so no bar is drawn black and no key shows an empty square. */
export async function adminStacksAndKeysArePainted(ctx) {
  const browser = browserOf(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  const tab = await browser.open(`${ctx.base}/admin/ingest`, { width: 1280, height: 800, cookies: jar.entries() });
  try {
    const read = await tab.evaluate(PROBE);
    if (read === null) {
      const off = "/admin/ingest has no sharing-group chart: the development sign-in is not in SCARLET_ADMINS on this server";
      if (STRICT) throw new Error(`${off} (E2E_STRICT=1 means e2e/boot.mjs started it with that setting)`);
      throw new Skip(off);
    }
    const faults = [];
    const black = read.stacks.map((fill, at) => (fill === DARK ? ["s1", "s2", "s3", "s4", "s5", "o"][at] : null)).filter(Boolean);
    if (black.length > 0) faults.push(`stacked bars of ${black.join(", ")} fill black`);
    if (new Set(read.stacks).size !== read.stacks.length) faults.push(`the six stack colours should differ, saw ${read.stacks.join(" ")}`);
    if (read.flatBar === read.bar) faults.push(`a bar with the t class should be drawn in the text colour, not the accent ${read.bar}`);
    if (read.thin !== "1.4px") faults.push(`a thin line should be 1.4px wide, saw ${read.thin}`);
    const groups = read.swatches.filter(([name]) => /\bc-/.test(name));
    const unpainted = groups.filter(([, colour]) => colour === CLEAR).map(([name]) => name);
    if (unpainted.length > 0) faults.push(`key swatches with no colour: ${unpainted.join(", ")}`);
    if (groups.length < 6) faults.push(`the sharing-group key should have six swatches, saw ${JSON.stringify(read.swatches)}`);
    if (faults.length > 0) throw new Error(`/admin/ingest: ${faults.join("; ")}`);
  } finally {
    await tab.close();
  }
}

const SAMPLER = `(() => {
  window.__log = [];
  window.__done = false;
  const read = () => {
    const head = document.querySelector("[data-replay]");
    const walk = head ? [...head.querySelectorAll("[data-route] [data-walk] rect")] : [];
    return {
      t: Math.round(performance.now()),
      counts: head ? [...head.querySelectorAll("[data-count]")].map((node) => [Number((node.firstChild?.nodeValue ?? "").replace(/,/g, "")), Number(node.dataset.count)]) : [],
      shown: walk.filter((cell) => getComputedStyle(cell).visibility !== "hidden").length,
      cells: walk.length,
    };
  };
  const tick = () => {
    window.__log.push(read());
    if (performance.now() < ${PLAY_MS}) requestAnimationFrame(tick);
    else window.__done = true;
  };
  requestAnimationFrame(tick);
})()`;

async function watch(ctx, motion) {
  const tab = await browserOf(ctx).open(`${ctx.base}/up`, { width: 1280, height: 800 });
  try {
    await tab.send("Emulation.setEmulatedMedia", { features: [{ name: "prefers-reduced-motion", value: motion }] });
    await tab.send("Page.addScriptToEvaluateOnNewDocument", { source: SAMPLER });
    await tab.navigate(`${ctx.base}/c/${WARLOCK}`);
    await tab.until("window.__done === true", PLAY_MS + 5000, `the page of ${WARLOCK} did not finish its ${PLAY_MS / 1000} s of samples`);
    return await tab.evaluate("window.__log");
  } finally {
    await tab.close();
  }
}

/** A character's head plays its history back when the page opens: the figures count up to their full values while the walked cells draw in, and a viewer who asks for reduced motion gets the finished head at once. */
export async function characterPlaysItsHistoryBack(ctx) {
  const played = (await watch(ctx, "no-preference")).filter((row) => row.counts.length > 0);
  if (played.length === 0) throw new Error(`/c/${WARLOCK}: no figure of the head carries a count to play back (no [data-replay] with [data-count])`);
  const last = played.at(-1);
  const biggest = last.counts.reduce((best, [, target], at) => (target > last.counts[best][1] ? at : best), 0);
  const values = [...new Set(played.map((row) => row.counts[biggest][0]))];
  const target = last.counts[biggest][1];
  if (target < 10) throw new Error(`/c/${WARLOCK}: the largest counted figure is ${target}, too small to see counting`);
  if (played[0].counts.every(([value, full]) => value >= full)) throw new Error(`/c/${WARLOCK}: the first frame already shows the full figures ${JSON.stringify(played[0].counts)}`);
  if (values.length < 4) throw new Error(`/c/${WARLOCK}: the figure ${target} should count through several values, saw ${values.join(", ")}`);
  if (!last.counts.every(([value, full]) => value === full)) throw new Error(`/c/${WARLOCK}: the figures should end on their full values, saw ${JSON.stringify(last.counts)}`);
  if (last.cells === 0) throw new Error(`/c/${WARLOCK}: the head has no walked cells to draw in`);
  if (played[0].shown >= last.cells) throw new Error(`/c/${WARLOCK}: the walked cells should draw in, but all ${last.cells} show on the first frame`);
  if (last.shown !== last.cells) throw new Error(`/c/${WARLOCK}: the walk should end with all ${last.cells} cells drawn, saw ${last.shown}`);

  const still = (await watch(ctx, "reduce")).filter((row) => row.counts.length > 0);
  if (still.length === 0) throw new Error(`/c/${WARLOCK}: the reduced-motion page has no counted figure`);
  const moved = still.filter((row) => row.counts.some(([value, full]) => value !== full) || row.shown !== row.cells);
  if (moved.length > 0) throw new Error(`/c/${WARLOCK}: with reduced motion every frame should be the finished head, saw ${JSON.stringify(moved[0])}`);
}
