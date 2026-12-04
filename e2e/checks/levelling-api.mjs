import { STRANGER, WARLOCK, expectError, expectJson, expectStatus } from "../support.mjs";

const READ = "GET /api/v1/installs/me/levelling";
const SECTIONS = ["reach", "spent", "rates", "peers", "zones", "boards"];
const COMPARED = ["rates", "peers", "zones", "boards"];
const RATE_KEYS = ["key", "you", "p10", "p25", "p50", "p75", "p90", "n"];
const QUARTILE_KEYS = { reach: ["level", "characters", "q1", "median", "q3"], spent: ["level", "characters", "q1", "median", "q3"], zones: ["zone", "bracket", "characters", "q1", "median", "q3"] };

function bodyOf(answer, route) {
  return expectJson(expectStatus(answer, 200, route), route);
}

function shapeProblems(body) {
  const problems = [];
  for (const section of SECTIONS) {
    if (!Array.isArray(body[section])) problems.push(`${section}: expected a list, saw ${JSON.stringify(body[section])}`);
  }
  for (const [section, keys] of Object.entries(QUARTILE_KEYS)) {
    for (const row of body[section] ?? []) {
      const missing = keys.filter((key) => !(key in row));
      if (missing.length > 0) problems.push(`${section}: a row lacks ${missing.join(", ")}`);
    }
  }
  for (const row of body.rates ?? []) {
    const missing = RATE_KEYS.filter((key) => !(key in row));
    if (missing.length > 0) problems.push(`rates ${row.key}: lacks ${missing.join(", ")}`);
  }
  for (const row of body.peers ?? []) {
    if (typeof row.key !== "string" || typeof row.value !== "number" || !Number.isInteger(row.percent) || !Number.isInteger(row.n)) problems.push(`peers: ${JSON.stringify(row)}`);
  }
  for (const row of body.boards ?? []) {
    if (![row.level, row.place, row.total, row.seconds].every(Number.isInteger) || row.place > row.total) problems.push(`boards: ${JSON.stringify(row)}`);
  }
  return problems;
}

/** The head names the character, its class, level, bracket and ruleset; every section is a list, and rates, peers, zones and boards are empty under the 20 character floor the fixtures stay beneath. */
export async function installReadsItsLevelling(ctx) {
  const route = `${READ}/${WARLOCK}`;
  const body = bodyOf(await ctx.client.levelling(WARLOCK), route);
  const problems = [];
  if (body.character !== WARLOCK) problems.push(`character: expected ${WARLOCK}, saw ${JSON.stringify(body.character)}`);
  if (typeof body.class !== "string" || body.class.toLowerCase() !== "warlock") problems.push(`class: ${JSON.stringify(body.class)}`);
  if (!Number.isInteger(body.level)) problems.push(`level: ${JSON.stringify(body.level)}`);
  if (!Array.isArray(body.bracket) || body.bracket.length !== 2 || body.bracket[1] - body.bracket[0] > 9) problems.push(`bracket: ${JSON.stringify(body.bracket)}`);
  if (typeof body.ruleset?.name !== "string" || typeof body.ruleset?.hardcore !== "boolean") problems.push(`ruleset: ${JSON.stringify(body.ruleset)}`);
  problems.push(...shapeProblems(body));
  const crowded = COMPARED.filter((section) => Array.isArray(body[section]) && body[section].length > 0);
  if (crowded.length > 0) problems.push(`${crowded.join(", ")} should be empty with under 20 characters behind them`);
  if (problems.length > 0) throw new Error(`${route}:\n${problems.join("\n")}`);
  const again = await ctx.client.levelling(WARLOCK);
  const etag = again.headers?.get("etag");
  if (!etag) throw new Error(`${route}: no ETag on the answer`);
  expectStatus(await ctx.client.levelling(WARLOCK, { headers: { "If-None-Match": etag } }), 304, `${route} with its ETag`);
}

export async function levellingRefusesWhatIsNotTheInstalls(ctx) {
  expectError(await ctx.client.levelling(WARLOCK, { sign: false }), 401, "missing_signature", `an unsigned ${READ}`);
  const stranger = bodyOf(await ctx.stranger.levelling(WARLOCK), `${READ}/${WARLOCK} from the stranger install`);
  if (stranger.character !== null || Object.keys(stranger).length !== 1) throw new Error(`${READ}/${WARLOCK} from the stranger install should answer {"character": null}, saw ${JSON.stringify(stranger)}`);
  const tailor = bodyOf(await ctx.client.levelling(STRANGER), `${READ}/${STRANGER}`);
  if (tailor.character !== null) throw new Error(`${READ}/${STRANGER} from the first install served a character it does not own`);
  const lower = bodyOf(await ctx.client.levelling(WARLOCK.toLowerCase()), `${READ}/${WARLOCK.toLowerCase()}`);
  if (lower.character !== WARLOCK) throw new Error(`${READ}/${WARLOCK.toLowerCase()} should resolve ${WARLOCK}, saw ${JSON.stringify(lower.character)}`);
  expectStatus(await ctx.client.levelling("no spaces allowed"), 404, `${READ} with a name that is not Name-Surname`);
}
