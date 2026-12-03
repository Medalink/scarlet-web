/**
 * GET /c/{name} with Blizzard's data, against the stand-in for Blizzard: the bnet check has read the characters, and this
 * reads the page as a visitor would. It covers a public character with a stored profile (head art, guild and last seen,
 * the lifetime record, achievements, professions, reputations, collections and the durability in a gear tooltip), a public
 * character with no Blizzard row (none of it, and no stylesheet for it), and the same name once its player hid it (nothing
 * from Blizzard). It runs inside the bnet check (which owns the stub, the settings and the clean-up) through
 * `characterPage`, and removes the rows it made.
 */

import { ITEMS } from "../bnet-stub.mjs";
import { expectStatus } from "../support.mjs";

export const CHARACTER_ACCOUNT = 9990007;
const PROFILE = "Ashen-Quill";
const BARE = "Bare-Example";
const MODULES = ['id="h-life"', 'id="h-ach"', 'id="h-prof"', 'id="h-rep"', 'id="h-coll"'];
const FROM_BLIZZARD = ["Lifetime record", "Lantern Hall", 'class="render"', "Durability", "Last seen", ...MODULES];

function expect(condition, message) {
  if (!condition) throw new Error(message);
}

function has(page, text, what) {
  expect(page.text.includes(text), `${what}: the page lacks ${JSON.stringify(text)}`);
}

function lacks(page, text, what) {
  expect(!page.text.includes(text), `${what}: the page has ${JSON.stringify(text)}`);
}

function hasMatch(page, pattern, what) {
  expect(pattern.test(page.text), `${what}: the page lacks ${pattern}`);
}

function cell(name, value) {
  return `<td>${name}</td><td class="n">${value}</td>`;
}

/** `ctx` is the e2e context; `run` and `q` run SQL. */
export async function characterPage({ ctx, run, q }) {
  const key = PROFILE.toLowerCase();
  const shown = async (name, what) => {
    const answer = await ctx.http.page(`/c/${name}`);
    expectStatus(answer, 200, `GET /c/${name} ${what}`);
    return answer;
  };
  try {
    run(`update characters set is_public = true, first_seen_at = now() - interval '20 days', first_level = 5, whole_life = false, level = 60 where name_key = '${key}'`);
    run(`update bnet_guild_members set rank = 1 where name_key = '${key}'`);
    run(`insert into character_gear (character_id, slot, item_id, at) select id, slot, item, now() from characters, (values (1, ${ITEMS.head}), (5, ${ITEMS.chest})) as worn(slot, item) where name_key = '${key}'`);
    run(`insert into characters (name, name_key, class, race, faction, level, is_public, first_seen_at, last_seen_at, whole_life, created_at, updated_at) values ('${BARE}', '${BARE.toLowerCase()}', 'Mage', 'Human', 'Alliance', 30, true, now() - interval '9 days', now() - interval '1 day', true, now(), now())`);

    const page = await shown(PROFILE, "with a stored profile");
    hasMatch(page, /<div class="render"><img src="\/game-art\/renders\/[0-9a-f]{40}\.png" alt="Full-body render of Ashen Quill"/, "the head art");
    hasMatch(page, /href="\/guilds\/lantern-hall-\d+"[^>]*>Lantern Hall<\/a>, rank 1/, "the guild");
    hasMatch(page, /Last seen <time/, "the head");
    hasMatch(page, /<section class="[^"]*\bch-art\b[^"]*" data-replay>/, "the head with art");
    for (const id of MODULES) has(page, id, "the Blizzard modules");
    has(page, "Scarlet first saw Ashen Quill at <b>level 5</b>", "the lifetime record");
    for (const [name, value] of [["Quests completed", "187"], ["Creatures killed", "3,412"], ["Total deaths", "29"], ["Total Honorable Kills", "44"], ["Flight paths taken", "61"]]) has(page, cell(name, value), "the lifetime record");
    lacks(page, "Number of times hearthed", "the lifetime record without that statistic");
    lacks(page, "Total kills", "the lifetime record");
    has(page, '<p class="big">30<small>points from 2 achievements</small></p>', "the achievements");
    expect(page.text.indexOf("<span>Level 20</span>") > 0 && page.text.indexOf("<span>Level 20</span>") < page.text.indexOf("<span>Level 10</span>"), "the achievements list the newest first");
    hasMatch(page, /<ul class="dated"[^>]*>\s*<li><time/, "the achievements");
    expect(!/>All \d+</.test(page.text), "the achievements show an All N link with no page behind it");
    for (const text of ["Alchemy", "150 / 300"]) has(page, text, "the professions");
    has(page, "Stormwind</span><span class=\"val\">Honored<small>500 / 3,000</small></span><span class=\"track\"><i style=\"width:16.7%\"></i></span>", "a reputation with its progress");
    has(page, "Ironforge</span><span class=\"val\">Exalted</span></li>", "an Exalted reputation, tier only");
    for (const label of ["Mounts", "Pets", "Toys"]) has(page, `<dt>${label}</dt><dd>1</dd>`, "the collections");
    has(page, '1 title, wearing <b>Private</b>', "the titles");
    has(page, "Durability 90", "a gear tooltip");
    expect(page.text.split("Durability 90").length - 1 === 2, "each worn item states its durability");

    const bare = await shown(BARE, "with no Blizzard row");
    for (const text of [...FROM_BLIZZARD, "Lifetime record", "Achievements"]) lacks(bare, text, "a character with no Blizzard row");
    expect(!/assets\/armory-[\w-]+\.css/.test(bare.text), "a character with no Blizzard row loads no Blizzard-module stylesheet");

    run(`insert into accounts (id) values (${CHARACTER_ACCOUNT}); insert into identities (account_id, provider, subject, created_at) values (${CHARACTER_ACCOUNT}, 'battlenet', 'e2e-character', now())`);
    const identity = q(`select id from identities where account_id = ${CHARACTER_ACCOUNT}`);
    run(`insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) values (${identity}, 6699, '${PROFILE}', '${key}', true, now(), 1, '{}'::jsonb)`);
    const hidden = await shown(PROFILE, "while its name is hidden");
    for (const text of FROM_BLIZZARD) lacks(hidden, text, "a hidden name");
    expect(!/assets\/armory-[\w-]+\.css/.test(hidden.text), "a hidden name loads no Blizzard-module stylesheet");
    run(`update character_claims set hidden = false where name_key = '${key}'`);
    has(await shown(PROFILE, "once it is shown again"), 'id="h-life"', "a name shown again");
  } finally {
    run(`delete from character_claims where identity_id in (select id from identities where account_id = ${CHARACTER_ACCOUNT}); delete from characters where name_key = '${BARE.toLowerCase()}'; delete from character_gear where character_id in (select id from characters where name_key = '${key}')`);
  }
}
