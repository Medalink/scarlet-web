/**
 * When a profile is read and what a read costs (docs/DESIGN.md, Battle.net game data), checked inside the Battle.net lane
 * after the characters of e2e/checks/bnet.mjs were read from the stand-in: a name seen playing brings a good read forward
 * (never later, never a refused or missing one), a 304 after play is read again in the debounce and a quiet one in 30
 * days, a new login reads the login sections and only the weekly sections that are missing or a week old, the Pacer's
 * hour counter equals the requests the stand-in saw, and `battlenet:enqueue` picks what the hour's request budget fits
 * at 15 requests for a first read and 7 for a re-read, in the order of the four priorities. The check puts back the
 * `next_at`, `seen_at`, `checked_at`, `misses`, `last_modified` and `sections_login_at` of the rows it reads.
 */

import assert from "node:assert/strict";
import { artisanWith, expect, expectEqual } from "./bnet.mjs";

const NS = String.raw`App\Support\Battlenet\\`.slice(0, -1);
const FETCH = String.raw`App\Jobs\FetchCharacter`;
const GUILD_JOB = String.raw`App\Jobs\FetchGuild`;
const BRING_FORWARD = String.raw`App\Actions\Battlenet\BringForwardPlayedCharacters`;
const UNIQUE = String.raw`Illuminate\Bus\UniqueLock`;
const CACHE = String.raw`Illuminate\Contracts\Cache\Repository`;
const SUBJECT = { logged: 2, uploader: 3 };
const BUDGET = 21_600;
const FIRST_READ = 15;
const REREAD = 7;
const ONE_SHORT = -1;
const CLAIM_ACCOUNT = 9990009;
const GUILD_ID = 900090;
const ASHEN = "ashen-quill";
const SAVED = "e2e_cadence_saved";
const SAVED_COLUMNS = ["next_at", "seen_at", "checked_at", "misses", "last_modified", "sections_login_at"];
const SECTION_COUNT = 14;

const LOGIN_PATHS = ["equipment", "achievements/statistics", "reputations", "professions", "specializations", "statistics"];
const MEDIA = 2;
const ACHIEVEMENTS = 3;
const TITLES = 9;
const QUESTS = 11;
const PETS = 13;

const BRING = {
  "Bring-Uploader": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "2 hours", next: "30 days", wants: 240 },
  "Bring-Logged": { tier: SUBJECT.logged, seen: "30 minutes", checked: "2 hours", next: "30 days", wants: 1320 },
  "Bring-Old": { tier: SUBJECT.uploader, seen: "8 hours", checked: "10 hours", next: "30 days", wants: -240 },
  "Bring-Fresh": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "10 hours", next: "30 days", wants: 30 },
  "Bring-Sooner": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "2 hours", next: "2 hours", wants: 120 },
  "Bring-Idle": { tier: SUBJECT.uploader, seen: "3 hours", checked: "2 hours", next: "30 days", wants: 43_200 },
  "Bring-Held": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "2 hours", next: "30 minutes", wants: 30 },
  "Bring-Refused": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "2 hours", next: "22 hours", wants: 1320 },
  "Bring-Missing": { tier: SUBJECT.uploader, seen: "30 minutes", checked: "2 hours", next: "166 hours", wants: 9960 },
};

const PICKS = {
  "Pick-Other": { tier: SUBJECT.logged, waited: "20 hours" },
  "Pick-Newer": { tier: SUBJECT.logged, waited: "3 hours" },
  "Pick-Guild": { tier: SUBJECT.logged, waited: "9 hours" },
  "Pick-Upload": { tier: SUBJECT.uploader, waited: "5 hours" },
  "Pick-Recent": { tier: SUBJECT.uploader, waited: "2 hours" },
  "Pick-Claimed": { tier: SUBJECT.logged, waited: "1 hour" },
};
const PICK_ORDER = ["pick-claimed", "pick-upload", "pick-recent", "pick-guild", "pick-other", "pick-newer"];

