#!/usr/bin/env node
/**
 * Drift check for the Blizzard stand-in (e2e/bnet-stub.mjs): runs the stub's scenarios against the real WoW Forever API
 * and compares each fixture body with the real one. Every key path a fixture has must exist in the real body with the
 * same JSON type (arrays are compared by their first element); extra real keys are fine. Up to five characters are read:
 * a path counts as missing only when it is missing in all of them, and a type that differs in any of them is drift. The
 * app reads the paths in OPTIONAL with a default, and when no sample has one the line says so and does not fail.
 *
 * Needs BATTLENET_CLIENT_ID, BATTLENET_CLIENT_SECRET and BATTLENET_REGION in the environment, and prints `skip:` and
 * exits 0 without them. Characters are picked at run time from the public pages of https://scarletweb.io (override the
 * site with DRIFT_SITE). Prints one line per scenario and no character names. Exit 0 no drift, 1 drift, 2 transport failure.
 * A network error, 5xx or 429 is retried twice before it counts.
 */
import { auctionCommodities, auctionHouse, auctionIndex, MAPPED_HOUSE } from "./auction-fixtures.mjs";
import { ACHIEVEMENTS, GUILDS, achievementBody, achievementIndex, guild, itemMedia, playableClass, playableIndex, profile, roster, sections } from "./bnet-stub.mjs";

const { BATTLENET_CLIENT_ID: id, BATTLENET_CLIENT_SECRET: secret, BATTLENET_REGION: region } = process.env;
if (!id || !secret || !region) {
  console.log("skip: BATTLENET_CLIENT_ID, BATTLENET_CLIENT_SECRET and BATTLENET_REGION are not all set");
  process.exit(0);
}

const SITE = (process.env.DRIFT_SITE ?? "https://scarletweb.io").replace(/\/$/, "");
const API = `https://${region}.api.blizzard.com`;
const NAMESPACE = `profile-forever-${region}`;
const DYNAMIC = `dynamic-forever-${region}`;
const STATIC = `static-forever-${region}`;
const MIN_LEVEL = 10;
const MAX_CANDIDATES = 60;

class Transport extends Error {}

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const RETRY_WAITS = [1_000, 3_000];
const MAX_RETRY_AFTER = 5_000;

async function fetchOnce(url, options = {}) {
  const host = new URL(url).host;
  for (const wait of [...RETRY_WAITS, undefined]) {
    let response;
    try {
      await pause(120);
      response = await fetch(url, { signal: AbortSignal.timeout(30_000), ...options });
    } catch (error) {
      const code = error.cause?.code ?? error.message;
      if (wait === undefined) throw new Transport(`${host}: ${code}`);
      console.log(`retry  ${host}: ${code}`);
      await pause(wait);
      continue;
    }
    if (wait === undefined || (response.status < 500 && response.status !== 429)) return response;
    console.log(`retry  ${host} answered ${response.status}`);
    await response.body?.cancel();
    const retryAfter = response.status === 429 && response.headers.has("retry-after") ? Number(response.headers.get("retry-after")) * 1000 : NaN;
    await pause(Number.isNaN(retryAfter) ? wait : Math.min(Math.max(retryAfter, 0), MAX_RETRY_AFTER));
  }
}

const MISSING = ": missing in the API";

const kind = (value) => (value === null ? "null" : Array.isArray(value) ? "array" : typeof value);

function drift(fixture, real, at = "$") {
  if (kind(fixture) !== kind(real)) return [`${at}: ${kind(fixture)} in the stub, ${kind(real)} in the API`];
  if (Array.isArray(fixture)) {
    if (fixture.length === 0 || real.length === 0) return [];
    return drift(fixture[0], real[0], `${at}[]`);
  }
  if (kind(fixture) !== "object") return [];
  return Object.keys(fixture).flatMap((key) => (key in real ? drift(fixture[key], real[key], `${at}.${key}`) : [`${at}.${key}${MISSING}`]));
}

const OPTIONAL = new Set([
  "$.equipped_items[].bonus_list",
  "$.equipped_items[].enchantments",
  "$.equipped_items[].sockets",
  "$.melee_crit.rating",
  "$.titles",
  "$.active_title",
  "$.criteria",
  "$.criteria.amount",
  "$.criteria.id",
]);

