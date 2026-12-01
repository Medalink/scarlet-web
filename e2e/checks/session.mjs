import fs from "node:fs";
import path from "node:path";
import { Jar, NAME, SHOWN, expectJson, expectStatus, previewOf, sleep } from "../support.mjs";
import { browserOf } from "./browser.mjs";
import { browserFor, linkedInstall } from "./owner.mjs";
import { ERROR_PAGE, heading, signIn } from "./pages.mjs";

const SWITCH_MS = 8000;
const SWITCH = `input[aria-label="Show sessions for ${SHOWN}"]`;

async function firstSession(ctx) {
  const data = expectJson(expectStatus(await ctx.http.api(`/api/v1/public/characters/${NAME}/sessions`), 200, `GET /api/v1/public/characters/${NAME}/sessions`), "the sessions answer").data;
  const oldest = data.sessions.at(-1);
  if (!oldest) throw new Error(`${NAME} has no session in its answer`);
  return oldest.start;
}

export async function sessionPageShowsTheUpload(ctx) {
  const start = await firstSession(ctx);
  const route = `/c/${NAME}/sessions/${start}`;
  const page = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  if (ERROR_PAGE.test(page.text) || !heading("Level 5 to 6 in Elwynn Forest").test(page.text)) throw new Error(`${route} should be headed "Level 5 to 6 in Elwynn Forest", saw ${page.text.slice(0, 300)}`);
  for (const phrase of ["1,605", "Defias Thug", "Stonetusk Boar", "Linen Cloth", "Reached level 6", "Experience every five minutes", "Where the time went", "data-route=", "data-strip=", NAME.replace("-", " ")]) {
    if (!page.text.includes(phrase)) throw new Error(`${route} should carry ${JSON.stringify(phrase)}`);
  }
  for (const phrase of ["Against ", "Best of the last 30 sessions", "Gold"]) {
    if (page.text.includes(phrase)) throw new Error(`${route} should not carry ${JSON.stringify(phrase)}: the character has too few earlier sessions and keeps its economy private`);
  }
  for (const missing of [`/c/${NAME}/sessions/${start + 1}`, `/c/${NAME}/sessions/abc`, `/c/Nobody-Here/sessions/${start}`]) {
    const answer = await ctx.http.page(missing);
    if (answer.status !== 404) throw new Error(`${missing} should answer 404, saw ${answer.status}`);
  }
}

const ART_MS = 10000;
const TILES = `[data-route] .rt-art image[data-tile]`;

async function routeShowsItsArt(ctx, route, what, start = null) {
  const tab = await browserOf(ctx).open(`${ctx.base}${route}`, { width: 1280, height: 1000 });
  try {
    await tab.until(`document.querySelectorAll('${TILES}').length > 0`, ART_MS, `${what} draws no map tile behind its route (${tab.problems.join(" | ") || "no page errors"})`);
    await tab.until(`document.querySelectorAll('[data-route] polyline, [data-route] [data-walk] rect').length > 0`, ART_MS, `${what} draws no route`);
    await tab.until(`document.querySelectorAll('[data-route] [visibility="hidden"]').length === 0`, ART_MS, `${what} is still drawing its route in`);
    const art = await tab.evaluate(`(async () => {
      const tiles = [...document.querySelectorAll('${TILES}')];
      const sizes = await Promise.all(tiles.map(async (tile) => {
        const img = new Image();
        img.src = tile.getAttribute('href');
        await img.decode().catch(() => null);
        return img.naturalWidth;
      }));
      const path = document.querySelector('[data-route] polyline, [data-route] [data-walk] rect').getBoundingClientRect();
      const under = tiles.filter((tile) => {
        const box = tile.getBoundingClientRect();
        return box.left < path.right && box.right > path.left && box.top < path.bottom && box.bottom > path.top;
      }).length;
      const card = document.querySelector('[data-route] svg').getBoundingClientRect();
      const reach = tiles.reduce((edges, tile) => {
        const box = tile.getBoundingClientRect();
        return { left: Math.min(edges.left, box.left), right: Math.max(edges.right, box.right), top: Math.min(edges.top, box.top), bottom: Math.max(edges.bottom, box.bottom) };
      }, { left: Infinity, right: -Infinity, top: Infinity, bottom: -Infinity });
      const bare = ['left', 'right', 'top', 'bottom'].filter((edge) => Math.abs(reach[edge] - card[edge]) > 2 && (edge === 'left' || edge === 'top' ? reach[edge] > card[edge] : reach[edge] < card[edge]));
      const stretch = Math.max(...tiles.map((tile, i) => (sizes[i] > 0 ? tile.getBoundingClientRect().width / sizes[i] : 0)));
      return { tiles: tiles.length, undecoded: sizes.filter((size) => size === 0).length, under, bare, stretch };
    })()`);
    if (start) {
      const miss = await tab.evaluate(`(async () => {
        const manifest = await (await fetch('/map-sheets/manifest.json')).json();
        const [u0, v0, u1, v1] = manifest.places.find((place) => place.id === ${start.map}).rect;
        const u = u0 + ${start.at[0]} * (u1 - u0);
        const v = v0 + ${start.at[1]} * (v1 - v0);
        const ring = document.querySelector("[data-route] circle[r='4.5']");
        const cx = Number(ring.getAttribute('cx'));
        const cy = Number(ring.getAttribute('cy'));
        const tile = [...document.querySelectorAll('${TILES}')].find((t) => {
          const x = Number(t.getAttribute('x')), y = Number(t.getAttribute('y'));
          return cx >= x && cx < x + Number(t.getAttribute('width')) && cy >= y && cy < y + Number(t.getAttribute('height'));
        });
        if (!tile) return null;
        const [z, tx, ty] = tile.getAttribute('href').match(/\\/(\\d+)\\/(\\d+)\\/(\\d+)\\.webp$/).slice(1).map(Number);
        const level = manifest.levels.find((l) => l.z === z);
        const spanU = 256 / level.width;
        const spanV = 256 / level.height;
        const ex = Number(tile.getAttribute('x')) + ((u - tx * spanU) / spanU) * Number(tile.getAttribute('width'));
        const ey = Number(tile.getAttribute('y')) + ((v - ty * spanV) / spanV) * Number(tile.getAttribute('height'));
        return Math.hypot(ex - cx, ey - cy);
      })()`);
      if (miss === null) throw new Error(`${what}: no map tile lies under the route's start`);
      if (miss > 2) throw new Error(`${what}: the route's start sits ${miss.toFixed(1)} units from its place on the map`);
    }
    if (art.stretch > 6) throw new Error(`${what}: the map tiles are drawn ${art.stretch.toFixed(1)} times as wide as their pixels, so the art is blurred`);
    if (art.undecoded > 0) throw new Error(`${what}: ${art.undecoded} of ${art.tiles} map tiles behind the route did not load`);
    if (art.under === 0) throw new Error(`${what}: no map tile lies under the route (${art.tiles} tiles drawn elsewhere)`);
    if (art.bare.length > 0) throw new Error(`${what}: the map ends inside the card at its ${art.bare.join(", ")} edge`);
    const box = await tab.evaluate(`(() => {
      const card = document.querySelector('[data-route] svg');
      card.scrollIntoView({ block: 'center' });
      const at = card.getBoundingClientRect();
      return { x: at.left + scrollX, y: at.top + scrollY, width: at.width, height: at.height };
    })()`);
    const shot = await tab.screenshot(box);
    const seen = await tab.evaluate(`(async () => {
      const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob('${shot.toString("base64")}'), (c) => c.charCodeAt(0))], { type: 'image/png' }));
      const canvas = new OffscreenCanvas(bitmap.width, bitmap.height);
      const c = canvas.getContext('2d', { willReadFrequently: true });
      c.drawImage(bitmap, 0, 0);
      const px = c.getImageData(0, 0, bitmap.width, bitmap.height).data;
      let scarlet = 0;
      for (let i = 0; i < px.length; i += 4) {
        if (px[i] >= 110 && px[i + 1] < px[i] * 0.4 && px[i + 2] < px[i] * 0.7) scarlet++;
      }
      return scarlet;
    })()`);
    if (seen < 40) throw new Error(`${what}: only ${seen} scarlet pixels of the path show in a screenshot of the card, so the art hides the path`);
    fs.mkdirSync(ctx.keepDir, { recursive: true });
    fs.writeFileSync(path.join(ctx.keepDir, `route-art-${what.replace(/[^a-z0-9]+/gi, "-")}.png`), shot);
  } finally {
    await tab.close();
  }
}