const key = (name) => name.toLowerCase();
const list = (names) => names.map((name) => `'${key(name)}'`).join(", ");
const minutesAhead = (q, name) => Number(q(`select round(extract(epoch from next_at - now()) / 60.0)::int from bnet_characters where name_key = '${key(name)}'`));
const near = (q, name, wanted, what) => expect(Math.abs(minutesAhead(q, name) - wanted) <= 2, `${what}: expected ${wanted} minutes from now, got ${minutesAhead(q, name)}`);

export async function cadence({ run, q, row, stub, settings }) {
  const tinker = (code) => artisanWith(settings, "tinker", `--execute=${code}`).trim();
  const enroll = () => artisanWith(settings, "battlenet:enroll");
  const clean = () => {
    run(`delete from bnet_guilds where battlenet_id = ${GUILD_ID}; delete from accounts where id = ${CLAIM_ACCOUNT}; delete from bnet_characters where name_key like 'bring-%' or name_key like 'pick-%'`);
  };
  const save = () => run(`drop table if exists ${SAVED}; create table ${SAVED} as select id, ${SAVED_COLUMNS.join(", ")} from bnet_characters where name_key not like 'bring-%' and name_key not like 'pick-%'`);
  const restore = () => run(`update bnet_characters set ${SAVED_COLUMNS.map((column) => `${column} = saved.${column}`).join(", ")} from ${SAVED} as saved where saved.id = bnet_characters.id; drop table if exists ${SAVED}`);

  save();
  clean();
  artisanWith({}, "cache:forget", "battlenet:pause");
  try {
    broughtForward({ run, q, enroll });
    sectionsFollowTheCadence({ run, q, row, stub, settings });
    afterAReadTheNextOneFollowsTheOutcome({ run, q, tinker, settings });
    pacerCountsWhatTheStubSaw({ run, tinker, stub, settings });
    pacerHoldsAtItsCeiling({ tinker });
    pickedByBudgetAndPriority({ run, q, tinker });
  } finally {
    tinker(`$redis = app('redis'); $redis->del(${NS}Pacer::budgetKey()); $redis->del(${NS}Pacer::reservedKey()); Cache::forget(${NS}Pacer::pauseKey());`);
    clean();
    restore();
  }
}

function broughtForward({ run, q, enroll }) {
  const values = Object.entries(BRING).map(([name, spec]) => `('us', '${key(name)}', '${name}', ${spec.tier}, now() - interval '${spec.seen}', now() - interval '${spec.checked}', now() + interval '${spec.next}', now(), now())`);
  run(`insert into bnet_characters (region, name_key, name, tier, seen_at, checked_at, next_at, created_at, updated_at) values ${values.join(", ")}`);

  const output = enroll();
  expect(/(\d+) brought forward/.test(output), `the enroll run reports the rows it brought forward: ${output}`);
  near(q, "Bring-Uploader", BRING["Bring-Uploader"].wants, "an Uploader seen playing is read 6 hours after its last read");
  near(q, "Bring-Logged", BRING["Bring-Logged"].wants, "a Logged name seen playing is read 24 hours after its last read");
  near(q, "Bring-Old", BRING["Bring-Old"].wants, "a name whose debounce has passed is due now");
  near(q, "Bring-Fresh", BRING["Bring-Fresh"].wants, "a name seen after its debounce is read an hour after it was seen");
  near(q, "Bring-Sooner", BRING["Bring-Sooner"].wants, "a read already due sooner is never moved later");
  near(q, "Bring-Idle", BRING["Bring-Idle"].wants, "a name not seen since its last read keeps its time");
  near(q, "Bring-Held", BRING["Bring-Held"].wants, "a read due within the retry hold keeps its time");
  near(q, "Bring-Refused", BRING["Bring-Refused"].wants, "play does not pull forward a row whose last read was refused");
  near(q, "Bring-Missing", BRING["Bring-Missing"].wants, "play does not pull forward a row whose last read found it missing");
  expectEqual(q(`select count(*) from bnet_characters where name_key in (${list(["Bring-Old"])}) and next_at <= now()`), 1, "a brought forward read in the past is due");
}

