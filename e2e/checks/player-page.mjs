/**
 * GET /players/{name} with Blizzard's data, against the stand-in for Blizzard: the bnet check has read the characters
 * and the guild roster, and this reads the page as a visitor would. It covers a name with a stored profile (head, gear,
 * talents), a logged name with a profile and one with none (the page without Blizzard's modules), a name only a guild
 * roster holds, a name nothing holds, and a hidden name. It runs inside the bnet check (which owns the stub, the settings
 * and the clean-up) through `playerPage`, and removes the rows it made. The hidden-name check before it purges and reads
 * the profile name again, which leaves its roster row without a rank, so this sets the rank it reads.
 */

import { ITEMS, TREES } from "../bnet-stub.mjs";
import { expectStatus } from "../support.mjs";

export const PLAYER_ACCOUNT = 9990005;
const PROFILE = "Ashen-Quill";
const LOGGED_PROFILE = "Pale-Ember";
const LOGGED_BARE = "Late-Comer";
const ROSTER_ONLY = "New-Face";
const NOBODY = "Nobody-Blizzard";
const ROUTE = (name) => `GET /players/${name}`;
const GEAR_LEVELS = [[ITEMS.head, 60], [ITEMS.chest, 50]];

function expect(condition, message) {
  if (!condition) throw new Error(message);
}

function has(page, text, what) {
  expect(page.text.includes(text), `${what}: the page lacks ${JSON.stringify(text)}`);
}

function lacks(page, text, what) {
  expect(!page.text.includes(text), `${what}: the page has ${JSON.stringify(text)}`);
}

/** `ctx` is the e2e context; `run` and `q` run SQL; `artisan(...args)` runs artisan against the stub. */
export async function playerPage({ ctx, run, q, artisan }) {
  const page = async (name) => ctx.http.page(`/players/${name}`);
  const shown = async (name, what) => {
    const answer = await page(name);
    expectStatus(answer, 200, `${ROUTE(name)} ${what}`);
    return answer;
  };
  try {
    artisan("battlenet:names");
    expect(Number(q(`select count(*) from bnet_catalog where kind = 'specialization' and parent_id = 2 and id in (${TREES.map(([id]) => id).join(", ")})`)) === TREES.length, "battlenet:names stores each tree of the class under its class");
    expect(q("select name from bnet_catalog where kind = 'race' and id = 1") === "Human" && q("select count(*) from bnet_catalog where kind = 'class'") === "0", "battlenet:names stores the race names, and no class names: those are PlayerClass's");

    run(`update bnet_guild_members set rank = 1 where name_key = '${PROFILE.toLowerCase()}'`);
    const profile = await shown(PROFILE, "with a stored profile");
    has(profile, "Level 60 Human Paladin", "the head");
    has(profile, "Alliance", "the head");
    has(profile, "Lantern Hall", "the guild");
    has(profile, "rank 1", "the guild rank");
    has(profile, "Last seen", "the head");
    expect(/<img class="avatar" src="\/game-art\/renders\/[0-9a-f]{40}\.jpg"/.test(profile.text), "the head shows the stored avatar");
    has(profile, 'id="h-gear"', "the gear module");
    has(profile, `href="/items/${ITEMS.head}"`, "the gear module");
    has(profile, "Candle Cowl", "the gear module");
    has(profile, "Candle Tunic", "the gear module");
    lacks(profile, "Item level", "the gear module without a known item level");
    lacks(profile, "Average item level", "the gear module without a known item level");
    has(profile, 'id="h-talents"', "the talents module");
    for (const [, tree] of TREES) has(profile, tree, "the talents module");
    expect(/Spent <b>31<\/b> of 51 points/.test(profile.text), "the talents module states the points spent of the points a level 60 gives");
    has(profile, "No fights logged with this player.", "the fights module");
    lacks(profile, "Durability", "the gear module");

    run(`insert into items (item_id, item_level, quality, updated_at) values ${GEAR_LEVELS.map(([id, level]) => `(${id}, ${level}, 4, now())`).join(", ")}`);
    const levelled = await shown(PROFILE, "with item levels in the item dictionary");
    has(levelled, "Item level", "the gear module");
    expect(/Average item level <b>55<\/b> over 2 items\./.test(levelled.text), "the gear module states the average item level over the items that have one");

    const logged = await shown(LOGGED_PROFILE, "logged with a stored profile");
    has(logged, "Fights logged", "the totals");
    has(logged, "From logs", "the logged modules");
    has(logged, 'id="h-gear"', "the gear module of a logged name");

    const bare = await shown(LOGGED_BARE, "logged with no Blizzard row");
    lacks(bare, 'id="h-gear"', "a name with no Blizzard row");
    lacks(bare, 'id="h-talents"', "a name with no Blizzard row");
    lacks(bare, 'class="avatar"', "a name with no Blizzard row");
    lacks(bare, "From logs", "a name with no Blizzard row");
    has(bare, ": fights and gear", "a name with no Blizzard row");

    const roster = await shown(ROSTER_ONLY, "known only from a guild roster");
    has(roster, "Level 12 Human Paladin", "the roster head");
    has(roster, "Lantern Hall", "the roster guild");
    has(roster, "rank 4", "the roster rank");
    has(roster, "Guild roster read", "the roster head");
    lacks(roster, 'id="h-gear"', "a name only a roster holds");
    lacks(roster, 'id="h-talents"', "a name only a roster holds");
    lacks(roster, "Last seen", "a name only a roster holds");
    has(roster, "No fights logged with this player.", "the roster page");
    lacks(roster, "From logs", "a name only a roster holds");

    expectStatus(await page(NOBODY), 404, `${ROUTE(NOBODY)} for a name nothing holds`);

    run(`insert into accounts (id) values (${PLAYER_ACCOUNT}); insert into identities (account_id, provider, subject, created_at) values (${PLAYER_ACCOUNT}, 'battlenet', 'e2e-player', now())`);
    const identity = q(`select id from identities where account_id = ${PLAYER_ACCOUNT}`);
    run(`insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) values (${identity}, 32, '${LOGGED_PROFILE}', '${LOGGED_PROFILE.toLowerCase()}', true, now(), 1, '{}'::jsonb)`);
    const hidden = await page(LOGGED_PROFILE);
    expectStatus(hidden, 404, `${ROUTE(LOGGED_PROFILE)} while hidden`);
    for (const text of ["Candle Cowl", "Lantern Hall", "Ember Path", "Level 60"]) lacks(hidden, text, "a hidden name");
    run(`update character_claims set hidden = false where name_key = '${LOGGED_PROFILE.toLowerCase()}'`);
    await shown(LOGGED_PROFILE, "once it is shown again");
  } finally {
    run(`delete from character_claims where identity_id in (select id from identities where account_id = ${PLAYER_ACCOUNT}); delete from items where item_id in (${GEAR_LEVELS.map(([id]) => id).join(", ")})`);
  }
}