let drifted = 0;
function report(scenario, all) {
  const absent = (problem) => problem.endsWith(MISSING) && OPTIONAL.has(problem.slice(0, -MISSING.length));
  const problems = all.filter((problem) => !absent(problem));
  if (problems.length === 0) {
    const unconfirmed = all.length - problems.length;
    console.log(unconfirmed === 0 ? `ok     ${scenario}` : `ok     ${scenario} (${unconfirmed} optional paths absent in every sample: ${all.map((p) => p.split(":")[0]).join(", ")})`);
    return;
  }
  drifted += 1;
  console.log(`drift  ${scenario}`);
  for (const problem of problems.slice(0, 8)) console.log(`         ${problem}`);
  if (problems.length > 8) console.log(`         and ${problems.length - 8} more`);
}

async function token() {
  const response = await fetchOnce("https://oauth.battle.net/token", {
    method: "POST",
    headers: { authorization: `Basic ${Buffer.from(`${id}:${secret}`).toString("base64")}`, "content-type": "application/x-www-form-urlencoded" },
    body: "grant_type=client_credentials",
  });
  if (!response.ok) throw new Transport(`token answered ${response.status}`);
  const body = await response.json();
  report("token", drift({ access_token: "", token_type: "", expires_in: 0 }, body));
  return body.access_token;
}

async function api(bearer, path, headers = {}, namespace = NAMESPACE) {
  const segment = path.split("/")[0];
  const response = await fetchOnce(`${API}/${path}?locale=en_US`, { headers: { authorization: `Bearer ${bearer}`, "battlenet-namespace": namespace, accept: "application/json", ...headers } });
  if (response.status >= 500 || response.status === 429 || response.status === 401 || response.status === 403) throw new Transport(`${segment} answered ${response.status}`);
  const text = response.status === 200 ? await response.text().catch((error) => {
    throw new Transport(`${segment} body: ${error.cause?.code ?? error.message}`);
  }) : "";
  return { status: response.status, body: text === "" ? null : JSON.parse(text), lastModified: response.headers.get("last-modified") };
}

