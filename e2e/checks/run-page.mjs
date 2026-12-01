import { Jar, expectStatus, sleep } from "../support.mjs";
import { ALPHA, BRAVO, CEDAR, DELTA, HIDDEN, KILLER, entryOf, pageOf } from "../run-lines.mjs";
import { browserFor, linkedInstall } from "./owner.mjs";
import { ERROR_PAGE, signIn } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const SWITCH_MS = 5000;

async function textAt(ctx, route) {
  const shown = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  if (ERROR_PAGE.test(shown.text)) throw new Error(`${route} drew an error page`);
  return textOf(shown.text);
}

function expectPhrases(route, text, phrases) {
  const missing = phrases.filter((phrase) => !text.includes(phrase));
  if (missing.length > 0) throw new Error(`${route} should carry ${missing.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${text.slice(0, 700)}`);
}

/** A run page says how the clear time stands among the runs of its level bracket, and only for a run that has other runs to stand among. */
export async function aRunPageSaysWhereTheClearTimeStands(ctx) {
  const cases = [
    [ALPHA, ["40m clear, faster than 50% of level 35-39 runs", "Fewer deaths than 0% of level 35-39 runs", "2 runs compared"]],
    [BRAVO, ["30m clear, faster than 100% of level 35-39 runs", "Fewer deaths than 100% of level 35-39 runs"]],
    [CEDAR, ["20m clear, faster than 100% of level 20-24 runs", "1 run compared"]],
    [DELTA, ["21m clear, faster than 0% of level 20-24 runs"]],
  ];
  for (const [character, phrases] of cases) expectPhrases(pageOf(character), await textAt(ctx, pageOf(character)), phrases);
}

/** The boss splits give each boss as the time from entering, against the median and the fastest tenth of the other runs. */
export async function aRunPageSplitsItsBossesAgainstTheServer(ctx) {
  const text = await textAt(ctx, pageOf(ALPHA));
  expectPhrases(pageOf(ALPHA), text, ["Boss splits", "Test Boss One", "10:00", "9:50", "8:22", "Test Boss Three", "35:00"]);
  const cedar = await textAt(ctx, pageOf(CEDAR));
  expectPhrases(pageOf(CEDAR), cedar, ["Test Boss Four", "5:00", "4:58", "Test Boss Five", "15:00"]);
}

/** The deaths of a run are listed with their time from entering, their killer and the boss they came before, and a run with none says so. */
export async function aRunPageListsItsDeaths(ctx) {
  expectPhrases(pageOf(ALPHA), await textAt(ctx, pageOf(ALPHA)), ["Deaths in this run", "12:00", KILLER, "before Test Boss Two", "All deaths of Run Alpha"]);
  expectPhrases(pageOf(BRAVO), await textAt(ctx, pageOf(BRAVO)), ["Deaths in this run", "No deaths recorded in this run."]);
}

/** A time that is no run's first second, and a character that does not exist, answer 404. */
export async function aRunPageNeedsARunOfTheCharacter(ctx) {
  for (const route of [`/c/${ALPHA}/runs/${entryOf(ALPHA) + 1}`, `/c/${ALPHA}/runs/${entryOf(BRAVO)}`, `/c/Nobody-Here/runs/${entryOf(ALPHA)}`]) {
    const answer = await ctx.http.page(route);
    if (answer.status !== 404) throw new Error(`GET ${route} should answer 404, saw ${answer.status}`);
  }
}

/** The character page and the session page link the runs they list. */
export async function characterAndSessionPagesLinkTheirRuns(ctx) {
  const character = expectStatus(await ctx.http.page(`/c/${ALPHA}`), 200, `GET /c/${ALPHA}`);
  if (!character.text.includes(`href="${pageOf(ALPHA)}"`)) throw new Error(`/c/${ALPHA} should link its run at ${pageOf(ALPHA)}`);
  const session = expectStatus(await ctx.http.page(`/c/${ALPHA}/sessions/${entryOf(ALPHA) - 60}`), 200, `GET the session of ${ALPHA}`);
  if (!session.text.includes(`href="${pageOf(ALPHA)}"`)) throw new Error(`the session page of ${ALPHA} should link its run at ${pageOf(ALPHA)}`);
}

/** A character the owner made private has no run page for a visitor, and keeps it for its owner. */
export async function aPrivateCharactersRunPageIsHidden(ctx) {
  const browser = await browserFor(ctx);
  const jar = new Jar();
  await signIn(ctx.http, jar);
  await linkedInstall(ctx);

  const route = pageOf(HIDDEN);
  const switchOf = `input[type="checkbox"][aria-label="Public page for ${HIDDEN.replace("-", " ")}"]`;
  const tab = await browser.open(ctx.base + "/account/privacy", { width: 1280, height: 800, cookies: jar.entries() });
  const setPublic = async (on) => {
    await tab.until(`document.querySelector('${switchOf}') !== null`, SWITCH_MS, `the privacy page has no public switch for ${HIDDEN} (${tab.problems.join(" | ") || "no page errors"})`);
    await tab.evaluate(`(() => { const box = document.querySelector('${switchOf}'); if (box.checked !== ${on}) box.click(); })()`);
    const deadline = Date.now() + SWITCH_MS;
    while ((await ctx.http.page(route)).status !== (on ? 200 : 404)) {
      if (Date.now() > deadline) throw new Error(`${route} never became ${on ? "public" : "private"} for a visitor`);
      await sleep(250);
    }
  };
  try {
    await setPublic(false);
    const own = await ctx.http.request(route, { jar, headers: { Accept: "text/html" } });
    if (own.status !== 200) throw new Error(`${route} answered its owner ${own.status}`);
    const visitor = await ctx.http.request(`${route}?as=visitor`, { jar, headers: { Accept: "text/html" } });
    if (visitor.status !== 404) throw new Error(`${route}?as=visitor answered the owner ${visitor.status}, a visitor sees 404`);
    expectStatus(await ctx.http.page(pageOf(ALPHA)), 200, `GET ${pageOf(ALPHA)} while ${HIDDEN} is private`);
  } finally {
    await setPublic(true);
    await tab.close();
  }
}
