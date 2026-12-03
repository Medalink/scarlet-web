/**
 * The merged history of a character (docs/DESIGN.md, Battle.net game data, History), checked inside the Battle.net lane:
 * `battlenet:achievements` reads the meaning of each achievement of the stand-in, and `ReadCharacterHistory` merges what
 * Scarlet recorded with what Blizzard stored for invented characters seeded below. The read is called through tinker, and
 * /c/{name} and /players/{name} are fetched over HTTP for what they show of it. The cases: the kinds the reader stores, a level achievement Scarlet's own time agrees with, one
 * attributed to the character and one the account's other warlock (or a sibling of unknown class) leaves with the
 * account, a hidden sibling that proves nothing, a zone that is always the character's, the windows of the snapshots, the lifetime split before and after Scarlet's first sight, and a name no
 * one may read.
 */

import assert from "node:assert/strict";
import { ACHIEVEMENTS } from "../bnet-stub.mjs";
import { expectStatus } from "../support.mjs";
import { expect, expectEqual } from "./bnet.mjs";

export const HISTORY_NAMES = ["Cinder-Vale", "Cinder-Twin", "Cinder-Mote", "Hidden-Ember"];
export const HISTORY_ACCOUNTS = [9990011, 9990012];

const ACTION = String.raw`App\Actions\Public\ReadCharacterHistory`;
const SUBJECT = "Cinder-Vale";
const TWIN = "Cinder-Twin";
const MOTE = "Cinder-Mote";
const HIDDEN = "Hidden-Ember";
const WARLOCK = 9;
const PALADIN = 2;
const ALCHEMY = 171;
const COURT = 900721;
const STAT_NAMED = 900701;
const STAT_UNNAMED = 900702;
const FIRST_SEEN = "2026-03-01T10:00:00Z";
const LATE_SEEN = "2026-03-09T10:00:00Z";
const LOGINS = ["2026-04-01T12:00:00Z", "2026-04-10T12:00:00Z", "2026-04-20T12:00:00Z"];

const DONE = [
  [900601, "2026-03-03T18:04:00Z"],
  [900604, "2026-03-02T09:00:00Z"],
  [900636, "2026-03-08T09:00:00Z"],
  [900602, "2026-03-10T09:00:00Z"],
  [900621, "2026-03-12T09:00:00Z"],
  [900612, "2026-03-14T09:00:00Z"],
  [900631, "2026-03-15T09:00:00Z"],
  [900632, "2026-03-16T09:00:00Z"],
  [900633, "2026-03-17T09:00:00Z"],
  [900634, "2026-03-18T09:00:00Z"],
  [900635, "2026-03-19T09:00:00Z"],
  [900603, "2026-03-20T09:00:00Z"],
  [900611, "2026-03-28T09:00:00Z"],
];
const LEVELS = [[5, "2026-03-01T12:00:00Z"], [10, "2026-03-03T18:00:00Z"], [15, "2026-03-05T08:00:00Z"]];

const SNAPSHOTS = [
  [LOGINS[0], 29, { stats: { 107: 200, 98: 20, 60: 3 }, reps: { [COURT]: [4, 100] }, skills: { [ALCHEMY]: 100 } }],
  [LOGINS[1], 31, { stats: { 107: 300, 98: 25, 60: 4 }, reps: { [COURT]: [4, 900] }, skills: { [ALCHEMY]: 140 } }],
  [LOGINS[2], 34, { stats: { 107: 500, 98: 40, 60: 7, [STAT_NAMED]: 12, [STAT_UNNAMED]: 99 }, reps: { [COURT]: [5, 200] }, skills: { [ALCHEMY]: 230 } }],
];

const at = (text) => `'${text.replace("T", " ").replace("Z", "+00")}'`;
const key = (name) => name.toLowerCase();
const keyList = () => HISTORY_NAMES.map((name) => `'${key(name)}'`).join(", ");

export function historyCleanup() {
  const owned = `(select id from characters where name_key in (${keyList()}))`;

  return `delete from kills where character_id in ${owned}; delete from deaths where character_id in ${owned}; delete from quest_events where character_id in ${owned}; delete from character_levels where character_id in ${owned}; delete from bnet_achievements where id >= 900000;`;
}

