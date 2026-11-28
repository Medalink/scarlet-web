import { Jar, NAME, SHOWN, STRICT, Skip, WARLOCK, expectJson, expectStatus, sleep } from "../support.mjs";
import { browserFor } from "./owner.mjs";
import { ERROR_PAGE, form, heading, linkToAccount, signIn, tokenIn } from "./pages.mjs";

const OWNER = { headers: { Accept: "text/html" } };
const ECONOMY_HIDDEN = "gold feats hidden by the owner";
const WAIT_MS = 8000;
export const AGED_HOURS = 72;
const KEY = { key: "Escape", code: "Escape", windowsVirtualKeyCode: 27, nativeVirtualKeyCode: 27 };

export async function owner(ctx) {
  const jar = new Jar();
  await signIn(ctx.http, jar);
  const me = expectJson(expectStatus(await ctx.client.me(), 200, "GET /api/v1/installs/me"), "installs/me");
  if (me.linked !== true) await linkToAccount(ctx.http, jar, ctx.client);
  return jar;
}

const RATE_MARGIN = 6;
const RATE_WINDOW_MS = 61_000;

const rateRemaining = (answer) => {
  const left = answer.headers.get("x-ratelimit-remaining");
  return left === null ? Infinity : Number(left);
};

const read = async (ctx, jar, route) => {
  const answer = await ctx.http.request(route, { jar, ...OWNER });
  const page = expectStatus(answer, 200, `GET ${route}`);
  if (rateRemaining(answer) < RATE_MARGIN) await sleep(RATE_WINDOW_MS);
  return page;
};

const bytesText = (bytes) => {
  if (bytes < 1024) return `${bytes.toLocaleString("en-US")} B`;
  const units = ["KB", "MB", "GB", "TB"];
  let value = bytes;
  let unit = -1;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  const digits = value < 10 ? 1 : 0;
  return `${value.toLocaleString("en-US", { minimumFractionDigits: digits, maximumFractionDigits: digits })} ${units[unit]}`;
};

const countText = (count, noun) => `${count.toLocaleString("en-US")} ${noun}${count === 1 ? "" : "s"}`;

const tileOf = (html, label) => html.match(new RegExp(`<span class="sc-label">${label}</span>\\s*<span class="sc-num[^"]*">([^<]*)`))?.[1]?.trim();

const shown = (name) => name.replace("-", " ");

/** Each of the four account pages loads for the signed-in account under its own heading, with the same section nav marking the page it is. */
export async function accountPagesLoadUnderOneNav(ctx) {
  const jar = await owner(ctx);
  const pages = [
    ["/account", "Account", [SHOWN, "Sign-in methods", "Linked installs"]],
    ["/account/privacy", "Privacy", ["Character pages", "What the app sends"]],
    ["/account/api-keys", "API keys", []],
    ["/account/storage", "Storage", ["What is stored", "Uploads in the last 24 hours", "Full upload history", "Delete everything you uploaded"]],
  ];
  const problems = [];
  for (const [route, label, phrases] of pages) {
    const page = await read(ctx, jar, route);
    if (ERROR_PAGE.test(page.text)) problems.push(`${route} shows an error`);
    if (route !== "/account" && !heading(label).test(page.text)) problems.push(`${route} should be headed ${label}`);
    const current = [...page.text.matchAll(/<a href="([^"]+)" aria-current="page">/g)].map((match) => match[1]).filter((href) => pages.some(([path]) => path === href));
    if (current.join() !== route) problems.push(`${route} should mark only itself in the section nav, saw ${JSON.stringify(current)}`);
    for (const other of pages) if (!page.text.includes(`href="${other[0]}"`)) problems.push(`${route} should link ${other[0]}`);
    for (const phrase of phrases) if (!page.text.includes(phrase)) problems.push(`${route} should carry ${JSON.stringify(phrase)}`);
    if (route === "/account/api-keys" && !/id="key-name"|API keys need a Battle\.net sign-in/.test(page.text)) problems.push("/account/api-keys should show the key form or the line that links Battle.net");
  }
  const history = await read(ctx, jar, "/account/storage/history");
  if (!history.text.includes("<table") || ERROR_PAGE.test(history.text)) problems.push("/account/storage/history should list uploads");
  const moved = await ctx.http.request("/account/settings", { jar, redirect: "manual", ...OWNER });
  if (moved.status !== 301 || new URL(moved.headers.get("location") ?? "", ctx.base).pathname !== "/account") problems.push(`/account/settings should redirect to /account, saw ${moved.status} ${moved.headers.get("location")}`);
  if (problems.length > 0) throw new Error(problems.join("; "));
}

