/**
 * GET /guilds/{slug} against the guilds the bnet check has read from the stand-in for Blizzard: the roster of Lantern Hall
 * as its v2 read left it, a second guild of the same name with 55 members, an empty guild and a guild of another region.
 * It runs inside the bnet check (which owns the stub, the settings and the clean-up) through `guildPage`, and removes every
 * row it made but the two race names it reads, which `battlenet:names` keeps the same. Every read carries a `v` value of its own, which the edge cache keeps in its key, so no read finds an
 * answer an earlier read or an earlier run left behind.
 */

import { GUILD_ID } from "../bnet-stub.mjs";
import { expectStatus } from "../support.mjs";

const HALL = "lantern-hall";
const BIG_ID = 900055;
const EMPTY_ID = 900056;
const OTHER_REGION_ID = 900078;
export const GUILD_ACCOUNT = 9990006;
const SHOWN = "ashen-quill";
const HIDDEN = "new-face";
const BIG = 55;
const PER_PAGE = 50;
const ROW = /<tr class="(lo)?" data-class="([A-Z]+)"><td><i class="dotc" aria-hidden="true"><\/i><a href="([^"]+)">([^<]+)<\/a>(<span class="tag">Scarlet<\/span>)?<\/td><td class="n">(\d+)<\/td><td class="cls">([^<]*)<\/td><td class="race">([^<]*)<\/td><td>([^<]*)<\/td><\/tr>/g;

function expect(condition, message) {
  if (!condition) throw new Error(`GET /guilds/{slug}: ${message}`);
}

function expectEqual(actual, wanted, what) {
  if (JSON.stringify(actual) !== JSON.stringify(wanted)) throw new Error(`GET /guilds/{slug}: ${what}: expected ${JSON.stringify(wanted)}, got ${JSON.stringify(actual)}`);
}

const rowsOf = (html) => [...html.matchAll(ROW)].map(([, low, , href, name, scarlet, level, className, race, rank]) => ({ low: low !== undefined, href, name, scarlet: scarlet !== undefined, level: Number(level), className, race, rank }));
const textOf = (html) => html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ");
const names = (html) => rowsOf(html).map((row) => row.name);

