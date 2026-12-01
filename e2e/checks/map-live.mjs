import fs from "node:fs";
import { createHash } from "node:crypto";
import { Skip } from "../support.mjs";
import { browserOf } from "./browser.mjs";

const DETAIL = /\/map-tiles\/detail\/(manifest\.json|[0-9]+\.[0-9a-f]{16}\.bin)$/;
const MAP = 1429;
const ELWYNN = [0.7338, 0.6374];
const WORLD = [1002, 668];
const DOUBLING = 57.76;
const FILE = new URL("../map-detail/1429.bin", import.meta.url);

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const base64 = (bytes) => Buffer.from(bytes).toString("base64");

function fixture() {
  const bytes = fs.readFileSync(FILE);
  const name = `${MAP}.${createHash("sha256").update(bytes).digest("hex").slice(0, 16)}.bin`;
  const manifest = { format: 1, maps: { [MAP]: { bytes: bytes.length, sha256: createHash("sha256").update(bytes).digest("hex"), continent: 0, file: name } } };
  return { bytes, name, manifest: JSON.stringify(manifest) };
}

async function openWithDetail(ctx, answer, { failWorker = false } = {}) {
  const tab = await browserOf(ctx).open(`${ctx.base}/up`, { width: 1280, height: 900 });
  const asked = { manifest: 0, file: 0, failures: [] };
  await tab.send("Fetch.enable", { patterns: [{ urlPattern: "*/map-tiles/detail/*" }, ...(failWorker ? [{ urlPattern: "*live-worker*" }] : [])] });
  tab.on("Fetch.requestPaused", async ({ requestId, request }) => {
    try {
      if (/live-worker/.test(request.url)) {
        await tab.send("Fetch.failRequest", { requestId, errorReason: "Failed" });
        return;
      }
      const kind = request.url.match(DETAIL)?.[1] === "manifest.json" ? "manifest" : "file";
      asked[kind]++;
      const reply = answer(kind);
      if (reply === null) await tab.send("Fetch.continueRequest", { requestId });
      else await tab.send("Fetch.fulfillRequest", { requestId, responseCode: reply.status, responseHeaders: [{ name: "content-type", value: reply.type }], body: base64(reply.body) });
    } catch (error) {
      asked.failures.push(error.message);
    }
  });
  await tab.navigate(`${ctx.base}/map`);
  await tab.until(`!!document.querySelector('canvas[data-world-map]') && document.querySelector('canvas[data-world-map]').dataset.live !== undefined`, 20_000, "the map page did not draw");
  await tab.evaluate(`document.querySelector('canvas[data-world-map]').scrollIntoView({ block: 'start' })`);
  await sleep(500);
  return { tab, asked };
}

async function zoomIn(tab, doublings) {
  const box = await tab.evaluate(`(() => { const r = document.querySelector('canvas[data-world-map]').getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height }; })()`);
  const s = Math.min(box.w / WORLD[0], box.h / WORLD[1]);
  const x = box.x + (ELWYNN[0] * WORLD[0] - WORLD[0] / 2) * s + box.w / 2;
  const y = box.y + (ELWYNN[1] * WORLD[1] - WORLD[1] / 2) * s + box.h / 2;
  await tab.send("Input.dispatchMouseEvent", { type: "mouseMoved", x, y });
  for (let n = 0; n < doublings; n++) {
    await tab.send("Input.dispatchMouseEvent", { type: "mouseWheel", x, y, deltaX: 0, deltaY: -DOUBLING, modifiers: 2 });
    await sleep(70);
  }
}

const live = (tab) => tab.evaluate(`Number(document.querySelector('canvas[data-world-map]').dataset.live)`);
const zoomLimit = (tab) => tab.evaluate(`Number(document.querySelector('canvas[data-world-map]').dataset.zoomLimit)`);

async function needWebgl2(tab) {
  if (!(await tab.evaluate(`!!document.createElement('canvas').getContext('webgl2')`))) throw new Skip("this browser has no WebGL2, so the live land cannot draw");
}

async function setLook(tab, label) {
  await tab.evaluate(`[...document.querySelectorAll('#map-look button')].find((button) => button.textContent.trim() === ${JSON.stringify(label)}).click()`);
  await sleep(500);
}

async function finish(tab) {
  try {
    await tab.evaluate(`localStorage.removeItem('scarlet.map.look')`);
  } finally {
    await tab.close();
  }
}

function expectQuiet(what, tab, asked) {
  const uncaught = tab.problems.filter((problem) => problem.startsWith("page error"));
  if (uncaught.length > 0) throw new Error(`${what}: ${uncaught.join(" | ")}`);
  if (asked.failures.length > 0) throw new Error(`${what}: the lane could not answer a request: ${asked.failures.join(" | ")}`);
}