/**
 * The privacy modal of one character opens from its button, keeps focus inside, closes with Escape and returns focus to the
 * button. Turning on Show economy in it, a switch that saves at once, takes the hidden-gold note off the public page, and the
 * row behind it says so.
 */
export async function privacyModalOpensClosesAndSaves(ctx) {
  const browser = await browserFor(ctx);
  const jar = await owner(ctx);
  const opener = `button[aria-label="Privacy of ${SHOWN}"]`;
  const dialog = `dialog[open]`;
  const economy = `${dialog} input[aria-label="Show economy for ${SHOWN}"]`;
  const publicPage = `/c/${NAME}`;
  const hidden = async () => (await ctx.http.page(publicPage)).text.includes(ECONOMY_HIDDEN);
  const wasHidden = await hidden();
  const tab = await browser.open(`${ctx.base}/account/privacy`, { width: 1280, height: 800, cookies: jar.entries() });
  const press = async () => {
    for (const type of ["rawKeyDown", "keyUp"]) await tab.send("Input.dispatchKeyEvent", { type, ...KEY });
  };
  try {
    await tab.until(`document.querySelector('${opener}') !== null && !document.querySelector('${dialog}')`, WAIT_MS, `the privacy page has no Privacy button for ${SHOWN} (${tab.problems.join(" | ") || "no page errors"})`);
    await tab.evaluate(`document.querySelector('${opener}').focus()`);
    await tab.evaluate(`document.querySelector('${opener}').click()`);
    await tab.until(`document.querySelector('${dialog}') !== null`, WAIT_MS, "the modal did not open");
    const inside = await tab.evaluate(`document.querySelector('${dialog}').contains(document.activeElement)`);
    if (!inside) throw new Error("focus should move into the modal when it opens");
    const switches = await tab.evaluate(`[...document.querySelectorAll('${dialog} input[type=checkbox]')].map((box) => box.getAttribute('aria-label')).join('|')`);
    if (switches !== `Public page for ${SHOWN}|Show economy for ${SHOWN}|Show sessions for ${SHOWN}`) throw new Error(`the modal should carry the three switches of ${SHOWN}, saw ${switches}`);

    await press();
    await tab.until(`document.querySelector('${dialog}') === null`, WAIT_MS, "Escape did not close the modal");
    const back = await tab.evaluate(`document.activeElement === document.querySelector('${opener}')`);
    if (!back) throw new Error("focus should return to the Privacy button when the modal closes");

    await tab.evaluate(`document.querySelector('${opener}').click()`);
    await tab.until(`document.querySelector('${economy}') !== null`, WAIT_MS, "the modal did not reopen");
    await tab.evaluate(`document.querySelector('${economy}').click()`);
    for (const deadline = Date.now() + WAIT_MS; (await hidden()) === wasHidden; await sleep(250)) {
      if (Date.now() > deadline) throw new Error(`switching Show economy in the modal did not change ${publicPage}`);
    }
    const stillOpen = await tab.evaluate(`document.querySelector('${dialog}') !== null`);
    if (!stillOpen) throw new Error("the modal should stay open while a switch saves");
    const row = await tab.evaluate(`document.body.innerText.includes('${SHOWN}')`);
    if (!row) throw new Error("the privacy page lost the character row");
  } finally {
    const now = await hidden();
    if (now !== wasHidden) {
      await tab.evaluate(`document.querySelector('${economy}')?.click()`);
      for (const deadline = Date.now() + WAIT_MS; (await hidden()) !== wasHidden && Date.now() < deadline; await sleep(250));
    }
    await tab.close();
  }
  if ((await hidden()) !== wasHidden) throw new Error(`Show economy for ${SHOWN} was not put back`);
}

async function age(ctx, jar, character, hours) {
  const page = await read(ctx, jar, "/account/storage");
  const answer = await ctx.http.request("/auth/development/age-uploads", { ...form({ _token: tokenIn(page.text), character, hours: String(hours) }), method: "POST", jar, redirect: "manual" });
  if (answer.status !== 302) throw new Error(`POST /auth/development/age-uploads: expected a redirect, saw ${answer.status}: ${answer.text.slice(0, 200)}`);
}

const RATE_HEADROOM = 25;