/** `ctx` is the e2e context; `run` runs SQL. */
export async function guildPage({ ctx, run }) {
  let reads = 0;
  const nonce = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
  const read = async (route, options = {}) => {
    reads += 1;
    const joiner = route.includes("?") ? "&" : "?";
    return ctx.http.page(`${route}${joiner}v=${nonce}-${reads}`, options);
  };
  const ok = async (route, what) => {
    const answer = await read(route);
    expectStatus(answer, 200, what);
    return answer.text;
  };
  const hall = `/guilds/${HALL}-${GUILD_ID}`;
  const big = `/guilds/${HALL}-${BIG_ID}`;

  try {
    run("insert into bnet_catalog (kind, id, name) values ('race', 1, 'Human'), ('race', 2, 'Orc') on conflict (kind, id) do nothing");
    run(`insert into bnet_guilds (battlenet_id, region, slug, name, faction, ruleset_id, roster_at, next_at, created_at, updated_at) values (${BIG_ID}, 'us', '${HALL}', 'Lantern Hall', 'horde', 2, now() - interval '2 hours', now() + interval '2 days', now(), now()), (${EMPTY_ID}, 'us', 'quiet-hall', 'Quiet Hall', 'alliance', 2, null, now() + interval '2 days', now(), now()), (${OTHER_REGION_ID}, 'eu', '${HALL}', 'Lantern Hall', 'alliance', 2, now(), now() + interval '2 days', now(), now())`);
    run(`insert into bnet_guild_members (guild_id, name_key, name, level, class_id, race_id, rank) select g.id, 'roster-' || lpad(i::text, 2, '0'), 'Roster-' || lpad(i::text, 2, '0'), i, case when i % 2 = 0 then 8 else 2 end, 1 + i % 2, case when i = ${BIG} then 0 else i % 5 + 1 end from bnet_guilds g, generate_series(1, ${BIG}) i where g.region = 'us' and g.battlenet_id = ${BIG_ID}`);

    const before = await ok(hall, "a guild page");
    const first = textOf(before);
    expect(first.includes("Lantern Hall") && first.includes("Alliance") && first.includes("3 members") && /Read .+ ago|Read /.test(first), `the head names the guild, its faction, its three members and when the roster was read: ${first.slice(0, 400)}`);
    expect(/Members\s*3\s*Level 60s\s*1\s*Public on Scarlet\s*0\s*Classes\s*1/.test(first), `the figures are members, level 60s, public on Scarlet and classes: ${first.slice(0, 600)}`);
    expectEqual(names(before).sort(), ["Ashen Quill", "New Face", "Tiny Sprout"], "the roster lists every stored member, one below level 10 among them");
    const tiny = rowsOf(before).find((row) => row.name === "Tiny Sprout");
    expectEqual([tiny.low, tiny.level, tiny.scarlet, tiny.href, tiny.className, tiny.race, tiny.rank], [true, 5, false, "/players/Tiny-Sprout", "Paladin", "Human", "Rank 4"], "a member below level 10 is listed, dimmed, and links the player page");
    expect(rowsOf(before).every((row) => !row.scarlet && row.href.startsWith("/players/")), "a member with no public Scarlet character links the player page and has no Scarlet tag");

    run(`update characters set is_public = false where name_key = '${SHOWN}'`);
    const stillPrivate = await ok(hall, "a guild page whose member is not public");
    expectEqual(rowsOf(stillPrivate).filter((row) => row.scarlet).length, 0, "a character with is_public false gets no Scarlet tag");

    run(`update characters set is_public = true where name_key = '${SHOWN}'`);
    run(`insert into accounts (id) values (${GUILD_ACCOUNT}); insert into identities (account_id, provider, subject, created_at) values (${GUILD_ACCOUNT}, 'battlenet', 'e2e-guild', now())`);
    const identity = run(`select id from identities where account_id = ${GUILD_ACCOUNT}`).trim();
    run(`insert into character_claims (identity_id, battlenet_id, name, name_key, hidden, claimed_at, wow_account_id, profile) values (${identity}, 42, 'New-Face', '${HIDDEN}', true, now(), 1, '{}'::jsonb)`);
    const after = await ok(hall, "a guild page with a public and a hidden member");
    const second = textOf(after);
    expectEqual(names(after), ["Ashen Quill", "Tiny Sprout"], "a hidden name is not listed, and the rest keep their rank order");
    expect(!second.includes("New Face") && !second.includes("New-Face"), "a hidden name is nowhere on the page");
    expect(second.includes("2 members") && /Members\s*2\s*Level 60s\s*1\s*Public on Scarlet\s*1/.test(second), `a hidden name is not counted: ${second.slice(0, 600)}`);
    const quill = rowsOf(after).find((row) => row.name === "Ashen Quill");
    expectEqual([quill.scarlet, quill.href, quill.level, quill.rank], [true, "/c/Ashen-Quill", 60, "Rank 1"], "a member with a public Scarlet character links its page and carries the Scarlet tag");

    const bigPage = await ok(big, "a guild of the same name");
    expectEqual(rowsOf(bigPage).length, PER_PAGE, "the roster shows 50 a page");
    expect(!textOf(bigPage).includes("Ashen Quill") && textOf(bigPage).includes("55 members") && textOf(bigPage).includes("Horde"), "a second guild of the same name is its own page, with its own members and faction");
    const lead = rowsOf(bigPage)[0];
    expectEqual([lead.name, lead.rank, lead.level], ["Roster 55", "Guild Master", 55], "rank 0 is the Guild Master and heads the rank sort");
    expectEqual(rowsOf(bigPage)[1].rank, "Rank 1", "rank 1 follows");
    expect(textOf(bigPage).includes(`1 to ${PER_PAGE} of ${BIG}`) && bigPage.includes('rel="next"') && !bigPage.includes('rel="prev"'), "the pager counts the roster and links Next only");

    const second2 = await ok(`${big}?page=2`, "the second page of a roster");
    expectEqual(rowsOf(second2).length, BIG - PER_PAGE, "the second page holds the rest");
    expect(textOf(second2).includes(`${PER_PAGE + 1} to ${BIG} of ${BIG}`) && second2.includes('rel="prev"') && !second2.includes('rel="next"'), "the last page links Previous only");
    expectEqual(rowsOf(await ok(`${big}?page=999`, "a page past the end")).length, BIG - PER_PAGE, "a page past the end shows the last page");

    const byLevel = rowsOf(await ok(`${big}?sort=level`, "sorted by level"));
    expectEqual([byLevel[0].level, byLevel[1].level], [55, 54], "level sorts the highest first");
    const byLevelUp = rowsOf(await ok(`${big}?sort=level&dir=asc`, "sorted by level, ascending"));
    expectEqual([byLevelUp[0].level, byLevelUp[0].low, byLevelUp[8].level, byLevelUp[9].low], [1, true, 9, false], "ascending starts at level 1 and dims the members below level 10");
    expectEqual(rowsOf(await ok(`${big}?sort=name`, "sorted by name"))[0].name, "Roster 01", "name sorts A to Z");
    expectEqual(rowsOf(await ok(`${big}?sort=name&dir=desc`, "sorted by name, descending"))[0].name, "Roster 55", "name sorts Z to A when asked");
    const byClass = rowsOf(await ok(`${big}?sort=class`, "sorted by class"));
    expectEqual([byClass[0].className, byClass[PER_PAGE - 1].className], ["Mage", "Paladin"], "class sorts by its name");
    expectEqual(rowsOf(await ok(`${big}?sort=race&dir=desc`, "sorted by race"))[0].race, "Orc", "race sorts by its name, Z to A when asked");

    const mages = await ok(`${big}?class=mage`, "filtered to one class");
    expectEqual([rowsOf(mages).length, [...new Set(rowsOf(mages).map((row) => row.className))]], [27, ["Mage"]], "the class filter keeps one class");
    expect(textOf(mages).includes("1 to 27 of 27") && /Members\s*55/.test(textOf(mages)), "the filter changes the roster and not the guild's figures");
    expectEqual(rowsOf(await ok(`${big}?class=nothing&sort=nothing&page=nothing`, "values that are no choice")).length, PER_PAGE, "a value that is no choice reads as the default");

    const empty = textOf(await ok(`/guilds/quiet-hall-${EMPTY_ID}`, "a guild with no roster read"));
    expect(empty.includes("No roster has been read for this guild yet.") && empty.includes("Roster not read yet") && !empty.includes("Level 60s"), `a guild whose roster was never read says so and draws no figures: ${empty.slice(0, 400)}`);

    for (const [route, what] of [[`/guilds/${HALL}-${OTHER_REGION_ID}`, "a guild of another region"], [`/guilds/${HALL}`, "a slug with no id"], ["/guilds/nobody-1", "an id no guild has"], ["/guilds/x", "a segment with no id"]]) {
      expectStatus(await read(route), 404, what);
    }

    const bare = await read(`/guilds/${GUILD_ID}`, { redirect: "manual" });
    expectEqual([bare.status, new URL(bare.headers.get("location"), ctx.base).pathname], [301, hall], "a bare id redirects to the canonical segment");
    const stale = await ctx.http.page(`/guilds/old-name-${GUILD_ID}?sort=level`, { redirect: "manual" });
    const target = new URL(stale.headers.get("location") ?? "/", ctx.base);
    expectEqual([stale.status, target.pathname, target.search], [301, hall, "?sort=level"], "a stale slug redirects to the canonical segment and keeps the query");
  } finally {
    run(`delete from character_claims where name_key = '${HIDDEN}'; delete from identities where account_id = ${GUILD_ACCOUNT}; delete from accounts where id = ${GUILD_ACCOUNT}; update characters set is_public = false where name_key = '${SHOWN}'; delete from bnet_guilds where battlenet_id in (${BIG_ID}, ${EMPTY_ID}, ${OTHER_REGION_ID})`);
  }
}
