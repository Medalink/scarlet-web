/**
 * GET /api/v1/installs/me/armory against the stand-in for Blizzard: the check enrolls its own signed install under an
 * account, links characters whose Blizzard data the bnet check has read, and reads the answer back as the app would. It
 * runs inside the bnet check (which owns the stub, the settings and the clean-up) through `armoryAnswer`, and removes
 * every row it made.
 */

import zlib from "node:zlib";
import { InstallClient } from "../client.mjs";
import { GUILD_ID, ITEMS } from "../bnet-stub.mjs";
import { expectError, expectStatus } from "../support.mjs";

export const ARMORY_ACCOUNT = 9990003;
const LABEL = "armory-e2e";
const ROUTE = "GET /api/v1/installs/me/armory";
const OWN = ["Ashen-Quill", "Guild-Hopper", "Odd-Section"];
const CLAIM_ONLY = "Claim-Only";
const CLAIMED = "Pale-Ember";
const HIDDEN = "Odd-Section";
const MEANING = 900006;
const MILESTONE = "Explore Hearthglen";
const MILESTONE_AT = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
const LATER_LOGIN = "2030-01-01 00:00:00+00";
const MEDIA = 2;
const CAP = 50;
const MAX_BYTES = 1_048_576;
const RENDER = /^\/game-art\/renders\/[0-9a-f]{40}\.(png|jpg)$/;

function expect(condition, message) {
  if (!condition) throw new Error(`${ROUTE}: ${message}`);
}

function expectEqual(actual, wanted, what) {
  if (JSON.stringify(actual) !== JSON.stringify(wanted)) throw new Error(`${ROUTE}: ${what}: expected ${JSON.stringify(wanted)}, got ${JSON.stringify(actual)}`);
}

const named = (answer, name) => answer.characters.find((entry) => entry.name === name);

async function read(client, headers = {}) {
  return client.armory({ headers });
}

function bodyOf(answer, what) {
  expectStatus(answer, 200, what);
  expect(answer.json !== null && typeof answer.json === "object", `${what} is not JSON: ${answer.text.slice(0, 200)}`);
  return answer.json;
}

