/**
 * The snapshots of Blizzard's figures (docs/DESIGN.md, Battle.net game data, Snapshots), checked inside the Battle.net
 * lane after the characters of e2e/checks/bnet.mjs were read from the stand-in: what a read writes, that a rerun
 * replaces and never adds, that a Logged player keeps every section, that `battlenet:snapshots` rebuilds from the stored
 * sections with no request and no client id, and which active-login rule sets the next read.
 */

import assert from "node:assert/strict";
import { ITEMS, TREES } from "../bnet-stub.mjs";
import { artisanWith, expect, expectEqual } from "./bnet.mjs";

const NAME = "Ashen-Quill";
const LOGGED = "Pale-Ember";
const REPUTATIONS = 8;
const DUE = String.raw`App\Support\Battlenet\DueRules`;

const FIGURES = {
  stats: { 900100: 12, 107: 3412, 98: 187, 900101: 3, 60: 29, 588: 44, 349: 61 },
  reps: { 900072: [5, 500], 900073: [7, null] },
  skills: { 171: 150 },
  quests: 2,
  achievements: 2,
  mounts: 1,
  pets: 1,
  toys: 1,
  titles: 1,
  honor: 44,
  gear: { HEAD: ITEMS.head, CHEST: ITEMS.chest },
  talents: { [TREES[0][0]]: 31 },
};

const without = (figures, key) => Object.fromEntries(Object.entries(figures).filter(([name]) => name !== key));

export function snapshotsFollowTheReads({ run, q, refresh, stub }) {
  const owned = (name) => `from bnet_character_snapshots s join bnet_characters c on c.id = s.character_id where c.name_key = '${name.toLowerCase()}'`;
  const count = (name) => Number(q(`select count(*) ${owned(name)}`));
  const figures = (name) => JSON.parse(q(`select s.figures::text ${owned(name)}`));
  const total = () => Number(q("select count(*) from bnet_character_snapshots"));
  const snapshots = () => artisanWith({ BATTLENET_CLIENT_ID: "" }, "battlenet:snapshots");
  const written = (output) => Number(/(\d+) snapshots written/.exec(output)?.[1] ?? NaN);

  expectEqual(count(NAME), 1, "an Uploader read more than once has one snapshot");
  expectEqual(q(`select (s.login_at = c.last_login_at and s.level = c.level) ${owned(NAME)}`), "t", "the snapshot is dated by the character's last login and holds its level");
  assert.deepStrictEqual(figures(NAME), FIGURES, "the figures of the stored sections");

  q(`update bnet_character_snapshots set figures = '{}' where character_id in (select id from bnet_characters where name_key = '${NAME.toLowerCase()}')`);
  refresh(NAME);
  expectEqual(count(NAME), 1, "a read of the same login adds no row");
  assert.deepStrictEqual(figures(NAME), FIGURES, "a read of the same login replaces the figures");

  expectEqual(count(LOGGED), 1, "a Logged player has a snapshot");
  assert.deepStrictEqual(Object.keys(figures(LOGGED)).sort(), Object.keys(FIGURES).sort(), "a Logged player's snapshot holds every key");
  assert.deepStrictEqual(figures(LOGGED), FIGURES, "a Logged player's figures are the Uploader's");

  const asked = stub.requests().length;
  run(`delete from bnet_character_snapshots where character_id in (select id from bnet_characters where name_key = '${NAME.toLowerCase()}'); delete from bnet_character_sections where section = ${REPUTATIONS} and character_id in (select id from bnet_characters where name_key = '${NAME.toLowerCase()}')`);
  const first = written(snapshots());
  assert.deepStrictEqual(figures(NAME), without(FIGURES, "reps"), "the command rebuilds a snapshot from the stored sections and leaves out a key whose section is not stored");
  expectEqual(stub.requests().length, asked, "the command asks Blizzard for nothing");
  expect(first >= 1, `the command writes the missing snapshot and any whose stored sections changed since, got ${first}`);

  run(`update bnet_characters set sections_login_at = null where name_key = '${NAME.toLowerCase()}'`);
  refresh(NAME);
  assert.deepStrictEqual(figures(NAME), FIGURES, "a later read of the same login replaces the figures with the fuller set");

  const before = total();
  expectEqual(written(snapshots()), 0, "a second run writes nothing");
  expectEqual(total(), before, "a second run adds no row");
  expectEqual(count(NAME), 1, "a second run leaves one snapshot of the character");
  assert.deepStrictEqual(figures(NAME), FIGURES, "a second run leaves the figures as they were");

  const hours = (login) => artisanWith({}, "tinker", `--execute=echo (int) round(abs(now()->diffInHours(app(${DUE}::class)->afterRead(${login}))));`).trim();
  expectEqual(`${hours("now()->subDays(2)")},${hours("now()->subDays(30)")},${hours("null")}`, "24,168,168", "any tier that logged in lately is read daily, any other row weekly");
  expect(true, "snapshots");
}
