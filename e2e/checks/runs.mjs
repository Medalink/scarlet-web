import { answerOf, expectJson, expectStatus } from "../support.mjs";
import { RELAY, RELAY_PIECES } from "../relay-lines.mjs";
import { ERROR_PAGE, heading } from "./pages.mjs";
import { textOf } from "./professions.mjs";

const [FIRST, SECOND, THIRD, FOURTH] = RELAY_PIECES.map((piece) => piece.start);
const page = (start) => `/c/${RELAY}/sessions/${start}`;

function hrefOf(html, label) {
  const link = html.match(new RegExp(`<a[^>]*href="([^"]+)"[^>]*aria-label="${label}"`));
  return link === null ? null : link[1];
}

/** Three pieces under five minutes apart are one run: the first piece's page shows all of them, and a fourth piece two hours later is a run of its own. */
export async function aRunsPageShowsTheWholeRun(ctx) {
  const route = page(FIRST);
  const shown = expectStatus(await ctx.http.page(route), 200, `GET ${route}`);
  const text = textOf(shown.text);
  if (ERROR_PAGE.test(shown.text) || !heading("Level 20 to 22 in Elwynn Forest").test(shown.text)) {
    throw new Error(`${route} should be headed "Level 20 to 22 in Elwynn Forest", saw ${text.slice(0, 300)}`);
  }
  for (const phrase of ["25m played", "23 in all", "600 in all"]) {
    if (!text.includes(phrase)) throw new Error(`${route} should carry ${JSON.stringify(phrase)} for the three pieces of the run, saw ${text.slice(0, 400)}`);
  }

  const lastRoute = page(FOURTH);
  const last = expectStatus(await ctx.http.page(lastRoute), 200, `GET ${lastRoute}`);
  if (!textOf(last.text).includes("5m played") || !textOf(last.text).includes("4 in all")) {
    throw new Error(`${lastRoute} should show only its own piece: 5m played, 4 kills`);
  }
  const later = hrefOf(shown.text, "Later session");
  if (later !== page(FOURTH)) throw new Error(`"Later" on ${route} should lead to ${page(FOURTH)}, saw ${later}`);
  const earlier = hrefOf(last.text, "Earlier session");
  if (earlier !== page(FIRST)) throw new Error(`"Earlier" on ${lastRoute} should lead to ${page(FIRST)}, saw ${earlier}`);
}

/** A piece inside a run redirects to the run's first piece, and a number that is no piece is a 404. */
export async function aPieceInsideARunRedirectsToItsFirst(ctx) {
  for (const inner of [SECOND, THIRD]) {
    const answer = await ctx.http.page(page(inner), { redirect: "manual" });
    if (answer.status !== 302) throw new Error(`GET ${page(inner)} should answer 302, saw ${answer.status}`);
    const location = new URL(answer.headers.get("location") ?? "", ctx.base);
    if (location.pathname !== page(FIRST)) throw new Error(`GET ${page(inner)} should redirect to ${page(FIRST)}, saw ${location.pathname}`);
  }
  for (const missing of [FIRST + 1, SECOND + 1, FOURTH + 1]) {
    const answer = await ctx.http.page(page(missing), { redirect: "manual" });
    if (answer.status !== 404) throw new Error(`GET ${page(missing)} should answer 404, saw ${answer.status}`);
  }
  const first = await ctx.http.page(page(FIRST), { redirect: "manual" });
  if (first.status !== 200) throw new Error(`GET ${page(FIRST)} should answer 200, saw ${first.status}`);
}

/** The API lists a run once, and the show of a piece inside it answers with the run under the run's own address. */
export async function theApiListsRunsNotPieces(ctx) {
  const list = expectJson(expectStatus(await answerOf(ctx, `/characters/${RELAY}/sessions`), 200, `GET /characters/${RELAY}/sessions`), "the sessions answer").data;
  const starts = list.sessions.map((row) => row.start);
  if (starts.length !== 2 || starts[0] !== FOURTH || starts[1] !== FIRST) {
    throw new Error(`${RELAY} has 4 pieces in 2 runs, and its list should hold ${FOURTH} and ${FIRST}, saw ${JSON.stringify(starts)}`);
  }
  const run = list.sessions[1];
  if (run.played !== 1500 || run.level[0] !== 20 || run.level[1] !== 22 || run.kills !== 23 || run.xp !== 600) {
    throw new Error(`the run of ${FIRST} should list 1500 s played, levels 20 to 22, 23 kills and 600 xp, saw ${JSON.stringify(run)}`);
  }

  const route = `/api/v1/public/characters/${RELAY}/sessions/${SECOND}`;
  const inner = expectJson(expectStatus(await ctx.http.api(route), 200, `GET ${route}`), "the session answer").data;
  if (inner.start !== FIRST || inner.played !== 1500 || inner.links.page !== page(FIRST) || inner.links.later !== FOURTH) {
    throw new Error(`${route} should answer the run of ${FIRST}: its start, 1500 s played, links.page ${page(FIRST)} and links.later ${FOURTH}, saw start ${inner.start}, played ${inner.played}, ${JSON.stringify(inner.links)}`);
  }
  const missing = `/api/v1/public/characters/${RELAY}/sessions/${FIRST + 1}`;
  expectStatus(await ctx.http.api(missing), 404, `GET ${missing}`);
}