export async function sessionRouteDrawsMapArt(ctx) {
  await routeShowsItsArt(ctx, `/c/${NAME}/sessions/${await firstSession(ctx)}`, "the session page", { map: 1429, at: [0.421, 0.658] });
}

export async function characterHeadDrawsMapArt(ctx) {
  await routeShowsItsArt(ctx, `/c/${NAME}`, "the character page");
}

/** The owner turns the session pages off on /account: a visitor gets a 404, the owner keeps the page, and turning them on again opens it. */
export async function sessionSwitchHidesThePage(ctx) {
  const browser = await browserFor(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  await linkedInstall(ctx);

  const route = `/c/${NAME}/sessions/${await firstSession(ctx)}`;
  const tab = await browser.open(`${ctx.base}/account/privacy`, { width: 1280, height: 800, cookies: jar.entries() });
  const visitorSees = async (status) => {
    for (const deadline = Date.now() + SWITCH_MS; Date.now() < deadline; await sleep(250)) {
      if ((await ctx.http.page(route)).status === status) return;
    }
    throw new Error(`${route} never answered a visitor ${status}`);
  };
  const setSessions = async (on) => {
    await tab.until(`document.querySelector('${SWITCH}') !== null`, SWITCH_MS, `the privacy page has no "Show sessions" switch for ${SHOWN} (${tab.problems.join(" | ") || "no page errors"})`);
    await tab.evaluate(`(() => { const box = document.querySelector('${SWITCH}'); if (box.checked !== ${on}) box.click(); })()`);
    await visitorSees(on ? 200 : 404);
  };
  const card = previewOf(expectStatus(await ctx.http.page(route), 200, route).text);
  if (card === null || !card.startsWith("/cards/session/")) throw new Error(`${route} should name its own card while the sessions are shown, named ${card}`);
  expectStatus(await ctx.http.request(card), 200, `${card} while the sessions are shown`);
  try {
    await setSessions(false);
    const own = await ctx.http.request(route, { jar, headers: { Accept: "text/html" } });
    if (own.status !== 200) throw new Error(`${route} answered its owner ${own.status} with the switch off`);
    if (previewOf(own.text) !== "/share.png") throw new Error(`${route} seen by its owner with the switch off names ${previewOf(own.text)}, not share.png`);
    const visitorCard = await ctx.http.request(card);
    if (visitorCard.status !== 404) throw new Error(`${card} answered a visitor ${visitorCard.status} with the session pages off`);
    expectStatus(await ctx.http.page(`/c/${NAME}`), 200, `/c/${NAME} with the session pages off`);
  } finally {
    await setSessions(true);
    await tab.close();
  }
}