/**
 * The Survey look asks for no detail file until the view is zoomed in about as far as the tiles go, then asks for the detail
 * manifest once and the one file it lists for the zone in view, and marks the canvas with the maps it paints live. The
 * Game look asks for nothing at any zoom. The invented file is e2e/map-detail/1429.bin.
 */
export async function deepZoomDrawsLiveLandInSurveyOnly(ctx) {
  const { bytes, name, manifest } = fixture();
  const { tab, asked } = await openWithDetail(ctx, (kind) => (kind === "manifest" ? { status: 200, type: "application/json", body: manifest } : { status: 200, type: "application/octet-stream", body: bytes }));
  try {
    await needWebgl2(tab);
    await sleep(1500);
    if (asked.manifest + asked.file !== 0) throw new Error(`the map page asked for ${asked.manifest} manifests and ${asked.file} files before any zoom`);

    await setLook(tab, "Game");
    await zoomIn(tab, 6);
    await sleep(2500);
    if (asked.manifest + asked.file !== 0) throw new Error(`the Game look asked for ${asked.manifest} manifests and ${asked.file} files`);
    if ((await live(tab)) !== 0) throw new Error("the Game look reports live land");

    await setLook(tab, "Survey");
    await tab.until(`Number(document.querySelector('canvas[data-world-map]').dataset.live) >= 1`, 20_000, `no map was painted live; the page asked for ${asked.manifest} manifests and ${asked.file} files`);
    if (asked.manifest !== 1 || asked.file !== 1) throw new Error(`expected one manifest and one file (${name}), the page asked for ${asked.manifest} and ${asked.file}`);
    if ((await zoomLimit(tab)) !== 256) throw new Error(`the zoom limit is ${await zoomLimit(tab)} device px a world unit with live land, not 256`);
    expectQuiet("deep zoom in the Survey look", tab, asked);
  } finally {
    await finish(tab);
  }
}

/** A manifest that is absent and a file that answers 500 leave the tiles: nothing is painted live and the page throws nothing. */
export async function liveLandFailuresLeaveTheTiles(ctx) {
  const { bytes, manifest } = fixture();
  for (const [what, answer] of [
    ["an absent manifest", () => ({ status: 204, type: "application/json", body: "" })],
    ["a file that answers 500", (kind) => (kind === "manifest" ? { status: 200, type: "application/json", body: manifest } : { status: 500, type: "text/plain", body: "no" })],
    ["a file of the wrong size", (kind) => (kind === "manifest" ? { status: 200, type: "application/json", body: manifest } : { status: 200, type: "application/octet-stream", body: bytes.subarray(0, 4000) })],
  ]) {
    const { tab, asked } = await openWithDetail(ctx, answer);
    try {
      await needWebgl2(tab);
      await zoomIn(tab, 6);
      await sleep(3000);
      if (asked.manifest < 1) throw new Error(`${what}: the page never asked for the manifest`);
      if (asked.manifest > 1 || asked.file > 1) throw new Error(`${what}: the page asked ${asked.manifest} times for the manifest and ${asked.file} for the file within 3 seconds`);
      if ((await live(tab)) !== 0) throw new Error(`${what}: the canvas reports live land`);
      expectQuiet(what, tab, asked);
    } finally {
      await finish(tab);
    }
  }
}

/**
 * A module Worker whose script does not load fails with an error event before it ever answers: the layer gives up after
 * that first file, so the file is not asked for again when the 15 s backoff ends, and nothing is painted live.
 */
export async function liveLandGivesUpWhenItsWorkerWillNotLoad(ctx) {
  const { bytes, manifest } = fixture();
  const { tab, asked } = await openWithDetail(ctx, (kind) => (kind === "manifest" ? { status: 200, type: "application/json", body: manifest } : { status: 200, type: "application/octet-stream", body: bytes }), { failWorker: true });
  try {
    await needWebgl2(tab);
    await zoomIn(tab, 6);
    await sleep(2500);
    if (asked.file < 1) throw new Error("the page never asked for the file");
    await sleep(15_500);
    if (asked.file !== 1 || asked.manifest !== 1) throw new Error(`the layer kept asking after its Worker failed: ${asked.manifest} manifests and ${asked.file} files`);
    if ((await live(tab)) !== 0) throw new Error("the canvas reports live land with no Worker");
    await zoomIn(tab, 1);
    await sleep(500);
    if ((await zoomLimit(tab)) !== 32) throw new Error(`the zoom limit is ${await zoomLimit(tab)} device px a world unit with no Worker, not 32`);
    expectQuiet("a Worker that will not load", tab, asked);
  } finally {
    await finish(tab);
  }
}