function sectionsFollowTheCadence({ run, q, row, stub, settings }) {
  const ours = `character_id in (select id from bnet_characters where name_key = '${ASHEN}')`;
  const refresh = () => artisanWith(settings, "battlenet:refresh", ASHEN);
  const asked = (before) => stub.sectionRequests(ASHEN).slice(before).map((request) => request.path.replace(`/profile/wow/character/${ASHEN}/`, "")).sort();
  const login = `update bnet_characters set sections_login_at = last_login_at - interval '1 day' where name_key = '${ASHEN}'`;

  expectEqual(q(`select count(*) from bnet_character_sections where ${ours}`), SECTION_COUNT, "the character starts with every section stored");
  run(`update bnet_character_sections set fetched_at = now() - interval '8 days' where section in (${ACHIEVEMENTS}, ${QUESTS}) and ${ours}; update bnet_character_sections set fetched_at = now() - interval '6 days' where section = ${MEDIA} and ${ours}; delete from bnet_character_sections where section = ${TITLES} and ${ours}; ${login}`);
  let before = stub.sectionRequests(ASHEN).length;
  refresh();
  assert.deepStrictEqual(asked(before), [...LOGIN_PATHS, "achievements", "quests/completed", "titles"].sort(), "a new login reads the six login sections and the weekly sections that are a week old or missing");
  expectEqual(q(`select count(*) from bnet_character_sections where ${ours}`), SECTION_COUNT, "the missing weekly section is stored again");
  expectEqual(row("Ashen-Quill", "sections_login_at = last_login_at"), "t", "the read keeps the login its sections follow");

  before = stub.sectionRequests(ASHEN).length;
  refresh();
  expectEqual(asked(before).length, 0, "a read of a login already read asks for no section");

  run(`delete from bnet_character_sections where section = ${PETS} and ${ours}`);
  before = stub.sectionRequests(ASHEN).length;
  refresh();
  assert.deepStrictEqual(asked(before), ["collections/pets"], "a read of a login already read asks only for the section that is missing");

  run(login);
  before = stub.sectionRequests(ASHEN).length;
  refresh();
  assert.deepStrictEqual(asked(before), [...LOGIN_PATHS].sort(), "a new login with every weekly section under a week old reads the six login sections only");
  expectEqual(stub.sectionRequests(ASHEN).length - before, LOGIN_PATHS.length, "a new-login read with fresh weekly sections asks for six sections after its profile");
}

function afterAReadTheNextOneFollowsTheOutcome({ run, q, tinker, settings }) {
  const refresh = (name) => artisanWith(settings, "battlenet:refresh", key(name));
  const played = (name, seen, checked) => run(`update bnet_characters set seen_at = now() - interval '${seen}', checked_at = now() - interval '${checked}' where name_key = '${key(name)}'`);
  const bringForward = () => tinker(`echo app(${BRING_FORWARD}::class)->handle();`);
  const playedAfterTheRead = (name) => {
    run(`update bnet_characters set seen_at = checked_at + interval '1 minute' where name_key = '${key(name)}'`);
    bringForward();
  };

  for (const [name, debounce, who] of [["Ashen-Quill", 360, "an Uploader"], ["Pale-Ember", 1440, "a Logged name"]]) {
    played(name, "10 minutes", "2 hours");
    refresh(name);
    near(q, name, debounce, `a 304 on ${who} seen playing since its last read is retried after its debounce`);
    refresh(name);
    near(q, name, 43_200, `a 304 with no play since the last read puts ${who} 30 days out`);
  }

  played(ASHEN, "7 hours", "8 hours");
  refresh(ASHEN);
  near(q, ASHEN, 43_200, "a 304 on a name seen before its debounce began puts it 30 days out");

  refresh(ASHEN);
  playedAfterTheRead(ASHEN);
  near(q, ASHEN, 360, "a name that played after a good read is brought forward to its debounce");

  refresh("Odd-Body");
  near(q, "Odd-Body", 1440, "a refused profile is held a day");
  playedAfterTheRead("Odd-Body");
  near(q, "Odd-Body", 1440, "a name that played after a refused read keeps its hold");
}