function rows(table, columns, character, when, count, values) {
  return `insert into ${table} (at, character_id, session_start, ruleset_id, ${columns}) select ${at(when)}::timestamptz + g * interval '1 minute', c.id, 1, 1, ${values} from generate_series(1, ${count}) g, characters c where c.name_key = '${key(character)}';`;
}

function seed(run) {
  run(`insert into characters (name, name_key, class, first_level, first_seen_at, is_public) values ('${SUBJECT}', '${key(SUBJECT)}', 'WARLOCK', 1, ${at(FIRST_SEEN)}, true), ('${MOTE}', '${key(MOTE)}', null, 1, ${at(FIRST_SEEN)}, true);`);
  run(LEVELS.map(([level, when]) => `insert into character_levels (at, character_id, session_start, ruleset_id, level, reached, seconds, before_seconds, completed) select ${at(when)}, id, 1, 1, ${level}, ${level}, 0, 0, false from characters where name_key = '${key(SUBJECT)}';`).join(" "));
  run([
    rows("kills", "player, counted", SUBJECT, "2026-03-02T10:00:00Z", 120, "false, true"),
    rows("kills", "player, counted", SUBJECT, "2026-04-25T10:00:00Z", 30, "false, true"),
    rows("kills", "player, counted", SUBJECT, "2026-03-03T10:00:00Z", 3, "false, false"),
    rows("kills", "player, counted", SUBJECT, "2026-03-03T12:00:00Z", 2, "true, true"),
    rows("quest_events", "event, counted", SUBJECT, "2026-03-02T10:00:00Z", 8, "'turned_in', true"),
    rows("quest_events", "event, counted", SUBJECT, "2026-04-25T10:00:00Z", 2, "'turned_in', true"),
    rows("quest_events", "event, counted", SUBJECT, "2026-03-02T12:00:00Z", 3, "'accepted', true"),
    rows("deaths", "counted", SUBJECT, "2026-03-02T10:00:00Z", 3, "true"),
    rows("deaths", "counted", SUBJECT, "2026-04-25T10:00:00Z", 1, "true"),
    rows("kills", "player, counted", MOTE, "2026-03-02T10:00:00Z", 3, "false, true"),
  ].join(" "));

  run(`insert into bnet_characters (region, name_key, name, battlenet_id, tier, level, class_id, race_id, gender, faction, ruleset_id, achievement_points, last_login_at, next_at, created_at, updated_at) values
    ('us', '${key(SUBJECT)}', '${SUBJECT}', 9990101, 2, 35, ${WARLOCK}, 1, 'female', 'alliance', 4, 90, ${at(LOGINS[2])}, now() + interval '30 days', now(), now()),
    ('us', '${key(TWIN)}', '${TWIN}', 9990102, 2, 25, ${WARLOCK}, 1, 'female', 'alliance', 4, 10, ${at(LOGINS[2])}, now() + interval '30 days', now(), now());`);
  const body = JSON.stringify({ points: 90, count: DONE.length, done: DONE.map(([id, when]) => [id, Date.parse(when)]) });
  run(`insert into bnet_character_sections (character_id, section, body, fetched_at) select id, 3, '${body}'::jsonb, now() from bnet_characters where name_key = '${key(SUBJECT)}';`);
  for (const [login, level, figures] of SNAPSHOTS) {
    run(`insert into bnet_character_snapshots (character_id, login_at, level, figures, created_at, updated_at) select id, ${at(login)}, ${level}, '${JSON.stringify(figures)}'::jsonb, now(), now() from bnet_characters where name_key = '${key(SUBJECT)}';`);
  }
  run(`insert into bnet_character_snapshots (character_id, login_at, level, figures, created_at, updated_at) select id, ${at(LOGINS[2])}, 25, '${JSON.stringify({ stats: { 107: 77 }, skills: { [ALCHEMY]: 100 } })}'::jsonb, now(), now() from bnet_characters where name_key = '${key(TWIN)}';`);

  run(`insert into accounts (id) values (${HISTORY_ACCOUNTS.join("), (")}); insert into identities (account_id, provider, subject, created_at) values (${HISTORY_ACCOUNTS[0]}, 'battlenet', 'e2e-history-a', now()), (${HISTORY_ACCOUNTS[1]}, 'battlenet', 'e2e-history-b', now());`);
  const claim = (account, name, id, hidden, profile) => `insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) select id, ${id}, '${name}', '${key(name)}', ${hidden}, now(), ${id}, '${JSON.stringify(profile)}'::jsonb from identities where account_id = ${account};`;
  run([
    claim(HISTORY_ACCOUNTS[0], SUBJECT, 9990101, false, { level: 35, playable_class: { id: WARLOCK } }),
    claim(HISTORY_ACCOUNTS[0], TWIN, 9990102, false, { level: 25, playable_class: { id: WARLOCK } }),
    claim(HISTORY_ACCOUNTS[1], HIDDEN, 9990199, true, {}),
  ].join(" "));
  run(`insert into bnet_catalog (kind, id, name) values ('stat', ${STAT_NAMED}, 'Flights taken'), ('reputation', ${COURT}, 'Ember Court') on conflict (kind, id) do update set name = excluded.name;`);
}