/** `ctx` is the e2e context; `run` and `q` run SQL; `refresh(name)` reads a character through the stub; `php(code)` runs tinker; `setAvatar(version)` changes the stub's avatar. */
export async function armoryAnswer({ ctx, run, q, refresh, php, setAvatar }) {
  const me = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  await me.register();
  const installId = me.installId;
  const key = `armory-answer.${installId}`;
  const kept = () => php(`echo cache()->has('${key}') ? 'yes' : 'no';`);
  try {
    run(`insert into accounts (id) values (${ARMORY_ACCOUNT}); update installs set account_id = ${ARMORY_ACCOUNT} where id = '${installId}'; insert into identities (account_id, provider, subject, created_at) values (${ARMORY_ACCOUNT}, 'battlenet', 'e2e-armory', now());`);
    run(`insert into install_character (install_id, character_id, created_at) select '${installId}', id, now() from characters where name_key in (${OWN.map((name) => `'${name.toLowerCase()}'`).join(", ")})`);
    const identity = q(`select id from identities where account_id = ${ARMORY_ACCOUNT}`);
    const profile = (kind, race, faction, gender) => `'{"playable_class":{"id":${kind}},"playable_race":{"id":${race}},"faction":{"type":"${faction}"},"gender":{"type":"${gender}"},"ruleset":{"id":2}}'::jsonb`;
    run(`insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) values (${identity}, 32, '${CLAIMED}', '${CLAIMED.toLowerCase()}', false, now(), 1, ${profile(9, 3, "HORDE", "MALE")}), (${identity}, 77001, '${CLAIM_ONLY}', '${CLAIM_ONLY.toLowerCase()}', false, now(), 1, ${profile(5, 4, "HORDE", "MALE")}), (${identity}, 14, '${HIDDEN}', '${HIDDEN.toLowerCase()}', true, now(), 1, ${profile(2, 1, "ALLIANCE", "FEMALE")})`);
    run(`insert into bnet_achievements (id, name, category_id, category, account_wide, kind, subject, amount, read_at) values (${MEANING}, '${MILESTONE}', 1, 'Exploration', false, 'zone', 'Hearthglen', null, now())`);
    refresh("Guild-Hopper");
    run("update bnet_characters set expect_id = 4242 where name_key = 'guild-hopper'");
    php(`echo (int) cache()->forget('${key}');`);

    const first = await read(me);
    const answer = bodyOf(first, ROUTE);
    expect(first.headers.get("content-type")?.startsWith("application/json"), `content type ${first.headers.get("content-type")}`);
    expectEqual(first.headers.get("cache-control")?.split(", ").sort(), ["no-cache", "private"], "cache control");
    const tag = first.headers.get("etag");
    expect(/^"[0-9a-f]{12}"$/.test(tag ?? ""), `etag ${tag}`);
    expectEqual(answer.v, 1, "the version");
    expectEqual(`"${answer.revision}"`, tag, "the revision is the etag");
    expectEqual(answer.characters.map((entry) => entry.name).sort(), ["Ashen-Quill", CLAIM_ONLY, "Guild-Hopper", CLAIMED], "the characters of the install and its account, the hidden one left out");
    expect(!first.text.includes(HIDDEN), "a hidden claimed name is in the answer");
    expectEqual(kept(), "yes", "the answer is kept after it is built");

    const ashen = named(answer, "Ashen-Quill");
    expectEqual([ashen.id, ashen.level, ashen.class, ashen.race, ashen.faction, ashen.gender, ashen.points], [6699, 60, 2, 1, "alliance", "female", 120], "Ashen-Quill's profile facts");
    expect(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(ashen.last_login), `last login ${ashen.last_login}`);
    expectEqual(ashen.guild.id, GUILD_ID, "the guild");
    expect(RENDER.test(ashen.art.main) && RENDER.test(ashen.art.avatar), `render paths ${JSON.stringify(ashen.art)}`);
    expectEqual(ashen.gear.map((row) => row[0] + ":" + row[1]), [`HEAD:${ITEMS.head}`, `CHEST:${ITEMS.chest}`], "gear as [slot, item, ...]");
    expectEqual(ashen.ach, [[900006, 1_700_000_000], [900007, 1_700_100_000]], "completed achievements as [id, unix seconds]");
    expectEqual([ashen.quests_done, ashen.title, ashen.titles, ashen.kills, ashen.vitals, ashen.mounts, ashen.pets, ashen.toys], [2, 900001, [900001], 44, [1200, 300], [9], [4], [12]], "counts and ids of the other sections");
    expectEqual(ashen.stats, { 60: 29, 98: 187, 107: 3412, 349: 61, 588: 44, 900100: 12, 900101: 3 }, "statistics as a map by id");
    expectEqual(ashen.rep, [[900072, 5000, 5], [900073, 42000, 7]], "reputations as [faction, raw, tier]");
    expectEqual(ashen.profs[0].slice(0, 4), [171, 2, 150, 300], "professions as [profession, tier, skill, max]");
    expectEqual(ashen.recipes, [1, 2], "recipes sorted");
    expectEqual(ashen.src.id, "battlenet", "a Blizzard fact says so");
    expectEqual(answer.names.ach, { 900006: "Level 10", 900007: "Level 20" }, "achievement names");
    expectEqual(answer.names.rep, { 900072: "Stormwind", 900073: "Ironforge" }, "reputation names");
    expectEqual(answer.names.title, { 900001: "Private {name}" }, "title names");
    expectEqual(answer.names.stat, { 60: "Total deaths", 98: "Quests completed", 107: "Creatures killed", 349: "Flight paths taken", 588: "Total Honorable Kills", 900100: "Total kills", 900101: "Times died" }, "statistic names");
    expect(answer.guilds.some((guild) => guild.id === GUILD_ID && guild.name === "Lantern Hall" && Array.isArray(guild.members)), "the guild of a character is in the answer with its members");
    expect(!JSON.stringify(answer).includes("_links") && !JSON.stringify(answer).includes("https://"), "a Blizzard body or address is in the answer");

    const history = ashen.history;
    expectEqual(history.lifetime.map((row) => row.key), ["kills", "quests", "deaths"], "the lifetime rows Blizzard counts");
    expectEqual(history.lifetime.map((row) => row.total), [3412, 187, 29], "Ashen-Quill's whole-life totals are Blizzard's figures");
    expect(history.lifetime.every((row) => row.scarlet + row.before_scarlet + row.uncounted === row.total), `a lifetime row's parts do not add up to its total: ${JSON.stringify(history.lifetime)}`);
    expectEqual(Object.keys(history.lifetime[0]).sort(), ["before_scarlet", "key", "scarlet", "total", "uncounted"], "a lifetime row's keys");
    expectEqual(Object.keys(history).sort(), ["lifetime", "milestones"], "the keys of a history");
    const milestone = history.milestones.find((entry) => entry.label === MILESTONE);
    expect(milestone !== undefined, `the milestone ${MILESTONE} is missing from ${JSON.stringify(history.milestones)}`);
    expectEqual(Object.keys(milestone).sort(), ["at", "from", "label"], "a milestone's keys");
    expect(MILESTONE_AT.test(milestone.at), `milestone time ${milestone.at}`);
    expectEqual(milestone.from, null, "a dated zone achievement is not a snapshot window");
    expectEqual(named(answer, CLAIM_ONLY).history, undefined, "a name with no Scarlet or Blizzard data has no history");

    const served = await fetch(`${ctx.base}${ashen.art.main}`);
    expect(served.status === 200 && served.headers.get("content-type") === "image/png", `the main render path answered ${served.status} ${served.headers.get("content-type")}`);
    const avatar = await fetch(`${ctx.base}${ashen.art.avatar}`);
    expect(avatar.status === 200 && avatar.headers.get("content-type") === "image/jpeg", `the avatar render path answered ${avatar.status}`);

    const claimed = named(answer, CLAIMED);
    expectEqual([claimed.id, claimed.class, claimed.src.class, claimed.race, claimed.faction], [32, 2, "battlenet", 1, "alliance"], "a claimed character's Blizzard facts win over its claim");
    const claimOnly = named(answer, CLAIM_ONLY);
    expectEqual([claimOnly.class, claimOnly.src.class, claimOnly.faction, claimOnly.id], [5, "claim", "horde", undefined], "a claimed name with no Blizzard row states its claim and says so");
    const hopper = named(answer, "Guild-Hopper");
    expectEqual(Object.keys(hopper).sort(), ["name", "src"], "a name whose Blizzard id is not the one expected gets no Blizzard fact");

    const again = await read(me, { "If-None-Match": tag });
    expectStatus(again, 304, `${ROUTE} with the etag it gave`);
    expectEqual(again.text, "", "a 304 has no body");
    expectEqual(again.headers.get("etag"), tag, "a 304 repeats the etag");
    expectStatus(await read(me, { "If-None-Match": `W/${tag}` }), 304, `${ROUTE} with the weak etag`);
    expectStatus(await read(me, { "If-None-Match": `"000000000000", ${tag}` }), 304, `${ROUTE} with a list that holds the etag`);
    expectStatus(await read(me, { "If-None-Match": '"000000000000"' }), 200, `${ROUTE} with another etag`);

    setAvatar("v3");
    run(`update bnet_characters set sections_login_at = null where name_key = 'ashen-quill'; update bnet_character_sections set fetched_at = now() - interval '8 days' where section = ${MEDIA} and character_id in (select id from bnet_characters where name_key = 'ashen-quill')`);
    refresh("Ashen-Quill");
    const changed = await read(me, { "If-None-Match": tag });
    const next = bodyOf(changed, `${ROUTE} after Blizzard's data changed`);
    expect(changed.headers.get("etag") !== tag && next.revision !== answer.revision, "the etag did not change when a fact changed");
    expect(named(next, "Ashen-Quill").art.avatar !== ashen.art.avatar && RENDER.test(named(next, "Ashen-Quill").art.avatar), "the new avatar is not the answer's");
    expectStatus(await read(me, { "If-None-Match": changed.headers.get("etag") }), 304, `${ROUTE} with the new etag`);

    run(`insert into bnet_character_snapshots (character_id, login_at, level, figures, created_at, updated_at) select id, '${LATER_LOGIN}', 61, '{"stats": {"107": 4000}}'::jsonb, now(), now() from bnet_characters where name_key = 'ashen-quill'`);
    const progressed = await read(me, { "If-None-Match": changed.headers.get("etag") });
    const later = bodyOf(progressed, `${ROUTE} after a snapshot was added`);
    expect(progressed.headers.get("etag") !== changed.headers.get("etag"), "the etag did not change when the history changed");
    expectEqual(named(later, "Ashen-Quill").history.lifetime.find((row) => row.key === "kills").total, 4000, "the lifetime total follows the latest snapshot");

    const steady = (await read(me)).headers.get("etag");
    expectEqual((await read(me)).headers.get("etag"), steady, "two polls with nothing changed gave two etags");
    run(`update bnet_achievements set read_at = read_at + interval '1 day' where id = ${MEANING}`);
    expectEqual((await read(me)).headers.get("etag"), steady, "the daily read time of the achievement meanings moved the etag");
    run("update characters set updated_at = coalesce(updated_at, now()) + interval '1 second' where name_key = 'ashen-quill'");
    const touched = (await read(me)).headers.get("etag");
    expect(touched !== steady, "the etag did not change when Scarlet's own record of a character changed");

    run(`update character_claims set hidden = true where name_key = '${CLAIMED.toLowerCase()}'`);
    const hiddenNow = bodyOf(await read(me), `${ROUTE} after a claim was hidden`);
    expect(named(hiddenNow, CLAIMED) === undefined && !JSON.stringify(hiddenNow).includes(CLAIMED), "a name hidden after the answer was kept is still in it");

    expectError(await me.armory({ sign: false }), 401, "missing_signature", `an unsigned ${ROUTE}`);
    expectStatus(await me.armory({ corrupt: true }), 401, `${ROUTE} with a wrong signature`);
    await ctx.client.register();
    const other = bodyOf(await ctx.client.armory(), `${ROUTE} from another install`);
    expect(other.characters.every((entry) => ![...OWN, CLAIM_ONLY, CLAIMED].includes(entry.name)), "another install's answer holds this install's characters");

    run(`insert into characters (name, name_key, is_public) select 'Cap-' || initcap(chr(97 + n / 26) || chr(97 + n % 26)), lower('Cap-' || chr(97 + n / 26) || chr(97 + n % 26)), true from generate_series(0, 54) as n; insert into install_character (install_id, character_id, created_at) select '${installId}', id, now() from characters where name_key like 'cap-%'`);
    const capped = await read(me);
    const many = bodyOf(capped, `${ROUTE} with 58 characters`);
    expectEqual(many.characters.length, CAP, "the answer is cut at 50 characters");
    expectEqual(many.characters.filter((entry) => entry.name.startsWith("Cap-") && "history" in entry).map((entry) => entry.name), [], "a public character with no events and no Blizzard figure has a history key");
    const gzipped = zlib.gzipSync(Buffer.from(capped.text)).length;
    const each = Buffer.byteLength(JSON.stringify(named(next, "Ashen-Quill")));
    expect(gzipped < MAX_BYTES && Buffer.byteLength(capped.text) < MAX_BYTES, `the answer is ${Buffer.byteLength(capped.text)} bytes, ${gzipped} gzipped`);
    console.log(`armory: a full character of the stub is ${each} bytes of JSON (${zlib.gzipSync(Buffer.from(JSON.stringify(named(next, "Ashen-Quill")))).length} gzipped), so 50 are about ${each * CAP} bytes`);
  } finally {
    run(`delete from bnet_achievements where id = ${MEANING}`);
    run(`delete from install_character where install_id = '${installId}'; delete from characters where name_key like 'cap-%'`);
    try {
      php(`echo (int) cache()->forget('${key}');`);
    } catch (error) {
      console.error(`armory: the kept answer was not forgotten: ${error.message}`);
    }
  }
}