function pacerCountsWhatTheStubSaw({ run, tinker, stub, settings }) {
  const hourCount = () => tinker(`echo ${NS}Pacer::budgetKey().' '.(int) app('redis')->get(${NS}Pacer::budgetKey());`).split(" ");
  const sent = () => stub.requests().filter((request) => request.path !== "/token" && !request.path.startsWith("/_stub")).length;
  const measured = (name) => {
    for (let attempt = 0; attempt < 2; attempt++) {
      const [hourBefore, usedBefore] = hourCount();
      const sentBefore = sent();
      artisanWith(settings, "battlenet:refresh", name);
      const [hourAfter, usedAfter] = hourCount();
      if (hourBefore === hourAfter) return { counted: Number(usedAfter) - Number(usedBefore), asked: sent() - sentBefore };
    }
    throw new Error("the UTC hour turned during two reads of one character in a row");
  };

  for (const [name, before, what] of [
    [ASHEN, "", "a 304"],
    [ASHEN, "update bnet_characters set last_modified = null where name_key = 'ashen-quill'", "a full profile read"],
    ["dusk-marrow", "", "a 404"],
  ]) {
    if (before !== "") run(before);
    const { counted, asked } = measured(name);
    expect(asked > 0, `${what}: the stand-in saw no request`);
    expectEqual(counted, asked, `${what}: the hour counter moved by as many requests as the stand-in saw`);
  }
}

function pacerHoldsAtItsCeiling({ tinker }) {
  const answers = tinker(`config(['scarlet.battlenet.requests_per_hour_ceiling' => 5]); $redis = app('redis'); $pacer = app(${NS}Pacer::class); $redis->set(${NS}Pacer::budgetKey(), 5, 'EX', 600); $held = $pacer->admit(); $paused = $pacer->pausedFor(); Cache::forget(${NS}Pacer::pauseKey()); $redis->set(${NS}Pacer::budgetKey(), 4, 'EX', 600); echo ($held ?? 'free').' '.($paused ?? 'free').' '.($pacer->admit() ?? 'free');`).split(" ");
  const [held, paused, below] = answers;
  expect(Number(held) > 0 && Number(held) <= 3600, `a count at the ceiling holds the request until the hour turns: ${answers.join(" ")}`);
  expect(Number(paused) > 0, `a count at the ceiling starts the pause every request honours: ${answers.join(" ")}`);
  expectEqual(below, "free", "a count under the ceiling lets the request go");
}