const count = (text, part) => text.split(part).length - 1;

async function pagesShowTheHistory(ctx, run, history) {
  const reputations = JSON.stringify([{ id: COURT, tier: 5, raw: 500, value: 500, max: 3000 }]);
  run(`insert into bnet_character_sections (character_id, section, body, fetched_at) select id, 8, '${reputations}'::jsonb, now() from bnet_characters where name_key = '${key(SUBJECT)}';`);

  const character = await ctx.http.page(`/c/${SUBJECT}`);
  expectStatus(character, 200, `GET /c/${SUBJECT}`);
  const text = character.text;
  const lifetime = text.match(/<div><dt>Kills<\/dt><dd>([\d,]+)<\/dd><small>([^<]*)<\/small>/);
  expect(lifetime !== null, "the Lifetime block shows Kills with its split line");
  expectEqual(`${lifetime[1]}|${lifetime[2]}`, "530|150 recorded by Scarlet · 380 not recorded by Scarlet", "the Lifetime kills are one total with the split of Scarlet's part and the part it did not record");
  expectEqual(count(text, 'id="goals-reputation"'), 1, "one Reputation list");
  expectEqual(count(text, "<span>Ember Court</span>"), 1, "a reputation of Blizzard's is listed once");
  expect(!text.includes("Lifetime record") && !text.includes('id="h-rep"') && !text.includes('id="h-prof"'), "the old Blizzard-only Lifetime, Reputation and Professions modules are gone");
  expect(/<dt>Flights taken<\/dt><dd>12<\/dd>/.test(text), "the Statistics block lists a named statistic with its value");
  expect(!text.includes("<dd>99</dd>"), "a statistic with no catalog name is not listed");
  expect(/<h3>April 2026<\/h3>/.test(text) && /<h3>March 2026<\/h3>/.test(text), "the History groups its events by month");
  expect(text.indexOf("<h3>April 2026</h3>") < text.indexOf("<h3>March 2026</h3>"), "the History runs newest first");
  expect(/class="when">between (?:(?!<li>)[^])*?<\/span><span>Reached level 31</.test(text), "a snapshot window reads between two dates");
  expect(/<span class="sc-label">Kills<\/span>\s*<span class="sc-num" data-count="530">530</.test(text), "the head's Kills tile shows the same whole-life total as Lifetime");
  expect(/Ember Adept<small> · account-wide<\/small>/.test(text), "an account-wide event carries the account-wide mark");
  expect(/Reached level 30<\/span>/.test(text) && !/Reached level 30<small> · account-wide/.test(text), "a character's own event carries no account-wide mark");
  expect(![HIDDEN, TWIN, MOTE].some((name) => text.includes(name) || text.includes(name.replace("-", " "))), "the page names no other character of the account");

  const player = await ctx.http.page(`/players/${SUBJECT}`);
  expectStatus(player, 200, `GET /players/${SUBJECT}`);
  const strip = player.text;
  expect(strip.includes('id="h-progress"'), "the player page has the Progression module");
  expect(/<td class="n ">29<\/td><td class="n ">200<\/td><td class="n ">20<\/td><td class="n ">3<\/td>/.test(strip) && /<td class="n ">34<\/td><td class="n ">500<\/td><td class="n ">40<\/td><td class="n ">7<\/td>/.test(strip), "the progression rows give level, kills, quests and deaths of each login");
  expect(strip.indexOf('<td class="n ">34</td>') < strip.indexOf('<td class="n ">29</td>'), "the progression rows run newest first");
  expect(strip.includes("Milestones") && strip.includes("Reached level 34"), "the player page lists the latest milestones");
  expect(!strip.includes("Ember Adept"), "an account-wide event is no milestone of one character");

  run(`update characters set is_public = false where name_key = '${key(SUBJECT)}'`);
  const unseen = history(SUBJECT);
  expect(unseen.events.every((event) => event.source !== "scarlet") && unseen.lifetime.every((row) => row.scarlet_total === null), "a private character's Scarlet record is left out of a history read with no viewer");
  const privatePlayer = await ctx.http.page(`/players/${SUBJECT}`);
  expect(!privatePlayer.text.includes("Reached level 15") && !privatePlayer.text.includes("First seen by Scarlet"), "the player page of a private character shows none of Scarlet's level-ups");
  run(`update characters set is_public = true where name_key = '${key(SUBJECT)}'`);

  expectStatus(await ctx.http.page(`/c/${HIDDEN}`), 404, `GET /c/${HIDDEN} for a hidden name`);
  expectStatus(await ctx.http.page(`/players/${HIDDEN}`), 404, `GET /players/${HIDDEN} for a hidden name`);
  run(`delete from bnet_character_sections where character_id in (select id from bnet_characters where name_key = '${key(SUBJECT)}') and section = 8;`);
}