async function candidates() {
  const names = new Set();
  const pages = ["/", "/stats", "/sitemaps/characters-1.xml"];
  for (const page of pages) {
    const response = await fetchOnce(`${SITE}${page}`);
    if (!response.ok) continue;
    const text = await response.text();
    for (const match of text.matchAll(/\/c\/([^"'<>\s?#\/]+)/g)) names.add(decodeURIComponent(match[1]));
    if (names.size >= MAX_CANDIDATES) break;
  }
  return [...names].slice(0, MAX_CANDIDATES);
}

const SAMPLES = 5;

async function pick(bearer) {
  const names = await candidates();
  const guilded = [];
  const plain = [];
  for (const name of names) {
    if (guilded.length >= SAMPLES) break;
    const key = encodeURIComponent(name.toLowerCase());
    const found = await api(bearer, `profile/wow/character/${key}`);
    if (found.status !== 200 || !(found.body.level >= MIN_LEVEL)) continue;
    (found.body.guild?.slug ? guilded : plain).push({ key, ...found });
  }
  return { samples: [...guilded, ...plain].slice(0, SAMPLES), count: names.length };
}

function merged(lists) {
  const [first, ...rest] = lists;
  const missing = first.filter((problem) => problem.endsWith(MISSING) && rest.every((list) => list.includes(problem)));
  const other = new Set(lists.flat().filter((problem) => !problem.endsWith(MISSING)));
  return [...missing, ...other];
}

async function characterScenarios(bearer, samples) {
  const scenarios = { profile: samples.map(({ body }) => drift(profile(1, "x"), body)) };
  const fixtures = sections(1, "x");
  const assets = [];
  for (const [path, fixture] of Object.entries(fixtures)) {
    const problems = [];
    for (const sample of samples) {
      const found = await api(bearer, `profile/wow/character/${sample.key}/${path}`);
      if (found.status !== 200) {
        problems.push([`$: the API answered ${found.status}`]);
        continue;
      }
      if (path === "character-media") assets.push(...found.body.assets.filter((entry) => typeof entry.value === "string"));
      problems.push(drift(fixture, found.body));
    }
    scenarios[`section ${path}`] = problems;
  }
  for (const [scenario, problems] of Object.entries(scenarios)) report(scenario, merged(problems));

  const asset = assets.at(0);
  if (asset) {
    const response = await fetchOnce(asset.value);
    const type = response.headers.get("content-type") ?? "";
    await response.arrayBuffer();
    report("render asset", response.ok && /^image\/(png|jpeg)/.test(type) ? [] : [`$: ${response.status} ${type || "no content type"}`]);
  } else report("render asset", ["$: character-media lists no asset"]);

  const [sample] = samples;
  const again = await api(bearer, `profile/wow/character/${sample.key}`, sample.lastModified ? { "if-modified-since": sample.lastModified } : {});
  report("if-modified-since", sample.lastModified && again.status === 304 ? [] : [`$: expected 304, saw ${sample.lastModified ? again.status : "no Last-Modified header"}`]);
}

async function guildScenarios(bearer, ref) {
  const slug = encodeURIComponent(ref.slug);
  const [slugName, entry] = Object.entries(GUILDS)[0];
  const body = await api(bearer, `data/wow/guild/${slug}`);
  report("guild", body.status === 200 ? drift(guild(slugName, entry), body.body) : [`$: the API answered ${body.status}`]);
  const members = await api(bearer, `data/wow/guild/${slug}/roster`);
  report("guild roster", members.status === 200 ? drift(roster(slugName, entry, "v1"), members.body) : [`$: the API answered ${members.status}`]);
  if (members.status === 200) {
    const again = await api(bearer, `data/wow/guild/${slug}/roster`, members.lastModified ? { "if-modified-since": members.lastModified } : {});
    report("guild roster if-modified-since", members.lastModified && again.status === 304 ? [] : [`$: expected 304, saw ${members.lastModified ? again.status : "no Last-Modified header"}`]);
  }
}

async function playableScenarios(bearer) {
  const namespace = `static-forever-${region}`;
  for (const kind of ["race", "class", "specialization"]) {
    const index = await api(bearer, `data/wow/playable-${kind}/index`, {}, namespace);
    report(`playable ${kind} index`, index.status === 200 ? drift(playableIndex(kind), index.body) : [`$: the API answered ${index.status}`]);
  }
  const professions = await api(bearer, "data/wow/profession/index", {}, namespace);
  report("profession index", professions.status === 200 ? drift(playableIndex("profession"), professions.body) : [`$: the API answered ${professions.status}`]);
  const classes = await api(bearer, "data/wow/playable-class/index", {}, namespace);
  const first = classes.body?.classes?.at(0);
  if (!first) return report("playable class", ["$: the class index lists no class"]);
  const body = await api(bearer, `data/wow/playable-class/${first.id}`, {}, namespace);
  report("playable class", body.status === 200 ? drift(playableClass(first.id), body.body) : [`$: the API answered ${body.status}`]);
}

const ACHIEVEMENT_TRIES = 12;

async function achievementScenarios(bearer) {
  const index = await api(bearer, "data/wow/achievement/index", {}, STATIC);
  report("achievement index", index.status === 200 ? drift(achievementIndex(), index.body) : [`$: the API answered ${index.status}`]);
  if (index.status !== 200) return;
  const problems = [];
  for (const { id } of (index.body.achievements ?? []).slice(0, ACHIEVEMENT_TRIES)) {
    const found = await api(bearer, `data/wow/achievement/${id}`, {}, STATIC);
    problems.push(found.status === 200 ? drift(achievementBody(ACHIEVEMENTS[0][0]), found.body) : [`$: the API answered ${found.status}`]);
  }
  if (problems.length === 0) return report("achievement", ["$: the index lists no achievement"]);
  report("achievement", merged(problems));
}

const ICON_ADDRESS = /\/(\d{1,10})\.(?:png|jpg)$/;

async function itemMediaScenarios(bearer, samples) {
  const worn = await api(bearer, `profile/wow/character/${samples[0].key}/equipment`);
  const itemId = worn.status === 200 ? worn.body.equipped_items?.[0]?.item?.id : undefined;
  if (typeof itemId !== "number") return report("item media", ["$: no worn item to ask for"]);
  const media = await api(bearer, `data/wow/media/item/${itemId}`, {}, STATIC);
  report("item media", media.status === 200 ? drift(itemMedia(itemId, "https://render.invalid"), media.body) : [`$: the API answered ${media.status}`]);
  const asset = media.status === 200 ? media.body.assets?.find((entry) => entry.key === "icon") : undefined;
  if (!asset) return report("item media asset", ["$: the body has no asset named icon"]);
  const file = ICON_ADDRESS.exec(asset.value);
  const image = await fetchOnce(asset.value);
  const type = image.headers.get("content-type") ?? "";
  await image.arrayBuffer();
  const reads = file !== null && String(asset.file_data_id) === file[1] && image.ok && /^image\/(png|jpeg)/.test(type);
  report("item media asset", reads ? [] : [`$: file id ${asset.file_data_id}, address ${asset.value}, answer ${image.status} ${type || "no content type"} is not what the site reads`]);
  const unknown = await api(bearer, "data/wow/media/item/2147000000", {}, STATIC);
  report("item media of an unknown item", unknown.status === 404 ? [] : [`$: expected 404, saw ${unknown.status}`]);
}

const HOUSE_TRIES = 4;

async function auctionScenarios(bearer) {
  const index = await api(bearer, "data/wow/ruleset/1/auctions/", {}, DYNAMIC);
  report("auction index", index.status === 200 ? drift(auctionIndex(), index.body) : [`$: the API answered ${index.status}`]);
  if (index.status !== 200) return;
  for (const { id } of (index.body.auctions ?? []).slice(0, HOUSE_TRIES)) {
    const house = await api(bearer, `data/wow/ruleset/1/auctions/${id}`, {}, DYNAMIC);
    if (house.status !== 200 || !(house.body.auctions?.length > 0)) continue;
    report("auction house", drift(auctionHouse(MAPPED_HOUSE), house.body));
    const stamp = house.lastModified ? { "if-modified-since": house.lastModified } : {};
    const again = await api(bearer, `data/wow/ruleset/1/auctions/${id}`, stamp, DYNAMIC);
    report("auction house if-modified-since", house.lastModified && again.status === 304 ? [] : [`$: expected 304, saw ${house.lastModified ? again.status : "no Last-Modified header"}`]);
    const commodities = await api(bearer, `data/wow/ruleset/1/auctions/${id}/commodities`, {}, DYNAMIC);
    report("auction commodities", commodities.status === 200 ? drift(auctionCommodities(MAPPED_HOUSE), commodities.body) : [`$: the API answered ${commodities.status}`]);
    return;
  }
  report("auction house", [`$: none of the first ${HOUSE_TRIES} houses of the index listed an auction`]);
}

try {
  const bearer = await token();
  await auctionScenarios(bearer);
  await playableScenarios(bearer);
  await achievementScenarios(bearer);
  const { samples, count } = await pick(bearer);
  console.log(`picked ${samples.length} characters of level ${MIN_LEVEL} or more from ${count} public ones`);
  if (samples.length === 0) throw new Transport("no public character of level 10 or more was readable");
  await characterScenarios(bearer, samples);
  await itemMediaScenarios(bearer, samples);
  const guilded = samples.find((sample) => sample.body.guild?.slug);
  if (guilded) await guildScenarios(bearer, guilded.body.guild);
  else console.log("skip   guild: no picked character has a guild");

  const invented = await api(bearer, `profile/wow/character/zq${Math.random().toString(36).slice(2, 8)}-nobody`);
  report("missing character", invented.status === 404 ? [] : [`$: expected 404, saw ${invented.status}`]);
} catch (error) {
  if (!(error instanceof Transport)) throw error;
  console.log(`error: ${error.message}`);
  process.exit(2);
}
process.exit(drifted === 0 ? 0 : 1);