function pickedByBudgetAndPriority({ run, q, tinker }) {
  const values = Object.entries(PICKS).map(([name, spec]) => `('us', '${key(name)}', '${name}', ${spec.tier}, now(), now() - interval '${spec.waited}', now(), now())`);
  run(`update bnet_characters set next_at = now() + interval '1 day' where name_key not like 'pick-%'; insert into bnet_characters (region, name_key, name, tier, seen_at, next_at, created_at, updated_at) values ${values.join(", ")}`);
  run(`insert into bnet_guilds (region, battlenet_id, slug, name, created_at, updated_at) values ('us', ${GUILD_ID}, 'pick-guild', 'Pick Guild', now(), now()); insert into bnet_guild_members (guild_id, name_key, name, level, class_id, race_id) select id, member, member, 30, 2, 1 from bnet_guilds, (values ('pick-upload'), ('pick-guild')) as members (member) where battlenet_id = ${GUILD_ID}`);
  run(`insert into accounts (id) values (${CLAIM_ACCOUNT}); insert into identities (account_id, provider, subject, created_at) values (${CLAIM_ACCOUNT}, 'battlenet', 'e2e-cadence', now()); insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) select id, 9991, 'Pick-Claimed', 'pick-claimed', false, now(), 1, '{}'::jsonb from identities where subject = 'e2e-cadence'`);

  const names = new Map(q("select string_agg(id || ':' || name_key, ',') from bnet_characters where name_key like 'pick-%'").split(",").map((pair) => pair.split(":")));
  const makeDue = () => run(`update bnet_characters set next_at = now() - waited from (values ${Object.entries(PICKS).map(([name, spec]) => `('${key(name)}', interval '${spec.waited}')`).join(", ")}) as due (name_key, waited) where bnet_characters.name_key = due.name_key`);
  const picked = (room, { limit, guildJobs = 0, runs = 1 } = {}) => {
    makeDue();
    const options = limit === undefined ? "[]" : `['--limit' => ${limit}]`;
    const queued = guildJobs === 0 ? "" : `foreach (range(1, ${guildJobs}) as $i) { ${GUILD_JOB}::dispatch(${GUILD_ID} + $i)->onQueue(config('scarlet.queues.battlenet_bulk')); } `;
    const enqueue = `Artisan::call('battlenet:enqueue', ${options}); `.repeat(runs);
    const ids = tinker(`$redis = app('redis'); $redis->del(${NS}Pacer::reservedKey()); $redis->set(${NS}Pacer::budgetKey(), ${BUDGET - room}, 'EX', 600); Queue::fake(); ${queued}${enqueue}$unique = new ${UNIQUE}(app(${CACHE}::class)); foreach ([${FETCH}::class, ${GUILD_JOB}::class] as $class) { foreach (Queue::pushed($class) as $job) { $unique->release($job); } } echo Queue::pushed(${FETCH}::class)->map(fn ($job) => $job->characterId)->implode(',');`);

    return ids === "" ? [] : ids.split(",").map((id) => names.get(id));
  };
  const three = 3 * FIRST_READ;

  assert.deepStrictEqual(picked(BUDGET), PICK_ORDER, "due characters are picked claimed first, then Uploaders, then members of a guild with an Uploader, then the rest, the longest waiting first within each");
  assert.deepStrictEqual(picked(three + FIRST_READ + ONE_SHORT), PICK_ORDER.slice(0, 3), "a room of 59 requests fits three first reads of 15 and no fourth");
  assert.deepStrictEqual(picked(three + ONE_SHORT), PICK_ORDER.slice(0, 2), "a room one request short of three first reads picks two, where a flat 7 would pick six");
  assert.deepStrictEqual(picked(2 * FIRST_READ + ONE_SHORT), PICK_ORDER.slice(0, 1), "a room one request short of two first reads picks one");
  assert.deepStrictEqual(picked(FIRST_READ + ONE_SHORT), [], "a room under a first read's fifteen requests picks none");
  assert.deepStrictEqual(picked(-500), [], "a counter past the budget picks none");
  assert.deepStrictEqual(picked(BUDGET, { limit: 2 }), PICK_ORDER.slice(0, 2), "enqueue_limit still caps the pick when the budget has room");
  expectEqual(q("select count(*) from bnet_characters where name_key like 'pick-%' and next_at > now()"), 2, "a picked row is held for the hour and a row left waiting stays due");

  run(`insert into bnet_character_sections (character_id, section, body, fetched_at) select id, section, '{}'::jsonb, now() from bnet_characters, generate_series(1, ${SECTION_COUNT}) as section where name_key = 'pick-claimed'; update bnet_characters set sections_login_at = now() where name_key = 'pick-claimed'`);
  assert.deepStrictEqual(picked(REREAD + 2 * FIRST_READ), PICK_ORDER.slice(0, 3), "a row with every section current costs 7, so a room of 37 fits it and two first reads");
  assert.deepStrictEqual(picked(REREAD + 2 * FIRST_READ + ONE_SHORT), PICK_ORDER.slice(0, 2), "a room of 36 fits the re-read and one first read only");

  assert.deepStrictEqual(picked(REREAD + three + ONE_SHORT, { guildJobs: 100 }), PICK_ORDER.slice(0, 3), "queued guild jobs do not shrink the character budget");
  assert.deepStrictEqual(picked(REREAD + three + ONE_SHORT, { runs: 2 }), PICK_ORDER.slice(0, 3), "a second enqueue finds the first one's queued reads already counted against the hour");
}