export async function historyMergesTheSources({ ctx, run, q, artisan, stub }) {
  const history = (name) => JSON.parse(artisan("tinker", `--execute=echo json_encode(app(${ACTION}::class)->handle('${name}'));`).trim());
  const time = (text) => Date.parse(text);
  const named = (result, label, source) => result.events.filter((event) => event.label === label && (source === undefined || event.source === source));
  const one = (result, label, source) => {
    const found = named(result, label, source);
    expectEqual(found.length, 1, `exactly one event reads "${label}"${source ? ` from ${source}` : ""}`);
    return found[0];
  };
  const life = (result, name) => result.lifetime.find((row) => row.key === name);
  const figures = (row) => [row.total, row.blizzard, row.scarlet_after, row.scarlet_total, row.uncounted, row.before_scarlet].map((value) => value ?? "-").join(",");

  artisan("battlenet:names");
  const before = stub.requests().filter((entry) => entry.path.startsWith("/data/wow/achievement/")).length;
  const stored = artisan("battlenet:achievements");
  expect(stored.includes(`${ACHIEVEMENTS.length} of ${ACHIEVEMENTS.length} achievements stored`), `the command stores every achievement of the index, said: ${stored}`);
  expectEqual(stub.requests().filter((entry) => entry.path.startsWith("/data/wow/achievement/")).length - before, ACHIEVEMENTS.length + 1, "the command asks for the index and each achievement once");
  expectEqual(
    q("select string_agg(id || ':' || kind || ':' || coalesce(subject, '-') || ':' || coalesce(amount::text, '-') || ':' || account_wide, ',' order by id) from bnet_achievements where id >= 900000"),
    [
      "900601:level:WARLOCK:10:true", "900602:level:WARLOCK:20:true", "900603:level:WARLOCK:30:true", "900604:level:PALADIN:10:true",
      "900605:other:-:-:true",
      `900611:skill:${ALCHEMY}:150:true`, `900612:skill:${ALCHEMY}:75:true`, "900621:zone:Ashfall:-:false", "900631:dungeons:-:-:true",
      "900632:raid:-:-:true", "900633:pvp:-:-:true", "900634:reputation:-:-:true", "900635:other:-:-:true", "900636:other:-:-:false",
    ].join(","),
    "each achievement is stored with the kind, subject and amount its own fields give, and a class category's criteria amount is no level",
  );
  expectEqual(artisan("battlenet:achievements").includes(`${ACHIEVEMENTS.length} of ${ACHIEVEMENTS.length}`), true, "a second run stores the same rows");
  expectEqual(q("select count(*) from bnet_achievements where id >= 900000"), ACHIEVEMENTS.length, "a second run adds no row");

  try {
    seed(run);

    const result = history(SUBJECT);
    const times = result.events.map((event) => time(event.at));
    expect(times.every((value, index) => index === 0 || times[index - 1] <= value), "the events run oldest first");

    const first = result.events.find((event) => event.kind === "first_seen");
    expectEqual(`${first.source},${first.scope},${first.value},${time(first.at) === time(FIRST_SEEN)},${first.from}`, "scarlet,character,1,true,null", "Scarlet's first sight of the character is its own event");

    const agreed = one(result, "Reached level 10");
    expectEqual(`${agreed.source},${agreed.scope},${time(agreed.at) === time(LEVELS[1][1])},${agreed.agrees}`, "scarlet,character,true,Ember Initiate", "a level Scarlet timed keeps Scarlet's event and notes that Blizzard agrees");
    expectEqual(named(result, "Ember Initiate").length, 0, "Blizzard's agreeing achievement adds no second event");
    expectEqual(`${one(result, "Reached level 15").source},${one(result, "Reached level 5").source}`, "scarlet,scarlet", "every level Scarlet watched is an event");

    const exact = one(result, "Reached level 30");
    expectEqual(`${exact.source},${exact.scope},${time(exact.at) === time("2026-03-20T09:00:00Z")}`, "blizzard,character,true", "the only other warlock of the claiming account is below level 30, so the level is the character's");
    const wide = one(result, "Ember Adept");
    expectEqual(`${wide.source},${wide.scope},${wide.kind}`, "blizzard,account,level", "another warlock of the claiming account at level 25 leaves level 20 with the account");
    expectEqual(one(result, "Lantern Initiate").scope, "account", "a level of another class is the account's");

    const zone = one(result, "Ashfall Walker");
    expectEqual(`${zone.source},${zone.scope},${zone.kind},${time(zone.at) === time("2026-03-12T09:00:00Z")}`, "blizzard,character,zone,true", "a zone is the character's, at Blizzard's exact time");
    expectEqual(one(result, "Boar Slayer").scope, "character", "an achievement of one character is the character's");
    for (const [label, kind] of [["Cinder Depths", "dungeons"], ["Ash King Fallen", "raid"], ["Rank Three", "pvp"], ["Hearth Friend", "reputation"], ["Mug Collector", "other"]]) {
      const event = one(result, label);
      expectEqual(`${event.scope},${event.kind}`, `account,${kind}`, `${label} is the account's`);
    }

    expectEqual(one(result, "Alchemist Journeyman").scope, "character", "a skill the character's own snapshot holds, with no sibling at it, is the character's");
    expectEqual(one(result, "Alchemist Apprentice").scope, "account", "a skill a sibling's snapshot also holds is the account's");

    const windows = result.events.filter((event) => event.source === "snapshot" && event.kind === "level");
    expectEqual(windows.map((event) => event.label).join(), "Reached level 31,Reached level 32,Reached level 33,Reached level 34", "a level with an exact time from Blizzard is not given a window");
    const window = windows[0];
    expectEqual(`${time(window.from) === time(LOGINS[0])},${time(window.at) === time(LOGINS[1])}`, "true,true", "a window runs from one login to the next");
    expectEqual(named(result, "Reached level 30").length, 1, "level 30 has one event");
    expectEqual(`${one(result, "Alchemy skill reached 225").source},${named(result, "Alchemy skill reached 150").length}`, "snapshot,0", "a skill step crossed between snapshots is a window, unless an achievement dates it");
    expectEqual(one(result, "Ember Court standing rose to tier 5").source, "snapshot", "a rise in a reputation tier is a window");

    expectEqual(life(result, "kills").total, 530, "lifetime kills are Blizzard's count at the latest login plus Scarlet's after it");
    expectEqual(figures(life(result, "kills")), "530,500,30,150,380,0", "kills without a first level above 1 leave the gap uncounted");
    expectEqual(`${time(life(result, "kills").blizzard_at) === time(LOGINS[2])}`, "true", "the count is dated by the login of the snapshot");
    expectEqual(figures(life(result, "quests")), "42,40,2,10,32,0", "quests are the turned-in quests only");
    expectEqual(figures(life(result, "deaths")), "8,7,1,4,4,0", "deaths follow the same arithmetic");

    run(`update characters set first_level = 20 where name_key = '${key(SUBJECT)}'`);
    expectEqual(figures(life(history(SUBJECT), "kills")), "530,500,30,150,0,380", "a character first seen at level 20 had the gap before Scarlet");
    run(`update characters set first_level = 1, first_seen_at = ${at(LATE_SEEN)} where name_key = '${key(SUBJECT)}'`);
    expectEqual(figures(life(history(SUBJECT), "kills")), "530,500,30,150,0,380", "a character Scarlet saw after Blizzard's earliest achievement had the gap before Scarlet");
    run(`update characters set first_seen_at = ${at(FIRST_SEEN)} where name_key = '${key(SUBJECT)}'`);

    const stats = result.statistics;
    expect(stats.some((row) => row.id === STAT_NAMED && row.name === "Flights taken" && row.value === 12), "a named statistic is listed with its value");
    expect(!stats.some((row) => row.id === STAT_UNNAMED), "a statistic the catalog has no name for is left out");
    expect(stats.every((row, index) => index === 0 || stats[index - 1].id < row.id), "the statistics run by id");
    assert.deepStrictEqual(result.progress.map((row) => [time(row.at) === time(LOGINS[result.progress.indexOf(row)]), row.level, row.kills, row.quests, row.deaths]), [[true, 29, 200, 20, 3], [true, 31, 300, 25, 4], [true, 34, 500, 40, 7]], "progress has one row for each snapshot, oldest first");

    await pagesShowTheHistory(ctx, run, history);

    run(`update character_claims set profile = '${JSON.stringify({ level: 25, playable_class: { id: PALADIN } })}'::jsonb where name_key = '${key(TWIN)}'`);
    const alone = history(SUBJECT);
    expectEqual(`${one(alone, "Reached level 20", "blizzard").scope}`, "character", "a claiming account with one warlock gives the level to the character");

    run(`update character_claims set profile = '${JSON.stringify({ level: 25 })}'::jsonb where name_key = '${key(TWIN)}'`);
    expectEqual(one(history(SUBJECT), "Ember Adept").scope, "account", "a sibling of unknown class at or above the level could have earned it");
    run(`update character_claims set hidden = true, profile = '${JSON.stringify({ level: 25, playable_class: { id: PALADIN } })}'::jsonb where name_key = '${key(TWIN)}'`);
    expectEqual(one(history(SUBJECT), "Ember Adept").scope, "account", "with a hidden sibling only Scarlet's own time can make a level the character's");
    run(`update character_claims set hidden = false where name_key = '${key(TWIN)}'`);

    run(`delete from character_claims where name_key = '${key(SUBJECT)}'`);
    const unclaimed = history(SUBJECT);
    expectEqual(`${one(unclaimed, "Ember Master").scope},${one(unclaimed, "Alchemist Journeyman").scope},${one(unclaimed, "Reached level 10").source}`, "account,account,scarlet", "a name no one claimed has no account to look at, so only Scarlet's own time makes a level the character's");

    const blizzardOnly = history(TWIN);
    expectEqual(`${blizzardOnly.lifetime.length},${figures(life(blizzardOnly, "kills"))},${life(blizzardOnly, "kills").blizzard_at !== null}`, "1,77,77,-,-,-,-,true", "without a Scarlet character the total is Blizzard's alone");
    const scarletOnly = history(MOTE);
    expectEqual(`${scarletOnly.lifetime.length},${figures(life(scarletOnly, "kills"))},${life(scarletOnly, "kills").blizzard_at ?? "-"},${scarletOnly.progress.length}`, "3,3,-,-,3,-,-,-,0", "without a snapshot the total is Scarlet's alone");
    expectEqual(scarletOnly.events.map((event) => event.kind).join(), "first_seen", "a character with no levels but a first sight has that one event");

    expectEqual(history(HIDDEN), null, "a hidden name has no history");
    expectEqual(history("Nobody-Here"), null, "a name the site knows nothing of has no history");
  } finally {
    run(historyCleanup());
  }
}