/** Runs `during` while the parts of one character are `hours` older and puts them back after it. It reads the storage page once, and when the rate limit has less than 25 requests left afterwards it waits the window out, so the next check starts with room. */
export async function whileAged(ctx, jar, character, hours, during) {
  const page = await read(ctx, jar, "/account/storage");
  const send = async (by) => {
    const answer = await ctx.http.request("/auth/development/age-uploads", { ...form({ _token: tokenIn(page.text), character, hours: String(by) }), method: "POST", jar, redirect: "manual" });
    if (answer.status !== 302) throw new Error(`POST /auth/development/age-uploads: expected a redirect, saw ${answer.status}: ${answer.text.slice(0, 200)}`);
  };
  await send(hours);
  try {
    return await during();
  } finally {
    await send(-hours);
    const after = await ctx.http.request("/account/storage", { jar, ...OWNER });
    if (rateRemaining(after) < RATE_HEADROOM) await sleep(RATE_WINDOW_MS);
  }
}

const HISTORY = "/account/storage/history";
const HISTORY_ROW = /<tr class="border-t[^"]*"><td[^>]*><time datetime="([^"]+)"[^>]*>[^<]*<\/time><\/td><td[^>]*>([^<]*)<\/td><td[^>]*>([^<]*)<\/td>/g;
const HISTORY_PAGES_MAX = 500;
const BACK_PAGES = 4;

const historyRows = (html) => [...html.matchAll(HISTORY_ROW)].map((match) => ({ at: match[1], character: match[2], parts: Number(match[3].replaceAll(",", "")) }));

const historyLink = (html, rel) => html.match(new RegExp(`<a href="([^"]+)" rel="${rel}">`))?.[1];

async function walkHistory(ctx, jar, { rel = "next", from = HISTORY, pagesMax = HISTORY_PAGES_MAX } = {}) {
  const pages = [];
  for (let route = from; route; route = historyLink(pages.at(-1).html, rel)) {
    if (pages.length >= pagesMax) {
      if (pagesMax === HISTORY_PAGES_MAX) throw new Error(`the history has no end: ${HISTORY_PAGES_MAX} pages and still a ${rel} link at ${route}`);
      break;
    }
    const html = (await read(ctx, jar, route)).text;
    pages.push({ route, html, rows: historyRows(html) });
  }
  return { pages, rows: pages.flatMap((page) => page.rows) };
}

/** Storage lists the uploads of the last 24 hours only, and the full history lists the ones before them as well. */
export async function storageListsOnlyTheLastDay(ctx) {
  const jar = await owner(ctx);
  const recent = shown(WARLOCK);
  const older = SHOWN;
  const uploaded = async (route, id) => {
    const html = (await read(ctx, jar, route)).text;
    const table = html.match(new RegExp(`<table[^>]*id="${id}"[\\s\\S]*?</table>`))?.[0] ?? "";
    return { html, table };
  };
  const before = await uploaded("/account/storage", "recent-uploads");
  for (const name of [recent, older]) if (!before.table.includes(`<td class="py-2 pr-4">${name}</td>`)) throw new Error(`${name} uploaded a moment ago and should be in the last 24 hours`);
  await age(ctx, jar, NAME, AGED_HOURS);
  try {
    const after = await uploaded("/account/storage", "recent-uploads");
    if (after.table.includes(`<td class="py-2 pr-4">${older}</td>`)) throw new Error(`${older}'s parts are ${AGED_HOURS} hours old and should not be in the last 24 hours`);
    if (!after.table.includes(`<td class="py-2 pr-4">${recent}</td>`)) throw new Error(`${recent} should stay in the last 24 hours`);
    if (!after.html.includes('href="/account/storage/history"')) throw new Error("the storage page should link the full upload history");
    const full = await walkHistory(ctx, jar);
    for (const name of [recent, older]) if (!full.rows.some((row) => row.character === name)) throw new Error(`the full history should list ${name}`);
    const lastDay = (after.table.match(/<tr class="border-t/g) ?? []).length;
    if (full.rows.length <= lastDay) throw new Error(`the full history should list more uploads than the last 24 hours (${full.rows.length} against ${lastDay})`);
  } finally {
    await age(ctx, jar, NAME, -AGED_HOURS);
  }
}

/** The totals of the storage page are the parts, sizes and sessions the install's own status reports, per character and in all. */
export async function storageTotalsMatchTheUpload(ctx) {
  const jar = await owner(ctx);
  const status = expectJson(expectStatus(await ctx.client.status(), 200, "GET /api/v1/upload/status"), "upload status");
  const characters = status.characters;
  const sum = (key) => characters.reduce((total, character) => total + character[key], 0);
  const html = (await read(ctx, jar, "/account/storage")).text;
  const problems = [];
  const expected = [["Parts", sum("parts").toLocaleString("en-US")], ["Size", bytesText(sum("raw_bytes"))], ["Characters", String(characters.length)], ["Sessions", sum("sessions").toLocaleString("en-US")]];
  for (const [label, value] of expected) if (tileOf(html, label) !== value) problems.push(`the ${label} tile should say ${value}, it says ${tileOf(html, label)}`);
  if (!(Number(tileOf(html, "Installs")) >= 1)) problems.push(`the Installs tile should count the linked installs, it says ${tileOf(html, "Installs")}`);
  for (const character of characters) {
    const row = `<span>${shown(character.name)}</span><b>${bytesText(character.raw_bytes)} · ${countText(character.parts, "part")}</b>`;
    if (!html.includes(row)) problems.push(`the size by character should say ${row}`);
  }
  const groups = [...html.matchAll(/<div class="row"><span>[^<]+<\/span><b>[^<]* · (\d[\d,]*) parts?<\/b>/g)];
  const inGroups = groups.slice(characters.length).reduce((total, match) => total + Number(match[1].replaceAll(",", "")), 0);
  if (inGroups < sum("parts")) problems.push(`the sharing groups should hold all ${sum("parts")} parts, they hold ${inGroups}`);
  if (problems.length > 0) throw new Error(problems.join("; "));
}

/**
 * With the history served one upload to a page (SCARLET_HISTORY_PAGE=1, which e2e/boot.mjs sets), following Older from the
 * newest page lists every upload of the account once and in order, with a page boundary between two uploads of one minute,
 * and following Newer from the last page lists them again the other way. The parts add up to the Parts tile. A `page`
 * left from the old paging is ignored, an address past the end links back to the newest page and a malformed one is refused.
 */
export async function historyKeysetPagesThroughEveryUploadOnce(ctx) {
  const jar = await owner(ctx);
  const newest = historyRows((await read(ctx, jar, HISTORY)).text);
  if (newest.length !== 1) {
    const off = `the history is not served one upload to a page (SCARLET_HISTORY_PAGE=1): the first page lists ${newest.length}`;
    if (STRICT) throw new Error(`${off} (E2E_STRICT=1 means e2e/boot.mjs started the server with that setting)`);
    throw new Skip(off);
  }
  const forward = await walkHistory(ctx, jar);
  const keys = forward.rows.map((row) => `${row.at} ${row.character}`);
  const problems = [];
  if (new Set(keys).size !== keys.length) problems.push(`an upload is listed twice: ${keys.join(" | ")}`);
  for (let at = 1; at < forward.rows.length; at += 1) if (forward.rows[at].at > forward.rows[at - 1].at) problems.push(`${keys[at]} is listed after the older ${keys[at - 1]}`);
  const storage = (await read(ctx, jar, "/account/storage")).text;
  const stored = Number((tileOf(storage, "Parts") ?? "").replaceAll(",", ""));
  const listed = forward.rows.reduce((total, row) => total + row.parts, 0);
  if (listed !== stored) problems.push(`the history lists ${listed} parts and the Parts tile says ${stored}`);
  const tied = forward.rows.filter((row, at) => at > 0 && row.at === forward.rows[at - 1].at && row.character !== forward.rows[at - 1].character).length;
  if (tied === 0) problems.push("no two uploads of one minute are listed on neighbouring pages, so a tie across a page boundary was not exercised");
  const backward = await walkHistory(ctx, jar, { rel: "prev", from: forward.pages.at(-1).route, pagesMax: BACK_PAGES });
  const reversed = backward.rows.map((row) => `${row.at} ${row.character}`).reverse();
  if (reversed.join("|") !== keys.slice(-reversed.length).join("|")) problems.push(`following Newer from the last page should list the last ${reversed.length} uploads in the other order, saw ${reversed.join(" | ")}`);
  const legacy = historyRows((await read(ctx, jar, `${HISTORY}?page=500`)).text);
  if (legacy.map((row) => row.character).join() !== newest.map((row) => row.character).join()) problems.push("a leftover ?page=500 should be ignored and list the newest upload");
  const past = await read(ctx, jar, `${HISTORY}?before=1-1`);
  if (!past.text.includes('<a href="/account/storage/history">Newest uploads</a>')) problems.push("an address past the oldest upload should link back to the newest uploads");
  if (past.text.includes("Nothing has been uploaded yet")) problems.push("an address past the oldest upload should not say that nothing has been uploaded");
  const refused = await ctx.http.request(`${HISTORY}?before=abc`, { jar, redirect: "manual", ...OWNER });
  if (refused.status !== 302) problems.push(`a malformed ?before should be refused with a redirect, saw ${refused.status}`);
  if (problems.length > 0) throw new Error(problems.join("; "));
}

const PRIVACY_OPENER = (name) => `button[aria-label="Privacy of ${name}"]`;
const UPDATES = "window.__updates";
const RECORD_UPDATES = `
  window.__updates = [];
  const original = window.fetch;
  window.fetch = async (...args) => {
    const response = await original(...args);
    const url = String(args[0]?.url ?? args[0]);
    if (url.includes("livewire") && url.includes("update")) {
      const sent = JSON.parse(args[1]?.body ?? "{}");
      response.clone().json().then((answer) => window.__updates.push({ sent: (sent.components ?? []).length, answered: (answer.components ?? []).map((component) => component.effects?.html ?? "") }));
    }
    return response;
  };
  true`;

async function partsReads(ctx, jar) {
  let previous = -1;
  for (let attempt = 0; attempt < 12; attempt += 1) {
    const answer = expectJson(expectStatus(await ctx.http.request("/auth/development/parts-reads", { jar, headers: { Accept: "application/json" } }), 200, "GET /auth/development/parts-reads"), "parts-reads");
    if (answer.reads === undefined) throw new Error("GET /auth/development/parts-reads should answer the number of scans of parts");
    if (answer.reads === previous) return answer.reads;
    previous = answer.reads;
    await sleep(700);
  }
  throw new Error("the count of scans of parts never settled: something else keeps reading it");
}

/**
 * A privacy switch changed in the modal sends one component to the server and gets one back, the changed character's,
 * without the other characters' names, and the database counts no scan of `parts` while it saves.
 */
export async function privacySwitchRerendersOnlyItsCharacter(ctx) {
  const browser = await browserFor(ctx);
  const jar = await owner(ctx);
  await read(ctx, jar, "/account/privacy");
  const opener = PRIVACY_OPENER(SHOWN);
  const economy = `dialog[open] input[aria-label="Show economy for ${SHOWN}"]`;
  const tab = await browser.open(`${ctx.base}/account/privacy`, { width: 1280, height: 800, cookies: jar.entries() });
  let flipped = false;
  try {
    const others = await tab.evaluate(`[...document.querySelectorAll('button[aria-label^="Privacy of "]')].map((button) => button.getAttribute('aria-label').slice('Privacy of '.length)).filter((name) => name !== '${SHOWN}').join('|')`);
    if (others === "") throw new Error("the account should have a second character for this check to prove anything");
    await tab.until(`document.querySelector('${opener}') !== null`, WAIT_MS, `the privacy page has no Privacy button for ${SHOWN}`);
    await tab.evaluate(RECORD_UPDATES);
    await tab.evaluate(`document.querySelector('${opener}').click()`);
    await tab.until(`document.querySelector('${economy}') !== null`, WAIT_MS, "the modal did not open");
    const before = await partsReads(ctx, jar);
    await tab.evaluate(`document.querySelector('${economy}').click()`);
    flipped = true;
    await tab.until(`${UPDATES}.length >= 1`, WAIT_MS, "the switch did not reach the server");
    await sleep(1500);
    const after = await partsReads(ctx, jar);
    const update = JSON.parse(await tab.evaluate(`JSON.stringify(${UPDATES}[0])`));
    const problems = [];
    if (update.sent !== 1) problems.push(`the browser should send one component, it sent ${update.sent}`);
    if (update.answered.length !== 1) problems.push(`the server should answer with one component, it answered with ${update.answered.length}`);
    for (const name of others.split("|")) if (update.answered.some((html) => html.includes(name))) problems.push(`the answer should not carry ${name}`);
    if (!update.answered.some((html) => html.includes(SHOWN))) problems.push(`the answer should carry ${SHOWN}`);
    if (after !== before) problems.push(`saving a switch should scan parts 0 times, the database counted ${after - before}`);
    if (problems.length > 0) throw new Error(problems.join("; "));
  } finally {
    if (flipped) {
      await tab.evaluate(`document.querySelector('${economy}')?.click()`);
      await sleep(1500);
    }
    await tab.close();
  }
}

/** An old address of the single account page, with its anchor, lands on the page that holds the section now. */
export async function oldAnchorsLandOnTheirPages(ctx) {
  const browser = await browserFor(ctx);
  const jar = await owner(ctx);
  await read(ctx, jar, "/account/privacy");
  const tab = await browser.open(`${ctx.base}/account/privacy`, { width: 1280, height: 800, cookies: jar.entries() });
  try {
    const moved = [
      ["#keys", "/account/api-keys", ""],
      ["#uploads", "/account/storage", "#uploads"],
      ["#delete", "/account/storage", "#delete"],
      ["#sharing", "/account/privacy", "#sharing"],
    ];
    for (const [anchor, path, hash] of moved) {
      await tab.send("Page.navigate", { url: `${ctx.base}/account${anchor}` });
      const landed = `location.pathname === '${path}' && location.hash === '${hash}'`;
      let there = false;
      for (const deadline = Date.now() + WAIT_MS; !there && Date.now() < deadline; await sleep(250)) there = await tab.evaluate(landed).catch(() => false);
      if (!there) throw new Error(`/account${anchor} did not land on ${path}${hash}`);
    }
    await tab.navigate(`${ctx.base}/account#installs`);
    const stayed = await tab.evaluate(`location.pathname + location.hash`);
    if (stayed !== "/account#installs") throw new Error(`/account#installs holds its section and should stay, it went to ${stayed}`);
  } finally {
    await tab.close();
  }
}

/**
 * Real mouse input on the privacy modal at 1280 wide: a click in its side margin and a drag that starts inside and ends
 * outside leave it open, and a click on the backdrop closes it.
 */
export async function modalClosesOnlyOnABackdropClick(ctx) {
  const browser = await browserFor(ctx);
  const jar = await owner(ctx);
  await read(ctx, jar, "/account/privacy");
  const opener = PRIVACY_OPENER(SHOWN);
  const dialog = "dialog[open]";
  const tab = await browser.open(`${ctx.base}/account/privacy`, { width: 1280, height: 800, cookies: jar.entries() });
  const mouse = async (type, x, y) => tab.send("Input.dispatchMouseEvent", { type, x, y, button: "left", buttons: type === "mouseReleased" ? 0 : 1, clickCount: 1, pointerType: "mouse" });
  const click = async (x, y) => {
    await mouse("mouseMoved", x, y);
    await mouse("mousePressed", x, y);
    await mouse("mouseReleased", x, y);
    await sleep(250);
  };
  const isOpen = () => tab.evaluate(`document.querySelector('${dialog}') !== null`);
  try {
    await tab.until(`document.querySelector('${opener}') !== null`, WAIT_MS, `the privacy page has no Privacy button for ${SHOWN}`);
    await tab.evaluate(`document.querySelector('${opener}').click()`);
    await tab.until(`document.querySelector('${dialog}') !== null`, WAIT_MS, "the modal did not open");
    const box = JSON.parse(await tab.evaluate(`(() => { const r = document.querySelector('${dialog}').getBoundingClientRect(); const row = document.querySelector('${dialog} .sc-set').getBoundingClientRect(); return JSON.stringify({ left: r.left, rowTop: row.top, rowBottom: row.bottom }); })()`));
    const margin = { x: Math.round(box.left + 10), y: Math.round((box.rowTop + box.rowBottom) / 2) };
    const hit = await tab.evaluate(`document.elementFromPoint(${margin.x}, ${margin.y}) === document.querySelector('${dialog}')`);
    if (!hit) throw new Error(`the point ${margin.x},${margin.y} in the modal's side margin should hit the dialog itself for this check to prove anything`);
    await click(margin.x, margin.y);
    if (!(await isOpen())) throw new Error("a click in the modal's side margin closed it");

    const title = JSON.parse(await tab.evaluate(`(() => { const r = document.querySelector('${dialog} h2').getBoundingClientRect(); return JSON.stringify({ x: r.left + 4, y: r.top + r.height / 2 }); })()`));
    await mouse("mouseMoved", title.x, title.y);
    await mouse("mousePressed", title.x, title.y);
    await mouse("mouseMoved", 5, 5);
    await mouse("mouseReleased", 5, 5);
    await sleep(250);
    if (!(await isOpen())) throw new Error("a drag that starts inside the modal and ends outside it closed it");

    await click(5, 5);
    if (await isOpen()) throw new Error("a click on the backdrop should close the modal");
  } finally {
    await tab.close();
  }
}
