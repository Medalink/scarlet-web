# Decoded rows

`scarlet-part decode` reads the stored parts of **one session** (any subset of its groups) and writes the rows of
DESIGN.md "Decoded facts" as newline-delimited JSON on stdout: one object per line, `"t"` names the table, keys always
in the order below, every key always present (`null` when there is no value). The ingest job builds its tables from
this file.

```
scarlet-part decode <part file>... | --parts-dir <dir> [--session <n>] | --stdin
```

- A part file is the part text, or its storage form (zstd; the binary tells them apart by the zstd magic).
- `--stdin` reads stored parts, each as a 4-byte little-endian length and the zstd body (no outer compression), so
  the job can pipe a session's `parts.body` values in without touching files.
- Parts of more than one session in one call are decoded one session after another, in session order.
- Exit status 0 and all rows written, or non-zero and a message on stderr. A part with a bad header, another session
  or character in the same call, or an unknown group key is an error. A line the decoder does not know is skipped.
- Decoding is a pure function of the parts given. Run it again on the same parts and the output is byte-identical.
  The job deletes the session's rows first (only from the tables `sessions.fact_spans` lists, DESIGN.md "Data model")
  and inserts the new ones in one transaction.
- The `sessions` row of a session is its **last** line; a session whose output has no `sessions` row did not finish.

## Types and units

- `int`: JSON integer, never a float. `string`, `bool`. `null` where noted.
- Times are **epoch milliseconds** (`at`, `start`, `end`, `entered`, `left_at`), durations `*_ms` milliseconds,
  `*_s` seconds. `session` is the part key: the session start in epoch **seconds**.
- Coordinates `x`, `y` are the map position times 10000. Money is copper.
- Strings are UTF-8, escaped as JSON. A name of another player is the name as the game gave it; only a part built before names were sent as written holds
  a `~` pseudonym, and its `pn` rows give the name.

## Common keys

Fact rows start with the same five keys (the job adds `character_id` and `ruleset_id` from the session):

| Key | Type | Meaning |
| --- | --- | --- |
| `t` | string | table name |
| `session` | int | session key (seconds) |
| `at` | int | time of the row, ms. A part whose session, or a line whose running time, is outside year 4713 BC to 294276 (`timestamptz`) is refused: `a part has no valid header` or `bad line in a <group> part` (decoder version 14) |
| `level` | int or null | level at that time (`S` field 4, then each `L`); null before it is known. A level outside 1 to 32767 (`smallint`) counts as unknown: an `L` line with one is skipped and an `S` field 4 with one gives null (decoder version 14) |
| `zone_id` | int or null | the zone at that time: `uiMapID` of the last `Z` line that named a zone; for an instance, which has no uiMapID, the **negative** of its `instanceMapID`, also when a stale line still carries a uiMapID beside it; null before the first `Z` |

`names`, `items`, `pn` and `sessions` carry `session` only (and `sessions` has its own time keys).

## Tables

Keys after the common ones, in order. "From" is the line code; groups are those of `groups.tsv`.

### `play_spans` (core: `S`, `ES`, `L`, `Z`, `AFK`)

A stretch with one level, zone and instance. A new span starts when the level, the zone name, the zone id, the
instance type or the instance id changes, and at every UTC hour boundary, so a row lies inside one UTC clock hour
and `afk_ms` is the AFK time inside that row. A session is cut at 168 hour boundaries at most (a week, beyond the
24 hours that flag it `session_over_24h`); the rest of its last span stays one row. Zero-length spans are not
written. `at` is the span start.

| Key | Type | |
| --- | --- | --- |
| `end` | int | ms |
| `ms` | int | `end - at` |
| `afk_ms` | int or null | time inside the span between `AFK 1` and `AFK 0` |
| `zone` | string or null | zone name of the `Z` line |
| `instance_type` | string or null | `none`, `party`, `raid`, `pvp`, `arena`, `scenario` |
| `instance_id` | int or null | `instanceMapID` |

### `level_ups` (core: `L`)

| Key | Type | |
| --- | --- | --- |
| `reached` | int | the level reached (the row's `level` is the same) |
| `since_ms` | int | ms since the previous `L` or the session start: time at the old level in this session |
| `tp_level_s` | int or null | `TP` levelSeconds, the latest one before this line in the session |
| `ding` | bool | the level before the line was known and lower than `reached`. False for an `L` line that repeats the level (an import writes one at its start), so it is no level-up Scarlet saw and the character was already at that level when first seen |

### `xp_gains` (xp: `X`)

The row's `level` is the level the gain was made at. The addon writes an `X` line 0.8 s after the gain and the `L` line
at once, so the gain that finishes a level comes after its `L`. An `X` line with a bar, up to 2 s after a level-up,
takes the level that level-up left, up to the gain larger than its bar's `xp` (the one that crossed into the new
level); level-ups close together are taken in order (decoder version 35). Older lines with the amount only keep the
level at their time.

| Key | Type | |
| --- | --- | --- |
| `amount` | int | `X` field 1 |
| `source` | string | `k` kill outside a dungeon or raid, `d` kill while the last `Z` is `party` or `raid`, `q` quest, `e` exploring, `o` anything else |
| `source_id` | int or null | npcID for `k`/`d`, questID for `q`, null otherwise |
| `xp`, `xp_max` | int or null | the bar after the gain |

### `kills` (combat: `K`; loot: `LM`; social: `GP`)

| Key | Type | |
| --- | --- | --- |
| `npc_id` | int or null | null for a player (`K p`) |
| `player` | bool | `K` npcID is `p` |
| `by` | int or null | `1` you or your pet, `0` a party member, `2` unattributed |
| `loot_rule`, `group_size` | string or null, int or null | the rule in force at the kill, as on `loot_opens`: the `LM` method (`unknown` until a line says) and the group size from `GP`/`LM`. No threshold. Both null without a `loot` part, and a removed `loot` nulls them (`FactTable::groupColumns`) (decoder version 10) |
| `group_at` | int or null | the `at` of the `group_spans` row in force (a timestamp column). Null while solo, and without a `social` part; a removed `social` nulls it (decoder version 11) |
| `corpse_key` | string or null | the last field of `K`: 10 lowercase hex digits that name the creature's corpse (see "Corpse key" below). Null for a line from before 2026-11-22, for a player (`K p`) and for any other text (decoder version 12) |

### `kill_places` (combat: `KP`)

Where a creature died inside an instance: one row per `KP` line, which follows the `K` line of the kill. A line with no
npc, instance, x or y is not a row. The app adds the line from the game's combat log, with the creature's own last
position and no z; the addon writes it only on a client that gives the player's position inside an instance, which
Forever does not, and that line is where the player stood (docs/DESIGN.md, Maps, Kill places; decoder version 23).

| Key | Type | |
| --- | --- | --- |
| `npc_id` | int | the creature |
| `instance_id` | int | `instanceMapID` |
| `x`, `y`, `z` | int, int, int or null | the world position in tenths of yards, as the `KP` line gives it (the dungeon page places it with the rule of DESIGN.md "Dungeon maps"); `z` null when the client gave none |

### `deaths` (combat: `D`, `DL`, `DR`)

One row per `D`, at its time. A `D` within 3 s of the one before is the same death (lines before 2026-11-22 could
write one twice) and adds no row, count or run death. `DL` is joined when it follows within 60 s and the death has
none yet; the `DR` line with pos `1` the same way. Older logs have no killer fields, a death without a recap has them
null.

| Key | Type | |
| --- | --- | --- |
| `map_id`, `x`, `y` | int or null | `DL` |
| `killer_kind` | string or null | `p` player, `c` creature |
| `killer` | string or null | `DR` source: a creature name, a player's name (a `~` pseudonym in an old part), or an environment name |
| `killer_level` | int or null | |
| `killer_class` | string or null | class file of a player, classification of a creature |
| `killer_race`, `killer_guild` | string or null | player only; the guild as the game gave it (a pseudonym in an old part) |
| `spell_id`, `damage`, `overkill`, `hits` | int or null | `DR` fields 1, 2, 6, 16 |
| `event` | string or null | the killing blow's combat event (`DR` field 17): `SWING_DAMAGE`, `RANGE_DAMAGE`, `SPELL_DAMAGE`, `SPELL_PERIODIC_DAMAGE` or `ENVIRONMENTAL_DAMAGE` |
| `environmental_type` | string or null | what the world did when the killing blow was environmental (`DR` field 18): `Falling`, `Drowning`, `Fatigue`, `Fire`, `Lava` or `Slime` |
| `killer_npc_id` | int or null | the creature id of the killing blow's source (`DR` field 23), when it was in sight |

### `death_hits` (combat: `D`, `DR`)

One row per hit of a death's recap, with the `at`, `level` and `zone_id` of its death, so a hit joins its death on
`character_id`, `session_start` and `at`. One row per `pos` of a death: a recap written twice adds nothing. Hits
come in `pos` order, 1 to 20 at most; a `DR` line with no pos (lines before the position existed) is not a hit row.
A `DR` line joins the last death when it follows within 60 s. Fields a line did not have are null, and `?` (the
client kept it secret) is null too. A source that names a player is the player's name, on every pos (a `~` pseudonym in a part built before
names were sent as written).

| Key | Type | |
| --- | --- | --- |
| `pos` | int | `1` the killing blow, `2` the hit before it |
| `spell_id`, `amount`, `overkill`, `hp`, `max_hp`, `school` | int or null | `DR` fields 1, 2, 6, 7, 8, 10 |
| `source` | string or null | `DR` field 3: a creature name, a player's name (a `~` pseudonym in an old part), or empty for the environment |
| `environmental` | bool | field 4 is `1` |
| `environmental_type`, `event` | string or null | fields 18 and 17 |
| `before_ms` | int or null | field 9, seconds before the killing blow, in milliseconds |
| `absorbed`, `resisted`, `blocked` | int or null | fields 19 to 21 |
| `flags` | string or null | field 22: `a` avoidable, `d` deadly, `h` caster hidden |

### The class tables

`spell_casts`, `meter_totals`, `meter_spells`, `state_times`, `item_flows` and `class_tallies` hold what the class
pages read, as aggregates of one session: a page sums them with `SUM ... GROUP BY`. Their rows have a key, and a
session writes one row per key, in key order, at the end. The row's `at` and `zone_id` are those of the first line that
touched the key, and `level` is the level when the line was read. A `state_times` span that crosses a level-up is
split at the `L` line. A **fight** is the time from `F 1` to `F 0`; an `F 1` while a fight is open and an `F 0` with
none open are ignored, and a fight still open at the session end closes there. These tables came with decoder version
14 (`spell_casts` and `meter_totals` with 13); the sessions already stored fill them when the scheduler decodes them
again.

The spell id sets that `class_tallies` matches (`form`, `stance`, `aspect`, `pal_aura`, `seal`, `judge`, `opener`,
`finisher`, `stealth`, `watch`) are ids, because the decoder cannot rely on a session's name lines.
`tools/class-spells/build.mjs` writes them to `part/src/sets.rs` from the client's `SpellName` table and the name
patterns of `tools/class-spells/sets.mjs`, every rank of a name. Edit the patterns and run the tool again; never edit
`sets.rs`. `seal` and `judge` name the seals and judgements that the client's paladin skill lines (Holy, Protection and
Retribution) teach, so `Seal of the Dawn` (an item's aura), `Seal of Might`, the `Seal of Fire` tests and the
`Judgement` spells of creatures are not in them; `aspect` takes every `Aspect of the` spell, all of which are on the
hunter's Beast Mastery line. The sets hold `form` 23 ids, `stance` 7, `aspect` 22, `pal_aura` 34, `seal` 74, `judge` 63,
`opener` 57, `finisher` 58, `stealth` 30 and `watch` 169.

**Values a line may carry.** The six tables read lines that an addon or a hand-made part can fill with anything, so a
value is held to what its column stores:

- A line's seconds read from 0 to the session's length (the time from the `S` line to the `ES` line, or to the last
  line without one): a negative figure reads as 0 and a longer one as the whole session. The line still counts. A
  span's time is held to the same length.
- An id (`spell_id`, `item_id`, `ref_id`, and the `a` and `b` of a tally) outside 0 to 2147483647 writes no row. A `C`,
  `CH`, `CI`, `DS`, `I`, `DI`, `A` or `SR` line with such an id is not read by any other machine either; a state with
  such an id (an `AR`, `MO`, `TW`, `G` or a numeric `MP` type) is not recorded, and a `TW` or `G` line that carries one
  ends the slot's span and starts none.
- A `name` or `extra` is cut to its first 255 characters.
- Sums stop at 9223372036854775807 and do not wrap. A negative total, amount or count (`DM` and `DP` totals, `DS`
  amounts, a `DI` count) makes the line write nothing; an `I` line's quantity is its delta without the sign.
- At most 512 auras are followed at once, and at most 512 open states of each other kind (tracked types, for one).
  A gain past the limit is ignored: it writes no start and opens nothing, and the aura's later `A 0` reads as an `A 0`
  with no gain in the session, so its seconds still reach `state_times` with no start. The lists the machines look
  back at (casts of the last 10 s, ended auras, seals waiting for a fate, deleted items, fights waiting for a first
  cast, self-resurrect offers) also hold 512 entries. A level-up credits only the spans open at that moment, and an `L`
  line for the level the character already has changes nothing.

### `spell_casts` (combat: `C`, `CH`, `CI`, `F`)

Key `spell_id`, `level`. One row per spell and level the session cast, at the first line of the spell at that level.
A `C` line is a cast that succeeded, a `CH` line a channel that ended and a `CI` line a cast that was interrupted. A
spell with only `CH` or `CI` lines at a level still gets a row, with `casts` 0. `cast_ms` is 0 when every cast of the
spell was instant.

| Key | Type | |
| --- | --- | --- |
| `spell_id` | int | |
| `casts` | int | the `C` lines of the spell |
| `cast_ms` | int | those lines' cast seconds, in milliseconds |
| `fight_casts` | int | the `C` lines read while a fight was open |
| `channel_ms` | int | the `CH` seconds of the spell, in milliseconds |
| `interrupts` | int | the `CI` lines of the spell |
| `streak` | int | the longest run of `C` lines of this spell with no `C` of another spell between them. `CH` and `CI` lines do not break a run, and a run goes on across a level-up: the row holds the longest run that reached a cast at its level (decoder version 14) |

A page that wants a spell's casts in the session sums `casts` over the spell's rows, and takes the largest `streak`.
`fight_casts`, `channel_ms`, `interrupts` and `streak` are columns added to a table that has compressed chunks, so they
are nullable with no default: a row stored before decoder version 14 reads null in them until its session is decoded
again, and a reader treats null as 0. The decoder always writes a value.

### `meter_totals` (combat: `DM`, `DP`)

Key `meter`, `level`, `place`. One row per meter, level and place the session reported, at its first `DM` line: what
the client's damage meter wrote after each fight, summed over the fights. A `DM` line with an unknown meter letter or a
total that is not a number writes nothing.

| Key | Type | |
| --- | --- | --- |
| `meter` | string | `d` damage, `h` healing, `t` damage taken, `a` absorbs, `i` interrupts, `x` dispels, `v` avoidable damage (decoder version 31) |
| `place` | string | the instance type in force at the `DM` line: `w` open world (`none`, or no `Z` line yet), `d` dungeon (`party`, `scenario`), `r` raid, `b` battleground or arena (`pvp`, `arena`). The column is null on a row stored before decoder version 14, as are `group_total`, `group_own` and `group_fights`, which a reader treats as 0 |
| `total` | int | the fights' totals summed |
| `best` | int | the largest single fight total |
| `fights` | int | the meter's `DM` lines |
| `fight_ms` | int | the fights' seconds, in milliseconds |
| `group_total` | int | over the fights of this key that had `DP` lines for the meter: the group's total with the uploader counted once. 0 without any |
| `group_own` | int | the uploader's own total in those fights, 0 for a fight with no `DM` line |
| `group_fights` | int | how many such fights |

The addon writes the uploader's own total as `DM` and the other members as `DP` lines, up to 10 for a fight and only
while in a group, and never the uploader as a `DP` (it skips the local player and enemy sources). The decoder reads one **report** for each meter: the `DM` line and the `DP` lines of that meter
that come within 1 s of the report's first line. A second `DM` line of the meter starts the next report. A report with
at least one `DP` line is a group fight: `group_fights` goes up by 1, `group_own` by the report's `DM` total (0 when it
has none) and `group_total` by that total plus the `DP` totals. The report counts for the level and place of its `DM`
line. A session without `DP` lines has all three at 0 (decoder version 14). A report that has `DP` lines and no `DM`
line writes no row of its own: it adds to the row of its key when the session has one, and is dropped when it has not,
so no row has `fights` 0 and a nonzero `group_fights`.

### `meter_spells` (combat: `DS`)

Key `meter`, `spell_id`, `level`. The spells that the client's damage meter listed among the top 5 of a fight, summed:
one row per meter, spell and level, at the first line.

| Key | Type | |
| --- | --- | --- |
| `meter` | string | as `meter_totals` |
| `spell_id` | int | |
| `amount` | int | the lines' amounts summed |
| `fights` | int | the `DS` lines |

### `state_times` (combat, movement, build: see the kinds)

Key `kind`, `ref_id`, `name`, `level`. The time the character spent in a state, and how much of it lay inside fights.
A row is written when it has a start or time; a split at a level-up that left a row with neither writes none.

| Key | Type | |
| --- | --- | --- |
| `kind` | string | the state, below |
| `ref_id` | int | a spell, an item, a happiness, 0 when the state has none |
| `name` | string or null | |
| `extra` | string or null | |
| `starts` | int | how many times the state began |
| `ms` | int | the time in the state, in milliseconds |
| `fight_ms` | int or null | the part of `ms` inside fights. Null for the kinds of `movement` and `build` in a session with no `combat` part, which cannot tell fights |

| Kind | From | `ref_id` | `name`, `extra` | Rules |
| --- | --- | --- | --- | --- |
| `a` | `A`, helpful, by `1` | spell | | An aura you cast. `ms` is the `A 0` seconds (the whole time, not the time since the last level-up). An aura on at the session end closes there. An `A 1` with initial `s` starts at the session start and is not a start. An `A 0` with no gain in the session adds its seconds, to the kind an earlier `A 1` of the spell showed, and writes nothing when there was none |
| `b` | `A`, helpful, by `0` or empty | spell | | A buff from others. As `a` |
| `x` | `A`, not helpful | spell | | A debuff on you. As `a` |
| `r` | `AR` | spell, 0 when empty | | Auto Shot and wand time, from the `AR 1` line to the `AR 0` line (measured from the lines' times, not the seconds the end line gives). An `AR 1` for another spell ends the one running. One running at the session end closes there |
| `m` | `MO` | the mount spell, 0 when empty | | A mount from `MO 1` to `MO 0`, by the lines' times. One with baseline `s` starts at the session start and is not a start. One on at the session end closes there |
| `p` | `PT`, `PD` | 0 | `name` the pet, `extra` its family | From the `PT` line to the next `PT` or the session end. An empty name ends it. A `PD` with baseline `s` for a pet that `PT` has not named starts the span with no family, and a later `PT` fills it |
| `h` | `PD` | happiness, 1 to 3 | `name` the pet | The time the pet that is out spent at that happiness. A `PD` line with another happiness ends the span, and one with none starts nothing |
| `t` | `TW` | the totem spell | `extra` the slot, `1` to `4` | `starts` are drops. A drop runs to the slot's next `TW` line, capped at its duration and at the session end. A drop with no duration runs to the next line |
| `w` | `G`, slot 16 | the item | | The main hand, from the `G` line to the slot's next `G` or the session end. The addon writes no `G` line at the session start, so the time before the first one is unknown and not counted. An item 0 ends the span and starts none; the same item again changes nothing |
| `o` | `G`, slot 17 | the item | | The off hand. As `w` |
| `k` | `MP` | the spell id when the type is a number, else 0 | `name` the type as written | One row per type that is on, from the `MP` line that shows it to the first one that does not, or the session end. A type in the login line (why `s`) is not a start |
| `f` | `F` | 0 | | `starts` fights, `ms` and `fight_ms` their time |

An aura that the client lists again (an `A 1` of a spell that is on) after a loading screen or a refresh is not a new
start and does not move the gain. An `A 0` within 2 s after such a line ends the instance that the line replaced, not
the aura: its seconds are added to the seconds of the `A 0` that does end it.

A spell's `ms` is the time at least one instance of it was on, so overlapping instances are not added twice (two
players' buffs with one id, or an old instance that ends more than 2 s after its replacement began). An `A 1` of a spell
that is on adds no start. The first `A 0` after such an `A 1` ends the aura at its time, and the aura's time is the
larger of the seconds the line reports and the time since its gain. An `A 0` of a spell that is no longer on adds the
smaller of its seconds and the time since that spell's last `A 0`. The addon writes `A 0` when it learns of the end: a
client that hides aura data in a fight leaves the end to the rescan after the fight (`Capture.lua`, `auraStale`), so
a deferred `A 0` is written at the end of the fight and its seconds run from the gain to that line. Nothing in the line
tells when the aura really ended, so every tally that reads an aura's end (`seal_fate`, `shift_*`, `death_after_aura`,
`cast_under`, `stealth_open`, and `fight_ms` of `a`, `b` and `x`) sees the end of the fight for such an aura. That is a
limit of those tallies. A seal gained in such a fight reads as `5`, the fight ended with it on, because `F 0` comes
before the rescan's `A 0`; one gained before it reads as `3` or `4`, since no judgement lies near the deferred end.

### `item_flows` (loot: `I`, `DI`; combat: `C`, `CH`, `AR`)

Key `item_id`, `dir`, `place`, `spell_id`, `level`. What went into and out of the bags, summed.

| Key | Type | |
| --- | --- | --- |
| `item_id` | int | |
| `dir` | int | `1` into the bags, `-1` out |
| `place` | string | the `I` line's `where` (`v` vendor, `b` bank, `m` mail, `t` trade, `l` loot, `a` auction house, `c` profession window, `g` guild bank, `s` the stock the bags already held, which counts toward what they hold and toward nothing made, spent, in or out), `o` when it is empty or anything else, and `x` for an item destroyed (`DI`) |
| `spell_id` | int or null | for `place` `o` only: the spell of the last `C` or `CH` line in the 1.5 s before the `I` line, else the spell of the `AR` that is running, else null. A soul shard reads as Drain Soul or a summon, conjured water as the conjure or a drink, ammo as Auto Shot. Null without a `combat` part, and a removed `combat` nulls it |
| `events` | int | the lines |
| `quantity` | int | the units, always positive |

An `I` line with no item or a delta of 0 writes nothing. A `DI` line counts its units as `x`, and the `I` line for the
same item and count (empty `where`, a negative delta) within 5 s after it is not counted again. The items of a trade
arrive as `I` lines with `where` `t`, so `TR` adds nothing here.

### `class_tallies` (combat: see the keys)

Key `key`, `a`, `b`, `level`. Counts of sequences, one small machine for each key. A row is filed under the `at`,
`level` and `zone_id` of the line it settled on, or, for a fight, of the `F 1` line, for a seal of its gain line and for
a totem drop of its drop line. A tally that waits for an outcome keeps a deadline in line time, so a row never depends
on which line settled it.

| Key | Type | |
| --- | --- | --- |
| `key` | string | the tally, below |
| `a`, `b` | int | what the tally keys on; 0 when it has none |
| `n` | int | how many of what the tally counts |
| `sum` | int | milliseconds some keys add up, else 0 |
| `best` | int | the largest `sum` of one |

| `key` | `a` | `b` | Counts (`n`) |
| --- | --- | --- | --- |
| `kill_blow` | the spell of the last `C` in the 3 s before a `K` with `by` 1; 0 when none | 0 | kills |
| `fight_kills` | the `K` lines with `by` 1 in one fight, at most 20 | 0 | fights |
| `fight_first` | the first `C` from 1.5 s before `F 1` to 3 s after it; 0 when none | 0 | fights |
| `death_after` | a spell cast in the 10 s before a `D`, each spell once at its latest cast | the whole seconds from that cast to the death | deaths |
| `death_after_aura` | a helpful aura that ended in the 10 s before a `D`, each spell once at its latest end | the whole seconds from its end to the death | deaths |
| `cast_under` | an aura of the `watch` set that was on at a `C`, or ended up to 0.3 s before it | the spell cast | casts |
| `shift_form`, `shift_stance`, `shift_aspect`, `shift_pal_aura`, `shift_seal` | the aura of the set that the character left: the one still on, or one that ended in the 2 s before; 0 when none | the aura of the set gained | gains. Leaving a form and entering the same one inside 2 s gives `a` equal to `b` |
| `open_finish` | the first `C` of the `opener` set in a fight, counted from 1.5 s before `F 1`; 0 when none | the first `C` of the `finisher` set after it in that fight, or the first in the fight when there was no opener; 0 when none | fights |
| `stealth_open` | the first `C` of the `opener` set while an aura of the `stealth` set is on, or up to 1 s after it ended. An instance of the aura is used once | 0 | openers; `sum` the time from the aura's gain to that cast |
| `seal_fate` | a `seal` aura that was gained | its fate, the first that happens, below | seals; `sum` the time from its gain to the fate |
| `totem_fate` | the slot, 1 to 4 | the fate of one drop, below | drops |
| `fight_totems` | how many of the four slots held a totem at any time in a fight, 0 to 4 | 0 | fights |
| `res_offer` | the `SR` option type | the `SR` id | deaths that offered it |
| `res_taken` | the `SR` option type | the `SR` id | of those, the deaths followed by a `U` with no `R` and no `SH` between |

Fates of a seal: `1` judged (a `C` of the `judge` set within 0.5 s of its end, before or after it, whichever of the two
lines comes first), `2` replaced (another seal gained within 0.5 s of its end, before or after it), `3` ran out (it
ended within 1 s of its duration), `5` the fight it was gained in ended with it on, `4` anything else. A seal that has
ended waits 0.5 s for a judgement or a replacement, and a judgement wins over a replacement. A seal gained outside a fight and still on at the session end has no fate and writes
nothing. Fates of a totem drop: `1` stood its full time (the slot's next line came at least the duration, less 1 s,
after the drop), `2` replaced by another totem in the slot, `3` gone before its time, `5` the fight it was dropped in
ended with it standing. A drop outside a fight with no later line has no fate. A totem counts as held until its slot's
next `TW` line, so one that ran out in the fight counts. A `D` within 3 s of the one before is the same death, as
for `deaths`. A `SR` pair repeated for one death counts once. An `A 1` with initial `s` is not a gain for `shift_*`,
`seal_fate`, and for `stealth_open` its gain time is the session start.

`shift_*` and `seal_fate` follow only auras that the character cast. The addon writes `by` `1` when the aura's source
is the player or the pet, `0` for any other source, and leaves it empty when the client names no source or hides it.
An aura with `by` `0` is not a gain, is not the aura left, and is not a seal; an aura with an empty `by` counts as the
character's own for these two machines and no others (`state_times` still reads it as another's, kind `b`).

Rows with `n` 0 are not written.

### `dungeon_runs` (combat: `Z`, `E`, `B`, `D`, `RJ`, `IX`, using core's `Z`)

The runs of this session by the rule of OVERVIEW.md: a `Z` whose instanceType is `party` or `raid` starts a run of its
`instanceMapID`, unless the last run started was the same instance and was left less than 30 minutes ago (then it is
the same run: `entries` counts the stays). `at` is the first entry; level and zone are those at that time.

The instance is reset between two runs that the 30 minutes would join, so the decoder (version 31) ends a run and starts
the next in three cases:

1. An `IX` line (the instance was reset) while outside an instance clears the remembered last run: the next entry starts a run of
   its own however soon it comes. An `IX` inside an instance (a failed reset) is ignored.
2. A kill of an encounter the run already killed in an earlier stay starts a new run at that stay. The stay's deaths,
   subzone visits and kills that fall after the stay's entry move to the new run, which also keeps the run token the old
   run had (a later `RJ` replaces it).
3. In a dungeon whose wings are separate lockouts (`separateWings` in the catalog: Scarlet Monastery and Dire Maul), a kill of an
   encounter of another wing than the encounters killed in earlier stays does the same. Stratholme and Maraudon are
   walked across their wings in one lockout, so their runs are never split by wing (wings and the flag are in
   `dungeons_ref.rs`, generated from the catalog by `scripts/dungeons-ref.mjs`).

A death-runback is not a split: a leave and re-entry with no such kill and no `IX` is one run, as before.

| Key | Type | |
| --- | --- | --- |
| `index` | int | order in the session, from 0 |
| `instance_id` | int | `instanceMapID` |
| `name` | string or null | the instance's name (Instance names, under `zones`) |
| `instance_type` | string or null | `party` or `raid` |
| `difficulty_id` | int or null | of the instance's first `Z` in the session that was not the first of a stay, else of the entry (decoder version 27) |
| `left_at` | int or null | ms of the last leave. Null when the run was never left by a `Z` (a direct move to another dungeon) |
| `left_by_session_end` | bool | the session ended inside; `left_at` is then the session end |
| `inside_ms` | int | time spent inside, all stays |
| `entries` | int | stays |
| `bosses` | int | distinct bosses among the `boss_kills` rows of the run, by the kill's encounter id or, when it has none, its name. A run whose kills came only as `E` ends counts them (decoder version 15) |
| `deaths` | int | `D` lines while inside |
| `group_size` | int or null | group size at the first entry (`GP`, `LM`); a run split from another takes the group size at the entry of the stay it starts at |
| `run_token` | string or null | the run token of the last `RJ` line (`runID, instanceMapID, from`) written while inside this run whose `instanceMapID` is the run's instance. A runID is 10 characters of `a-z2-7`; any other text is no token. Players of one group in one instance converge on one token, so it names a run across their uploads. A rejoin of the run keeps its token until a later `RJ` replaces it (decoder version 30) |
| `wing` | string or null | the wing of the run's first kill that belongs to one, else of its first subzone that belongs to one (names from the generated catalog); null when the instance has no wings or nothing placed the run in one (decoder version 31) |
| `wipes` | int or null | the `boss_wipes` rows of the run, 0 when none; null for a row stored before decoder version 31 (the run page shows "–") |
| `subzones` | array of strings or null | the subzone names the character stood in while inside, in the order first entered, each once and cut at 128 characters; a `Z` line whose zone name is not the instance's (the outdoor line the client writes first on entering) adds none; null when there were none (decoder version 31) |

**Joining sessions.** The rule needs the previous session, which one decode cannot see, so the job applies it:
take a character's sessions in order; remember the instance and `left_at` of the last run of the last session that
had a run. For the first run of the next session: if its `instance_id` equals the remembered one, the remembered
`left_at` is not null and `at - left_at < 1_800_000` ms, it is the same run, not a new one (it is not counted as
started, and its time and bosses are added to the earlier run). Runs after the first are as the decoder wrote them.
The run count of OVERVIEW.md (`r`) is the number of rows left after this.

The job does not read `IX`, a wing or a repeated boss: a run that a reset or a repeated kill would have split inside one
session is split by the decoder, but a session that starts inside the 30 minutes of the last run of the session before
it still joins that run (decoder version 31).

### `boss_kills` (combat: `E`, `B`, using core's `Z`)

One row per boss kill of the session, written only with a `combat` part like `dungeon_runs` (decoder version 15). The
addon writes a `B` line and an `E` end with success `1` for one kill, an older build only the `E` end, and another
recorder's backport only the `B`, so the list is built from both lines and holds each kill once. `at` is the line's
time; level and zone are those at that time. An `E` start line and an `E` end with no encounter id are not read. An
encounter id outside 1 to 2,147,483,647 is no id, and a name keeps its first 128 characters.

1. A `B` less than 1 s after an `E` end with success `0` of its encounter, with no `E` end with success `1` of it less
   than 5 s from the `B`, is a wipe that a client wrote as a kill: it is dropped.
2. A `B` with no encounter id takes the id of the nearest `E` end with success `1` less than 5 s from it. With none it
   keeps no id and its name.
3. A `B` of the same encounter (the same name, when it has no id) less than 5 s after the last `B` kept is the addon's
   own guard repeated: it is dropped.
4. An `E` end with success `1` is a kill of its own when no `B` of its encounter is less than 5 s from it.

| Key | Type | |
| --- | --- | --- |
| `encounter_id` | int or null | the kill's encounter id; null for a `B` with none and no end to take one from |
| `name` | string or null | the `B` line's name; else the name of the `E` start line of the encounter nearest before the kill; else the generated catalog's name of the encounter; else an empty string (decoder version 31; before it, null for a kill that had only an `E` end) |
| `instance_id` | int or null | the `instanceMapID` of the dungeon run the kill fell in; null outside one |
| `source` | string | `B` when the kill is a `B` line, `E` when it is an end with success `1` |
| `duration_ms` | int or null | the fight length in ms: the seconds of the kill's `E` end (`E 0 <enc> 1 <secs> ...`) times 1000. Null when the kill has no `E` end, the seconds are not a positive number, or they exceed one day (decoder version 31) |

A run's `bosses` counts the distinct encounter ids (or names) of its kills. The same boss killed twice in a run is two
rows and one boss. Removing the `combat` group deletes these rows with the others of the group.

### `boss_wipes` (combat: `E`, using core's `Z`)

One row per lost boss fight of the session (decoder version 31), written with a `combat` part like `boss_kills`. A wipe
is an `E` end with success `0` and an encounter id. Two ends of one encounter less than 1 s apart are one wipe. `at`,
level and zone are those of the end line. A `B` that rule 1 of `boss_kills` drops as a wipe written as a kill adds no
second row.

| Key | Type | |
| --- | --- | --- |
| `encounter_id` | int | the end's encounter id |
| `name` | string | the name of the `E` start line of the encounter nearest before the end, else the catalog's name, else an empty string |
| `instance_id` | int or null | the `instanceMapID` of the dungeon run the wipe fell in; null outside one |
| `duration_ms` | int or null | the fight length in ms, as `boss_kills.duration_ms` |
| `hp_pct` | decimal or null | the health percent left of the end's boss unit, the listed unit (`creatureID:hpPct,...`, each 0 to 100) whose creature is the encounter's boss in the catalog or learned (below); else the highest percent among the listed units, so a dead add never hides the boss's health; null when the end lists none |

A run's `wipes` counts its rows.

### `quest_events` (quests: `Q`)

| Key | Type | |
| --- | --- | --- |
| `quest_id` | int or null | |
| `event` | string | `accepted` (`Q 1`), `turned_in` (`Q 2`), `abandoned` (`Q 3`) |
| `xp`, `copper` | int or null | `Q 2` rewards |

### `money_changes` (economy: `M`; core: `S`)

| Key | Type | |
| --- | --- | --- |
| `src` | string | `M` a money line; `S` the balance at the session start (only when the `S` line has it, all amounts 0) |
| `copper` | int | signed change; with a transfer included |
| `transfer` | int | the part moved to or from your own characters |
| `earned` | int | `max(copper - transfer, 0)` |
| `spent` | int | `max(transfer - copper, 0)` |
| `balance` | int or null | copper carried after the line: the line's own balance, else the last known balance plus `copper`. Null until a balance is known in this session. `build` group's `ST` lines also set the balance |

OVERVIEW.md counts `earned` and `spent` of the `M` rows. The balance before the first anchor is not walked back;
the job may do so from the following sessions.

### `loot_opens` (loot: `LO`, `LM`; combat: `C`, `CH`; movement: `P`; social: `GP`, `GM`, `GL`)

| Key | Type | |
| --- | --- | --- |
| `source_kind` | string | `c` creature, `g` object, `i` item from the bags, `o` other |
| `source_id` | int or null | npcID, objectID or itemID |
| `first_read` | bool or null | `again` 0 true, 1 false, null for an item |
| `slots` | int or null | |
| `has_items` | bool | the line lists items (lines from before 2026-11-20 15:00 do not) |
| `loot_rule`, `threshold`, `group_size` | string, int or null, int or null | the rule in force: `LM` method (`unknown` until a line says), threshold, and the group size from `GP`/`LM` |
| `read` | string or null | what the window was read for. `herb`, `ore`, `fish` or `skin` when a cast of that kind ended within 2 s before the window and the window is of the kind's source (`g`, or `c` for skinning): the rule `gathers.looted` uses, taken from the same match, so a `skin` window is one a skinning `gathers` row counts as looted. Otherwise `loot` for a creature or object, `bag` for kind `i`, `other` for kind `o`. Casts are `combat` lines: null without a `combat` part, and a removed `combat` nulls it (decoder version 10) |
| `item_rows` | int or null | the item entries of the window, a stack listed twice counted once, so the `window` rows of `loot_drops` that the window writes number the same; 0 is coin or currency only. Null when the line lists nothing (`has_items` false) (decoder version 10) |
| `map`, `x`, `y` | int or null | the last `P` at or before the window, as `gathers` reads it. Null without a `movement` part or before a first `P`. The ingest adds `u` and `v` from `map` and `x`, `y` the way it does for `path_points` (decoder version 10) |
| `group_at` | int or null | as on `kills`: the `at` of the `group_spans` row in force, null while solo and without a `social` part (decoder version 11) |
| `corpse_key` | string or null | the last field of `LO`, written for kinds `c` and `g`: the key of the corpse or object (see "Corpse key" below). Null for a line from before 2026-11-22, for kinds `i` and `o` and for any other text (decoder version 12) |

### `loot_drops` (loot: `LO`, `O`; combat: `C`, `CH`)

| Key | Type | |
| --- | --- | --- |
| `via` | string | `window`: an item in a loot window (`LO` items); `receipt`: an `O` line |
| `source_kind`, `source_id`, `first_read` | | as `loot_opens`; for a receipt, the last `LO` within 5 s, else null |
| `item_id` | int | |
| `quantity` | int | |
| `loot_rule`, `threshold`, `group_size` | | as `loot_opens` |
| `read` | string or null | as `loot_opens`; for a receipt, that of the source window, null without one (decoder version 10) |
| `corpse_key` | string or null | as `loot_opens`; a window's items carry their window's key, a receipt that of the source window, null without one (decoder version 12) |

Drop rates count `window` rows only (coin and currency entries of a window are not rows). A window writes one row per
item: stacks of one item listed in one window are added into one row, in the order the items first appear (decoder
version 10; a window that listed an item twice wrote two rows before). `receipt` rows give the attribution for logs that
have no item list.

### `peer_opens`, `peer_drops` (loot: `LW`; social: `GP`, `GM`, `GL`)

The loot windows that group members who run Scarlet read and sent to the uploader's group. One `peer_opens` row per `LW`
line of kind `c` or `g`, and one `peer_drops` row per item of its list, stacks of one item added, as `loot_opens` and
`loot_drops` write a window. They are their own tables, so no query of `loot_opens` or `loot_drops` counts them. When the
member also uploads, the window is also that member's own `LO`; an old part's pseudonyms differ between installs, so only
`corpse_key` tells the two lines are one corpse. `at` is the time the `LW` line was written: the member read the window
`late_s` seconds before it. `level` and `zone_id` are the uploader's at `at`, and no position is kept, since the
uploader was not where the corpse was.

| Key | Table | Type | |
| --- | --- | --- | --- |
| `source_kind`, `source_id` | both | string, int or null | `c` creature (npcID) or `g` object (objectID), read from the GUID in the message. A line of another kind is not a row |
| `first_read` | both | bool or null | `again` 0 true, 1 false: the sender had read the corpse, or the uploader or another member had in the last 5 minutes. One corpse has one first read across `LO` and `LW` |
| `slots` | `peer_opens` | int or null | null when outside 0 to 32767 |
| `has_items` | `peer_opens` | bool | the line lists items |
| `item_rows` | `peer_opens` | int or null | the item entries kept, as on `loot_opens`. Null when the line lists nothing |
| `item_id`, `quantity` | `peer_drops` | int | an entry with an item id or quantity past 2147483647 is not a row |
| `loot_rule`, `threshold`, `group_size` | both | | the rule in force when the line was written, as on `loot_opens` |
| `read` | both | string or null | `fish` for the fishing bobber (object 35591), else null: the window does not say what the sender read it for, and the uploader's casts are not theirs. A query for `loot` or `skin` reads no peer row. The keyed loot tables give a peer window a read when they count it: `loot` for a creature, and for an object the read its own windows have most (docs/LOOT.md, Units of counting, rule 7) |
| `group_at` | `peer_opens` | int or null | as on `kills`; null while solo and without a `social` part, and a removed `social` nulls it |
| `who` | both | string | the sender as uploaded: a name (a pseudonym in an old part). A line whose sender is longer than 64 characters is not a row |
| `late_s` | both | int or null | seconds between their read and the send. Null outside 0 to 86400 |
| `corpse_key` | both | string or null | the last field of `LW`, as on `loot_opens` (decoder version 12) |

### Corpse key

The last field of `K`, `LO` (kinds `c` and `g`) and `LW`: the same 10 hex digits on every client for one creature or
object, so the member who killed it, each member who opened it and each `LW` they sent carry one key. The decoder keeps
a key only when it is exactly 10 lowercase hex digits; anything else is null. The key is 40 bits, so a corpse is
`(source_kind, source_id, corpse_key)`: `kills` has no `source_kind`, and its corpses are creatures. An object that
respawns can keep its GUID and so its key, so for an object the same key more than 5 minutes apart is a second read of
a respawned object, not the same read; a creature gets a new GUID. From decoder version 12 a looted corpse counts once
by `count(distinct (source_kind, source_id, corpse_key))` over the windows of `loot_opens` and `peer_opens` where the
key is present; a window without a key falls back to the first-read rule (docs/LOOT.md, Units of counting). `kills` is
not a window: it joins the windows on `npc_id` and `corpse_key`, and a keyed kill with no window is a corpse nobody
looted or that held nothing.

### `group_spans` (social: `GP`, `GM`, `GL m`, `GL s`; professions: `SL`)

One row per stretch of a session in which the uploader was in a group and nothing below changed. A change closes the
row and opens the next; lines of one millisecond make one change. `at` is the start of the stretch, the session's
start when the group was there at login, and `end` its end (the column is `ended_at`). No name is stored. `kills.group_at`
and `loot_opens.group_at` hold the `at` of the row in force, so a kill joins its group on character, session and that
time. A session that ends in a group closes its last row at the session's end.

| Key | Type | |
| --- | --- | --- |
| `end` | int | ms |
| `size` | int or null | head count: the uploader and the members `GM` and `GL m` name; the `GP` size until one is named (`GP` is written when the character joins or leaves a group, not when its size changes) |
| `raid` | bool or null | the last `GL s`; null before one |
| `members_known` | int | members with a `GL m` line, the uploader included |
| `classes` | string or null | the class files of those members, one each, sorted, comma-joined: `PRIEST,ROGUE,WARRIOR` |
| `tanks`, `healers`, `damage`, `no_role` | int | those members by `GL m` role (`t`, `h`, `d`; anything else is no role) |
| `level_min`, `level_max` | int or null | their levels |
| `guild_mates`, `friends` | int | their `GL m` flags |
| `skinners` | int or null | uploader only: 1 when the uploader has a rank in Skinning (`SL`), else 0; other members' professions are not recorded. Null without a `professions` part. The skill scan at the session's start (`SL` baseline `s`) does not split a row |

### `group_mates` (social: `GP`, `GM`, `GL m`)

One row per session and other player the uploader was grouped with for at least one second (decoder version 25).
`group_spans` holds no name, so this is where the session's players are named. A player is in the group from a `GM` line
that puts them in (`1`) until a `GM` line that takes them out (`0`), a `GP` line that goes solo or the session's end,
and a second `1` for a player already in changes nothing. A `GP` line that names a new size closes nobody. A player who
leaves and comes back adds both stretches. A stretch that began before the session's start counts from the start. Only a
`GM` line puts a player in the group; `GL m` lines, wherever they stand in the session, give the class and the flags.
The uploader's own name is never a row. Rows are written in the order of the player's lower-case name, so a second decode
writes the same bytes. `at` is the start of the player's first stretch.

| Key | Type | |
| --- | --- | --- |
| `who` | string | the player as the upload carries the name, as `group_loot.who` is kept. For `GM` and `GL m` that is the name itself, `Name-Surname` as the addon wrote it. The first spelling the session used. Only the account's owner sees it (DESIGN.md, Session bands) |
| `class_file` | string or null | the class file of the last `GL m` line of the session that names the player with a class; null when none did |
| `friend`, `guild_mate` | bool | true when a `GL m` line of the session flagged the player a friend, or a guild mate |
| `seconds` | int | the whole seconds the player was in the group during the session, at least 1 |

### `group_loot` (loot: `LT`, `LW`; social: `GL m`, `pn`)

What another member of the uploader's group received (the uploader's own receipts are `loot_drops`). One row per `LT`
line.

| Key | Type | |
| --- | --- | --- |
| `kind` | string | `l` looted (by the rule, a roll win or a master looter's pick), `p` the client pushed the item to them |
| `who` | string | the receiver as uploaded: a name (a pseudonym in an old part) |
| `class_file` | string or null | the class file of the member `who` names, found through the session's `pn` lines and the `GL m` line of that name. Null without a `social` part; a removed `social` nulls it |
| `item_id`, `quantity` | int | |
| `loot_rule`, `threshold`, `group_size` | | as `loot_opens` |
| `source_kind`, `source_id` | string or null, int or null | the source of the `peer_opens` window of the same `who` that lists the item and was read nearest the receipt, within 60 s of it (the read is `late_s` before the `LW` line). A window is not used up by a receipt, so two receipts of one item can name one source. Null when no such window was sent, so a member who does not run Scarlet leaves it null (decoder version 12) |

### `loot_rolls` (loot: `LD`, `RW`, `RL`; social: `GL m`, `pn`)

One row per player per roll. A roll is one item the group rolled for; `roll_no` counts the rolls of the session from 1
and every player's row of one roll shares it. A player's lines for one item within 60 s are one row, and a roll that
came from the chat and from the roll history (`LD` src `c` and `h`) is one row. A line more than 2 s after a roll's
outcome starts a new roll, so the history's repeat of a win belongs to the roll the chat gave and a second copy of the
item is a roll of its own.

| Key | Type | |
| --- | --- | --- |
| `roll_no` | int | |
| `item_id` | int | |
| `who` | string | the character's own name for the uploader's row (`mine`), else the player's name (a pseudonym in an old part) |
| `mine` | bool | the uploader's own row (`RL`, `RW`) |
| `class_file` | string or null | as on `group_loot` |
| `roll_type` | string or null | `pass`, `need`, `greed`, `disenchant` or `transmog`; null when no line said |
| `roll` | int or null | the number rolled |
| `outcome` | string or null | `all_passed` when everyone passed (`LD a`); else `won`, `lost` (rolled, and someone else won) or `passed`. Null when the session has no winner for the roll |
| `decide_ms` | int or null | the uploader's own rows: the `RW o` extra, the time the client gave to decide |
| `loot_rule`, `threshold`, `group_size` | | as `loot_opens`, when the row's first line was read |

### `boss_loot` (loot: `EL`, `LO`)

Someone in the uploader's group received an item from a boss encounter. Every member of the group who uploads writes
a row for the same drop, so a page counts a drop once (DESIGN.md).

A boss's loot that comes as a corpse window, not an `EL` line, writes a row too (decoder version 31): the client writes
no encounter loot event for corpse loot. A `LO c <npcID>` line inside a dungeon run (never a skinning or gathering window) whose creature id is a boss of the
instance (in the generated catalog, or learned from an `E 0` end that lists exactly one creature for an encounter the
catalog has no creature for), with a kill of that boss in the same run or less than ten minutes before the line,
writes one row per item the window lists, stamped with the time of the boss kill, not of the window, so members who open the corpse either side of a ten minute bucket count one drop: `encounter_id` is the boss's encounter, `who` and `class_file` are null (the
window does not say who took the item). An item is written once for each corpse and encounter, so reading the window
again writes nothing. A page that counts drops takes the larger of an uploader's `EL` rows and corpse rows of an
encounter, not their sum.

| Key | Type | |
| --- | --- | --- |
| `encounter_id` | int or null | the client's encounter id |
| `item_id` | int or null | |
| `quantity` | int or null | |
| `who` | string or null | the receiver: the uploader's own `Name-Surname` for their loot, the name of another player (a `~` pseudonym in an old part) |
| `class_file` | string or null | the receiver's class file name |

### `skill_ups` (professions: `SK`, `SL`)

| Key | Type | |
| --- | --- | --- |
| `kind` | string | `SK` (a skill went up; named) or `SL` (a skill line, by id) |
| `skill` | string or null | `SK` name |
| `skill_id` | int or null | `SL` skillID |
| `rank` | int or null | |
| `max` | int or null | `SL` |
| `baseline` | bool or null | `SL` baseline `s`; null for `SK` |

### `skill_listings` (professions: `KN`, `SV`)

One row per `KN` line (a skill line's name and category) and per `SV` line (a header row of the skills list, written with
the session's `SL` baseline), from decoder version 20. A `KN` line is kept before the session's `S` line too.

| Key | Type | |
| --- | --- | --- |
| `kind` | string | `KN` or `SV` |
| `skill_id` | int or null | `KN` skillID |
| `name` | string or null | `KN` skill name, `SV` header name |
| `category_id` | int or null | `KN` categoryID; null when the line names none |
| `collapsed` | bool or null | `SV`: `true` unless the line says `0` |
| `category_ids` | string or null | `SV`: the categories of the rows under the header, comma-joined; null when empty |

### `crafts` (professions: `CR`; with `CB`, `RD`, `TS`, `SL`, `CS`)

One row per crafted item. `item_id`, `quantity`, `crit`, `multicraft`, `recipe_id` (recipeSpellID), `quality`: int or
null each. A lure is not a craft: an item's spell cast is followed at once by a `CR` for the fishing pole, with `enchant`
`1`, an empty recipe and no `CB` before it. A `CR` with `enchant` `1`, no `CB` since the last `CR` or `CS`, and an item
that is the main hand item (the last `G` of slot 16) is such an application and writes no row. So is one with an empty
recipe in a session that has no `G` of slot 16 yet: the addon logs `G` only when the slot changes, so the main hand is
not known, and the item of that `CR` is taken as the main hand from then on (the pole the lure is on). A weapon
enchant such as a spellstone reads the same way and writes no row either. Not every real craft has a `CB` before it
(2 of 54 in the first recording), so a craft with `enchant` `1` is decided by the main hand and the recipe, not by `CB` alone.

| Key | Type | |
| --- | --- | --- |
| `profession_id` | int or null | the professionID of the last `TS 1` of the session, or its parentProfessionID when it has one (`0` is none). Null when no window opened before the craft |
| `difficulty` | int or null | the recipe's last `RD` difficulty: `0` optimal, `1` medium, `2` easy, `3` trivial. Null when no `RD` named the recipe |
| `skill` | int or null | the rank in the profession's skill line before the craft, from the last `SL` of the line (a child line counts as its parent). Null when no `SL` of it came before |
| `skill_up` | bool or null | an `SL` of the line raised the rank within 2 s after the craft. A rise belongs to the last craft before it |
| `enchant` | bool or null | the `CR` enchant field. Null on older lines |
| `sitting_gap` | number or null | seconds since the previous craft of the same profession, when that is 120 s or less. Null starts a new sitting |

`camp_stays.crafts` counts these rows only.

### `gathers` (professions: `SL`; combat: `C`, `CH`, `F`; loot: `LO`; build: `G`; movement: `P`)

One row per gathering attempt: fishing, herbalism, mining and skinning. `at` is when the cast began: the `C` line for
fishing, and for the others the `C` line minus its cast seconds, since the client logs those casts when they succeed. A
cast that fails or is cancelled is not logged, so herb, ore and skin rows are successes. Fishing logs the cast at its
start and a `CH` when the channel ends; a `CH` with its cast is one row. A fishing channel under 2 s with no loot window
is a cast the player cancelled and writes no row; without a `loot` part it cannot be told from a bite, so it is kept.
A loot window belongs to the last attempt that ended before it, within 2 s, and to no other. The spell ids are one table in
`part/src/professions.rs` (`App\Support\GatherKind` on the PHP side). Skinning is a cast, then an `LO c` of the creature
(FORMAT.md). Recordings on the server confirm it (2026-11-22): skinning windows of one creature carry skin rows in
`gather_items`. `loot_opens.read` is `skin` for the same windows by the decoder's rule.

| Key | Type | |
| --- | --- | --- |
| `kind` | string | `fish`, `herb`, `ore` or `skin` |
| `spell_id` | int | the gathering spell cast |
| `seconds` | number or null | fishing: the `CH` seconds, the wait for the bite. Others: the `C` cast seconds |
| `looted` | bool or null | a loot window of the right source (`g` for fishing, herbs and veins; `c` for skinning) within 2 s after the end of the cast (the `CH`, or the `C` of the others). Null without a `loot` part |
| `source_id` | int or null | the `LO` id: the bobber (35591) or a school's object, the herb or vein object, the skinned creature. Null without a window |
| `again` | bool or null | the `LO` again flag: the same vein or creature was read in the last 5 minutes, which is how a second strike on one vein reads. Null on older lines |
| `skill` | int or null | the rank in the kind's skill line (Fishing 356, Herbalism 182, Mining 186, Skinning 393; a child line counts as its parent) before the attempt, from the last `SL` of the line. Null when the session has not said |
| `skill_up` | bool | the rank rose within 2 s after the loot window (after the end of the cast without one). Read from the `SL` rank, not from `SK`, which is named by locale |
| `gap` | number or null | seconds from the end of the previous attempt of the same kind (its loot window when it had one) to `at`, when that is 120 s or less and not negative. Null starts a new trip |
| `lure_spell` | int or null | fishing: the spell cast for the last lure applied to the pole in the main hand, in this session |
| `lure_age` | number or null | fishing: seconds from that application to `at`. A page decides how long a lure lasts: `GatherKind::LURE_SECONDS` is 600, the classic length, and no recording has confirmed it |
| `pole_item` | int or null | fishing: the main hand item (`G` slot 16) at the cast, or the item a lure was applied to (see `crafts`) when no `G` of the slot came before. Null when the session has said neither; a removed `build` group nulls it |
| `in_combat` | bool or null | an `F 1` is open at the cast |
| `map`, `x`, `y` | int or null | the last `P` at or before the cast, as `path_points` reads it. Null without a `movement` part or before a first `P` |

A lure is keyed by the item it was applied to, so a weapon enchant on another item is never a fishing row's lure. The
ingest adds `u` and `v` from `map` and `x`, `y` the way it does for `path_points`.

### `gather_items` (professions: `SL`; combat: `C`, `CH`; loot: `LO`, `O`; movement: `P`)

One row per item a gather gave. `at` is the loot window's. The items come from the `LO` item list; coin (`m`) and
currency (`c`) entries are not rows. Lines before 2026-11-20 have no list: the `O` lines within 2 s after the window are
the items. One row also for each item that came out of a caught container opened later (`LO i <itemID>`, where that item
was caught in this session): `kind` is `fish`, `source_id` is null and `container_item_id` is the container. A window of
`LO i` that names no item (most of them) cannot be tied to a catch and writes no rows.

| Key | Type | |
| --- | --- | --- |
| `kind` | string | `fish`, `herb`, `ore` or `skin` |
| `source_id` | int or null | the `LO` id of the window, as on `gathers`. Null on a container's items |
| `item_id` | int | |
| `quantity` | int | |
| `skill` | int or null | the rank in the kind's skill line when the attempt began; for a container's items, when it was opened |
| `map` | int or null | the last `P` map at the attempt, or at the opening. Null without a `movement` part |
| `container_item_id` | int or null | the caught container the item came from |

### `path_points` (movement: `P`)

`map`, `x`, `y`, `facing`: int or null each. By far the most rows (about 80 percent). `mode` (string or null) is
the mode of the `W` stretch that covers the point, `W.at - round(seconds*1000) - 1000 <= at <= W.at` (a second
of slack at the stretch's start): `f` running, `w` walking, `m` mounted, `s` swimming or `a` flying. It is null
when no `W` covers the point: a stretch under 1 yard, a point written while standing, a `W` without seconds.
A `W` ends its stretch after its points, so a point's row waits for that `W` and keeps the `level` and
`zone_id` of its `P` line; rows still waiting when the session ends are written before the `sessions` row with
a null `mode`. `mode` came with decoder version 16.

### `movement_stretches` (movement: `W`)

A stretch of movement ended: one row per `W` line. `mode` (string or null) is `f` running, `w` walking,
`m` mounted, `s` swimming or `a` flying; `yards` (int or null) is the length of the stretch in yards,
`seconds` (int or null) how long it lasted and `jumps` (int or null) how many jumps were in it. The
`jumpAt` field, the second of each jump, is not kept.

### `flights` (movement: `T`)

One row per flight along a flight path: a `T 1` (the flight started) followed by a `T 0` (it ended) in the same
session. `at` is the `T 1`'s time, and `level` and `zone_id` are as at it. `map`, `x`, `y`: int or null each,
the position the flight started from; `to_map`, `to_x`, `to_y`: int or null each, where it landed; `ms` (int)
is the `T 0` time minus the `T 1` time. A `T 1` with no `T 0` before the session ends, or a `T 0` with no
`T 1`, gives no row; a second `T 1` replaces a still waiting one. New with decoder version 16.

### `emotes` (social: `EM`)

One row per emote use. `token` (string or null) is the emote the way the addon writes it (`LOL`, `WAVE`).

### `hardcore_deaths` (social: `HD`)

The server's notice that a hardcore character died. The same notice reaches every uploader online, so each of them
writes a row and the pages count a death once: by `who` (the notice when it names nobody), `died_level` and the minute.
`level` and `zone_id` are the uploader's, as on every fact row.

| Key | Type | |
| --- | --- | --- |
| `who` | string or null | the Name-Surname in the notice |
| `died_level` | int or null | the level the notice ends with |
| `notice` | string or null | the notice text, 200 characters at most |

### `who_results` (social: `WH`)

One row of a /who result: `name`, `player_level` (int or null), `class_file`, `race`, `zone_name`, `guild`
(strings or null).

### `inspected_gear` (social: `IG`)

`name` and `items` (string or null): the `slot:itemID:enchantID:suffixID` list, joined by commas.

### `battleground_matches` (pvp: `BM`)

One row for each `BM 0`, a match that ended, at its end. The zone name, `rated` and `arena` come from the `BM 1` of the
same instance when the session has it (`arena` from the end line first).

| Key | Type | |
| --- | --- | --- |
| `instance_id` | int or null | `instanceMapID` |
| `zone_name` | string or null | |
| `rated`, `arena`, `affects_rating` | bool or null | |
| `team` | int or null | the uploader's side: `0` Horde, `1` Alliance |
| `winner` | int or null | the winning side as the client reports it |
| `duration` | int or null | the client's number |
| `result` | string or null | `w` won, `l` lost, `d` drawn |

### `battleground_scores` (social: `BO`)

Another player's scoreboard row. `match_at` (ms) is the end of the match: the `BM 0` of the session within the 10
minutes before the row. When the session has none, the first row of a run of rows less than 2 minutes apart gives
`match_at`, and `instance_id` is null. One uploader's rows of one match share `match_at`.

| Key | Type | |
| --- | --- | --- |
| `match_at` | int | ms |
| `instance_id` | int or null | |
| `name` | string or null | Name-Surname, in clear (social group) |
| `faction` | int or null | `0` Horde, `1` Alliance |
| `class_file` | string or null | |
| `killing_blows`, `honorable_kills`, `deaths`, `honor_gained`, `damage_done`, `healing_done` | int or null | `?` is null |
| `stats` | string or null | the mode's objective numbers, `id:value` joined by commas |

`BS`, the uploader's own row, is not decoded.

### The `fight_*` tables (combatlog: `FT`, `FP`, `FZ`, `FS`, `FE`, `FI`, `FD`, `FA`)

Came with decoder version 33. One row per line, written as the line is read; every row's `at` is the start of its
fight (the time all lines of a fight carry), so the rows of one fight share it. `fight_no` is the fight's number in the
upload and `p` the player's number in that fight (DESIGN.md, Combat log fights): they join rows of one upload and are
never identities. A line with no `fight_no` (and, where the table has it, no `p`) writes no row, and neither does a
second `FT` of a number already read or a second `FP` of a `p`. Zero fields of `FS` and `FE` are `0`, not null. The
`name` of a player is Name-Surname as the log gave it, in clear. The uploader is the character whose session holds
the lines; `fight_players.logger` marks the player that character is.

`fight_uploads` (`FT`):

| Key | Type | |
| --- | --- | --- |
| `fight_no` | int | |
| `kind` | string | `e` encounter, `t` anything else |
| `encounter_ids` | string or null | comma-joined, null for a `t` fight |
| `difficulty_id`, `group_size` | int or null | encounter fights |
| `success` | bool or null | encounter fights |
| `seconds` | number | the line's length, two decimals |
| `instance_key` | string or null | `server-instanceID-zoneUID`; null when no creature appears |
| `events` | int | |
| `name` | string or null | |

`fight_players` (`FP`): `fight_no`, `p`, `guid` (`Player-<server>-<8 hex>`), `name`, `class_file` (string or null),
`spec_id` (int or null), `player_level` (int or null), `active_seconds` (number or null), `logger` (bool).

`fight_loadouts` (`FZ`): `fight_no`, `p`, `stats` (22 ints in the log's order, an empty one `0`), `talents` (`[nodeID,
entryID, rank]` triples), `gear` (objects `slot`, `item`, `enchant` (int or null), `gems`, `bonus` (int lists)),
`auras` (objects `spell`, `stacks`).

`fight_spells` (`FS`): `fight_no`, `kind` (`d` damage done, `h` healing done, `a` absorbs, `t` damage taken, `c`
casts), `p`, `by_npc` (the pet that cast it or the creature that hit the player; int or null), `spell_id` (`0` a melee
swing), `amount`, `overflow` (overkill or overheal), `count`, `crits`, `misses`, `absorbed`.

`fight_creatures` (`FE`): `fight_no`, `npc_id`, `seen`, `died`, `damage`.

`fight_actions` (`FI`): `fight_no`, `kind` (`i` interrupt, `x` dispel, `s` steal, `r` resurrect), `p`, `spell_id`,
`extra_spell_id` (the interrupted, dispelled or stolen spell; int or null), `count`.

`fight_deaths` (`FD`): `fight_no`, `p`, `seconds` (from the fight's start), `x`, `y` (world yards times 10), `ui_map_id`
(int or null each), `hits` (up to 5 objects, newest first: `spell` (the spell id, or the type of an environmental hit),
`amount`, `overkill`, `by` (a creature's npcID as an int, `p<n>` as text for a group player, or null)).

`fight_auras` (`FA`): `fight_no`, `p`, `type` (`b` buff, `d` debuff), `spell_id`, `seconds`, `applies`, `max_stacks`
(int or null).

The canonical tables `fights`, `fight_sources`, `fight_combatants`, `combatants` and `combatant_votes` are not decoder
rows: ingest builds them from the counted `fight_*` rows of all uploaders (DESIGN.md, Combat log fights), and a page reads them, never the
rows above, to count a fight once. A session with no `combatlog` part writes no `fight_*` row and nothing is nulled
for it: the group has no column in another table.

### `auction_prices` (economy: `AQ`)

One row per `AQ` line: a price the auction house showed the player. `kind` (string or null) is `c` a commodity
search (lowest unit price, `quantity` everything on sale), `i` an item search (lowest buyout among the first 50
results) or `b` one browse row. `item_id`, `price` (copper), `quantity`, `listings`, `item_level` and `suffix` are
int or null each; `item_level` and `suffix` are the item key's and null for a commodity. `realm_id` (int or null) is
the realm id of the session's `RU` line, null when the session has not read one by the time of the line. Sellers and
bidders are never in the line.

### `camp_stays` (combat: `A`, `C`, `D`; xp: `AFK`; professions: `CR`; movement: `P`)

One row per stay by a campfire: the span the character holds the aura Campfire Nearby (1283391), which the client
gives only while a fire is in range. `at` is the start of the stay, and `level` and `zone_id` are those at that time.
The spell ids and their kinds are one table in `part/src/camp.rs` (`App\Support\CampSpell` on the PHP side). An `A 0`
for an aura that is not open is ignored. After a loading screen the client lists every aura again: an `A 1` for each,
then an `A 0` with the held seconds of the instance it replaced. So an `A 1` for a camp aura that is already open carries
on the same stay or row, and the `A 0` that follows it within 2 s ends nothing. A renewed instance can also run beside
the one it renewed: an `A 0` with seconds ends the instance whose start (the `A 0` time minus its seconds) is nearest,
and the stay or row ends only with the last one. A stay still open at the session's end closes at the session's end. The `CP` camp-visit line is not read: it also counts the hour-long Camp Benefits buff, so
it overstates the time at a camp (Medalink/scarlet#2).

| Key | Type | |
| --- | --- | --- |
| `seconds` | int | length of the stay: the `seconds` of the `A 0` line, rounded; else the time to the session's end |
| `carried` | bool | the aura was on at the session start: its `A 1` has the initial `s`, or came in the first 10 s of the session, when the first scan lists what is already on. The row continues a stay of the session before |
| `ended` | string | `w` the aura went while the session ran, `s` the session ended near the fire |
| `afk_seconds` | int or null | time between `AFK 1` and `AFK 0` inside the stay. Null without an `xp` part |
| `sat_seconds` | int | time inside the stay that a sit timer aura (Welcoming Campfire, 1229739 or 1289723) was held |
| `benefits` | bool | an `A 1` of Camp Benefits (1229741) fell inside the stay. One for a buff still held counts only while a sit aura is on, which is a sit that finished; without it, it is the scan after a loading screen. A loading screen in the middle of a sit reads as a gain too. A buff refreshed this way stays one `camp_benefits` row, so stays with `benefits` can outnumber the rows gained One in the first 10 s of the session does not count: that is the first scan listing a buff already on |
| `tent_seconds` | int | time inside the stay that the tent rest aura (1229487) was held |
| `campfire_spell_id` | int or null | the campfire the character placed (1307227 Basic, 1307252 Journeyman, 1307237 Expert): the last `C` of one from 60 s before the stay to its end, and not before the end of the stay before it, so one cast counts for one stay. Null when the fire was someone else's or already there |
| `placed_tent`, `placed_chair` | bool | the same for the Camp Tent (1307230) and Camp Chair (1307229) casts |
| `crafts` | int or null | `crafts` rows inside the stay: a lure or weapon enchant is not one. Null without a `professions` part |
| `died_after` | bool | a `D` from 2 s before the stay's end (the `D` line can come before the `A 0`) to 300 s after it. False for a stay the session ended |
| `map`, `x`, `y` | int or null | the last `P` at or before the start of the stay, as `path_points` reads it. Null without a `movement` part or before a first `P` |

The ingest adds `u` and `v` from `map` and `x`, `y` the way it does for `path_points`.

### `camp_benefits` (combat: `A`, `D`; xp: `X`)

One row per Camp Benefits aura (1229741) or benefit buff held, whether or not a stay of the same session holds it: the
nine buffs of the objects placed at a camp are 1229519 Camp Chair, 1230124 First Aid Kit, 1230172 Sharpening Wheel,
1230164 Lodestone, 1230587 Mana Well, 1229513 Incense Candle, 1229718 Faction Banner, 1230098 Fish Bowl and 1230653
Enchanted Lute. `at` is when it was gained.

| Key | Type | |
| --- | --- | --- |
| `spell_id` | int | |
| `seconds` | int | held: the `seconds` of the `A 0` line, rounded; else the time from the `A 1` to the end of the aura or of the session. An `A 1` while the aura is on (a refresh, or the scan after a loading screen) carries on the same row, and the `A 0` that follows it within 2 s belongs to the instance it replaced and ends nothing; nor does an `A 0` whose seconds point to one of several instances still on |
| `carried` | bool | already on at the session start: the `A 1` has the initial `s`, or came in the first 10 s of the session. A row that is not carried is a buff gained in the session |
| `lost_to_death` | bool | a `D` line within 2 s of the aura ending, before or after. False when the session ended it |
| `duration` | int or null | seconds the buff was given for: the longest duration of its `A 1` lines. Camp Benefits is given for 3600 or 7200 |
| `xp` | int or null | experience gained while the aura was held: the sum of the `X` lines from the gain to the end. Only on a Camp Benefits row (1229741); null on the nine buff rows, and null without an `xp` part |
| `deaths` | int or null | `D` lines from the gain to the end, and up to 2 s after it when a death took the aura. Only on a Camp Benefits row; a row with `lost_to_death` has at least one |

### `quest_baselines` (quests: `QB`)

One row per read of the quests the client says the character completed: a lifetime list, whatever Scarlet saw. The
`QB` lines of one read come in a row with the same total, 400 ids a line, so the decoder joins them: a read ends when
its ids reach `total`, when a `QB` of another total comes, or when the session ends. `at` is the first line of the read.

| Key | Type | |
| --- | --- | --- |
| `total` | int | the size of the whole list |
| `ids` | string | the questIDs of the read, comma-separated, in the order the lines gave them. Shorter than `total` when a line is missing |

### `title_baselines` (collections: `KT`)

One row per `KT` line: the titles the character knows. `total` (int) is how many it knows and `ids` (string) their ids,
comma-separated.

### `explored_baselines` (world: `EB`)

One row per read of how much of each zone map the character uncovered. The `EB` lines of one read follow each other
(at most 150 maps a line), so the decoder joins the lines that come within 5 seconds of the one before. `at` is the
first line of the read.

| Key | Type | |
| --- | --- | --- |
| `zones` | int | the maps of the read with at least one explored overlay |
| `maps` | string | `uiMapID:overlays` for each map, comma-separated, in map order; a map named twice keeps its larger count |

### `reputation_standings` (collections: `RF`)

One row per `RF` line: the character's standing with one faction, written when it differs from the last line for that
faction (decoder version 19). The latest row of a faction is its current standing. Faction names are in `names`, kind
`faction`, from the `FN` lines.

| Key | Type | |
| --- | --- | --- |
| `faction_id` | int | the client's factionID |
| `reaction` | int or null | the client's tier: `1` hated up to `8` exalted |
| `standing` | int or null | the client's number |
| `floor`, `ceiling` | int or null | the bounds of the tier; equal for a tier the client gives no bounds |
| `at_war`, `account_wide` | bool | `RF` fields atWar and accountWide |
| `baseline` | bool | why is `s`: the first read of the session |

### `legacy_ranks` (collections: `LN`)

One row per `LN` line: a node of a Legacy tree that changed its committed rank (a purchase, a refund or a reset), or, with
`why` `s`, the rank of every node that has one at login (decoder version 29). A character's rank of a node is the `rank`
of its latest row. Spell names are in `names`, kind `spell`, from the `SN` lines.

| Key | Type | |
| --- | --- | --- |
| `tree_id` | int | `1187` Professions, `1188` Adventure, `1189` Progression |
| `node_id`, `entry_id` | int | the client's nodeID and the active entryID |
| `rank` | int | the node's committed rank after the line |
| `old_rank` | int or null | the rank before the line; null on a login baseline |
| `ranks_purchased` | int or null | the purchases behind `rank` |
| `max_ranks` | int or null | the most ranks the node takes |
| `spell_id` | int or null | the entry's spell, `0` and empty become null |
| `name` | string or null | the definition's own name, filled only when the node has no spell |
| `why` | string | `s` a login baseline; empty on a change |

### `instance_locks` (combat: `IS`)

One row per `IS` line: an instance lock from the client's raid info list, or a world boss lock. Keys after the common ones:

| Key | Type | |
| --- | --- | --- |
| `name` | string or null | the instance's or world boss's name |
| `instance_id` | int or null | the instance's map id, or the client's world boss id for raid `2`. Null when the client gives none |
| `difficulty_id`, `max_players`, `done`, `total` | int or null | empty for a world boss lock |
| `reset_seconds` | int or null | the time until the lock resets, counted from `at` |
| `locked`, `extended` | bool | |
| `raid` | int | `1` a raid, `2` a world boss lock, `0` otherwise |
| `why` | string or null | `s` the first read of a session, `c` a lock that is new or whose `done` moved |

The client leaves out a lock that has run out and is not extended, so a lock still holds while its latest row has
`at + reset_seconds` ahead and `locked` or `extended`. A lock that was reset early still shows until then, since nothing
is written for it.

### `creature_sightings` (world: `NS`)

`npc_id`, `npc_level` (int or null; -1 when the client hides it), `classification` (string or null),
`creature_type` (string or null), `family` (string or null), `reaction` (int or null), `map`, `cell_x`, `cell_y`
(int or null; cells are 0.015 of the map).

With a `combat` and a `world` part, a `DM e` line read inside a dungeon run (the zone is an instance, `zone_id` below 0)
also stages one row for each npcID of its `enemies` field (at most 15 tokens per line), flushed at session end once for
each (`zone_id`, npcID) pair that no `NS` line wrote anywhere in the session (decoder version 32). Class files and `p`
in `enemies` write none. The row has `npc_id` and the common keys; `npc_level`, `classification`, `creature_type`,
`family`, `reaction`, `map`, `cell_x` and `cell_y` are null. Removing the `combat` group deletes these all-null dungeon
rows from `creature_sightings`. Because `DM e` rows are written once per session rather than once per character, dungeon
creatures seen only via `DM e` accumulate one sighting per session.

### `talent_changes` (build: `TA`)

A talent point picked, refunded or moved after the first read of the session (`TA` with why `c`). The baseline `TA`
lines of why `s` are the ranks held at the first read: they have no order, so they write no row; they set the ranks
the later rows count from. Keys after the common ones:

| Key | Type | |
| --- | --- | --- |
| `spec_group` | int | the talent group, `1` or `2` |
| `node_id`, `entry_id` | int or null | the node and the entry it holds |
| `rank`, `old_rank` | int | rank after and before |
| `max_ranks`, `spell_id` | int or null | |
| `kind` | string | `pick` (rank rose), `refund` (rank fell), `swap` (a choice node changed entry at the same rank) |
| `point_no` | int or null | for a pick: the points the group holds after it, so the ordinal of the point in the build. Null when the session had no baseline of the group first |
| `respec_index` | int or null | the respec of this session the row belongs to (below); null for a point earned by levelling |

### `talent_respecs` (build: `TA`, `TQ`)

Refunds that came in one read (same `at`) are one respec; the picks that follow, at the same level, belong to it until
the group holds the points it held before. A level up ends it. One row per respec, written at the end of the session.

| Key | Type | |
| --- | --- | --- |
| `spec_group` | int | |
| `kind` | string | `reset` (a `TQ r` within 60 s before), `spec` (a `TQ i` within 60 s before), else `refund` |
| `cost_copper` | int or null | the cost of a `TQ p` offer within 10 minutes before |
| `points_moved` | int | points refunded |
| `hash_before`, `hash_after` | string | the build hash before the refunds and when the respec ended (the points were back, a level up, or the session ended) |
| `respec_index` | int | order in the session, from 0; the same number as on `talent_changes` |

### `talent_snapshots` (build: `TG`, `TA`)

One row per `TG` line whose build or loadout differs from the group's last row of the session (the first `TG` of a
group always writes one). A `TG` whose group is not a number (older logs) writes none.

| Key | Type | |
| --- | --- | --- |
| `spec_group`, `groups` | int or null | the active group and how many exist |
| `spec_id`, `spec` | int, string or null | |
| `tree_id` | int | |
| `tab_points` | string or null | the `TG` tabs field, `groupID:spent:available` comma-joined |
| `spec_tab_id` | int or null | the tab with the most points spent; null when none or two tie |
| `class_points`, `spec_points`, `config_id` | int or null | |
| `build_hash` | string | 16 hex digits, FNV-1a of the sorted `node:entry:rank` list. Equal ranks give equal hashes |
| `ranks` | string | `node:entry:rank:spell:tab` for every node with a rank, comma-joined, sorted by node, from the `TA` lines read so far; spell and tab are empty when the line had none |
| `loadout`, `why` | string or null, string | the `TG` fields |

### `talent_group_spans` (build: `TG`)

One row when the session's first build is read (`TG` why `s`) and when the active group changes (why `w`): the time
from the row to the next row of the session, or to the session's end, was played with `spec_group` active. The
character page's play time per spec group sums those. A `TG` whose group is not a number (older logs) writes none,
and a row whose group the last one already named writes none.

| Key | Type | |
| --- | --- | --- |
| `spec_group` | int | the talent group, `1` or `2` |

### `gear` (build: `G`, `EN`, `GT`)

One row for each equipment slot (1 to 19) a `G`, `EN` or `GT` line of the session touched, written at the session's end:
the slot's state after the session's lines were replayed in order, and the time of the last line that set it. `G` with
itemID 0 empties the slot. `G` with another item (or suffix) sets the item and suffix, sets the enchant and gems when the
line has them (its sixth and seventh fields; an empty enchant field means the client could not read the link and sets
nothing) and drops the tooltip. `G` naming the held item sets the enchant and gems the same way and moves `at` only when
it set them. `EN` sets the enchant and gems of the held item; a tooltip stored for the item is dropped when they change,
unless a `GT` for the item was read at most 2 seconds before the `EN` (the addon writes a changed link's `GT` first and its
`EN` up to half a second later), in which case it stays. `GT` sets the tooltip when its item is the held one. A line
for another item than the one held, in a slot an emptying `G` left empty, is ignored; in a slot no `G` named, `EN` and
`GT` adopt their item. A line whose item, suffix or enchant is above 2147483647 (or below 0, the suffix below -2147483647)
is dropped, since the store keeps them in `integer` columns. `session` is the only prefix column; `level` and `zone_id`
are not written.

| Key | Type | |
| --- | --- | --- |
| `slot` | int | 1 head, 2 neck, 3 shoulder, 4 shirt, 5 chest, 6 waist, 7 legs, 8 feet, 9 wrist, 10 hands, 11 and 12 fingers, 13 and 14 trinkets, 15 back, 16 main hand, 17 off hand, 18 ranged, 19 tabard |
| `item_id` | int or null | null when the slot was emptied |
| `suffix_id` | int or null | null when only an `EN` or `GT` named the item |
| `enchant_id` | int or null | `0` is read and means none; null is not read in this session |
| `gems` | string or null | the gem item ids comma-joined, at most 4 (an item link holds no more), each from 1 to 2147483647, anything else in the field left out; `""` is read and means none; null is not read |
| `tooltip` | string or null | the `GT` text, at most 1200 characters; null when none was read for the held item and enchant |
| `at` | int | milliseconds of the last line that set the row |

### `stats` (build: `SC`)

One row for each key of the `SC` list in FORMAT.md that a session's `SC` lines named, written at the session's end: the last
value of the key in the session and the time of that line. The reason of the line is not read: every `SC` value is the full
current value, buffs and food included, as the game's character screen shows it. A key outside the list, a line with no
number and a line of another code are ignored. `session` is the only prefix column; `level` and `zone_id` are not written.

| Key | Type | |
| --- | --- | --- |
| `key` | string | `str agi sta int spi armor hp mp ap rap crit rcrit scrit sp heal hit shit exp haste rhaste shaste swing regen dodge parry block rholy rfire rnature rfrost rshadow rarcane ilvl` |
| `value` | number | the stat, as read |
| `at` | int | milliseconds of the line the value was read from |

The decoder's `at` is the line's own time, which a client clock can set wrongly. The store (`StoreDecodedSession`) writes
`gear` and `stats` rows into `character_gear` and `character_stats` only after the plausibility pass, and only for a
session that still counts, and it dates each row no later than the newest `parts.created_at` among the parts the decode
read, the server's own time. A session that later stops counting leaves the rows it wrote; the next counted session that
reads the slot or key later replaces them.

### `talent_trees`, `talent_nodes` (build: `TV`, `TD`; names group)

The layout of a class tree, which is the same for every player of a client build. Like `names`, these rows carry
`session` only. `build` is the client version of the `S` line (a string such as `1.60.1`, null when the line has none). A `TD` whose tree has no `TV` earlier in the session is
skipped. `layout_hash` is the decoder's own, the SHA-256 in 64 hex digits of the `TV` class and node count and every `TD` line as
they were sent, so a stored layout is keyed by the content it holds and not by the hash the `TV` line claimed, and no
other content shares its key.

`talent_trees`: `build`, `tree_id`, `class_id`, `node_count`, `layout_hash`.
`talent_nodes`: `build`, `tree_id`, `layout_hash`, `node_id`, `pos_x`, `pos_y` (the client's raw numbers, drawn at
`pos_x / 10` and `-pos_y / 10`), `node_type`, `max_ranks`, `tab_id`, `entries` (`entryID:spellID:maxRanks`
comma-joined), `edges` (`targetNode:type` comma-joined).

### `zones` (core: `Z`)

One row per distinct (zone id, zone name) in the session. `at` is the session start, `level` and `zone_id` are null.
A `Z` line written on entering or leaving an instance can carry a stale `uiMapID` (the continent map the addon read
last outside) or a stale name (the instance's name still held after leaving): a line with an instance type and an
instance id keys its row on the negated instance id (`party`, `raid`, `pvp`, `arena`, `scenario`), and a line that
leaves an instance still carrying the instance's name writes no row, so a continent id is never named after a zone
or dungeon (decoder version 28; `party` and `raid` since 26).

An instance (a negative zone id) gets one row, named by the rule below; its `difficulty_id` is that of
`dungeon_runs` (decoder version 27).

**Instance names.** The first `Z` of a stay in an instance can still carry the zone outside, and a line after it can
carry a part of the instance (FORMAT.md, `Z`). An instance's name is the zone name most of its `Z` lines in the
session carry, counting only lines that were not the first of a stay; the first lines count only to break a tie or
when no other line named it, then the first name seen wins.

| Key | Type | |
| --- | --- | --- |
| `id` | int | the zone id as defined under Common keys |
| `name`, `subzone` | string or null | of the first `Z` line that had them |
| `instance_id` | int or null | |
| `instance_type` | string or null | |
| `difficulty_id` | int or null | |

### `recipes` (professions: `RQ`)

`session`, `recipe_spell_id`, `at` (ms of the line), `output_item_id`, `min_quantity`, `max_quantity`, `reagents`
(string or null: `itemID:count` joined by commas), `optional_slots`, `type` (int or null, the client's recipe type).
One row per recipe of the session, the last line read. A recipe is the same for every uploader: its fields are voted on
by the installs that read them and a field changes only when more voters hold another value (docs/DESIGN.md, Decoded
facts), and `seen_at` is the server time of the decode that last changed the row, not the line's `at`.

### `spells` (names group: `SI`, `SD`)

`session`, `spell_id`, `at` (ms of the newest line), `icon_id`, `cast_ms`, `min_range`, `max_range` (ints or null),
`costs` (string or null: `powerType:cost` joined by commas), `passive` (bool or null), `description` (string or null,
300 characters at most). `SI` fills the first seven keys and `SD` the last; a session with only one of them has nulls
for the other, and the app keeps the known value. One row per spell of the session; the stored spell follows the votes of
its fields as a recipe does. `SI` and `SD` do not write a
`names` row.

### `names` (names group)

`session`, `kind` (`npc`, `spell`, `item`, `quest`, `currency`, `skill`, `statistic`, `achievement`, `faction`,
`gossip`, `stat`, `flight`, `talenttab`, `object`), `id` (int), `name` (string). One row per distinct (kind, id) of the
session. A name becomes the shown one for an id when most installs agree on it (DESIGN.md): one vote per install
behind the session, within the install's daily budget. `object` names come from the
`ON` line and are voted like `npc` names, none for a decode again. An npcID met inside a dungeon run (`K`, `NS`, `LO`
or `LW` of kind `c`, `DM e`) that no `N` line of the session named gets the name of the generated dungeon catalog when
it lists the npc as a boss or rare, so a boss never reads `Creature <id>` before its first `N` line arrives
(decoder version 32). An `N` line's name wins.

### `items` (names group: `II`, `IT`, `IQ`)

`session`, `item_id`, `class_id`, `subclass_id`, `equip_loc`, `item_level`, `required_level`, `sell_price`,
`bind_type`, `stack`, `quality`, `tooltip`: null where the session had no such line.

### `pn` (social)

`session`, `pseudonym`, `name`: the name behind a `~` pseudonym of an old part, from its `pn` lines.

### `sessions`

One per decode, last. Keys in order:

| Key | Type | |
| --- | --- | --- |
| `session` | int | key |
| `start`, `end` | int | ms. `start` is the `S` line (the first line when there is none); `end` is the latest time of any line from `S` through `ES`, except `TP` and `DP`. Name lines count too |
| `has_start`, `ended` | bool | an `S` line exists; an `ES` line exists |
| `played_ms`, `played_s` | int | `end - start`; seconds rounded half up. This is OVERVIEW.md's played time before the reload credit, which needs the session before and is applied across sessions (`counter_*`, below) |
| `lines` | int | lines in all parts of the session, `pn` lines and addon lines included |
| `decoder_version` | int | `DECODER_VERSION` of the decoder that wrote the rows; bumped whenever the rows it writes change |
| `groups` | string[] | the group keys that had a part |
| `build`, `class`, `race`, `faction`, `addon_version` | string or null | `S` fields 1, 2, 3, 5, 6 |
| `level_start`, `level_end` | int or null | the level at `S`; the level after the last `L` |
| `xp`, `xp_max` | int or null | the experience bar, last seen (`S` or `X`) |
| `money_start`, `money_end` | int or null | copper at `S` (or the first `ST`); the balance after the last money line. `money_end` is null without an `economy` part |
| `kills`, `deaths` | int or null | counts of `K`, `D`. null without a `combat` part |
| `quests_done` | int or null | count of `Q 2`. null without a `quests` part |
| `copper_earned`, `copper_spent` | int or null | sums over `M` lines. null without an `economy` part |
| `xp_total` | int or null | sum of `X` amounts. null without an `xp` part |
| `zones` | int | distinct zone names seen |
| `dungeon_runs` | int or null | runs written in this session (before the joining rule above). null without a `combat` part |
| `tp_total_s`, `tp_level_s` | int or null | the last `TP` |
| `counter_start_ms`, `counter_end_ms` | int or null | the client's played counter at `start` and at `end`: the first `TP` read's total less the time from `start` to the read, and the last read's total plus the time from the read to `end`. null without a `TP` read. The client keeps counting through a reload, so the gap between two sessions' counters is played time that `played_ms` does not hold |
| `gr_preset` | int or null | `GR` preset, the first one in the session |
| `gr_hardcore` | bool or null | `GR` hardcore |
| `war_mode` | string | `on`, `off` or `unknown` from the first `PB` line (warModeActive) |
| `xp_off` | bool or null | the first `XD` line |
| `game_mode` | int or null | the first `GA` line |
| `mode_record` | int or null | `RU` record, the game mode record id the realm picker switches by; the first one in the session |
| `server_id` | int or null | `RU` server, the realm id inside the character's GUID; the first one in the session. The latest one of a character is its `home_realm_id`, which names its ruleset when Blizzard's profile has not (docs/DESIGN.md, Rulesets) |
| `sex`, `class_id`, `race_id` | int or null | the first `CD` line |
| `flags` | string[] | plausibility flags, below |

**Ruleset** of a session: the kind of its character (hardcore flag, then declared kind, Blizzard's profile, home realm), DESIGN.md
"Rulesets". The `rulesets` row of that kind is looked up or created. `gr_preset`, `gr_hardcore`, `war_mode`, `game_mode`
and `mode_record` stay in the session's `extra`; `xp_off` is the column `sessions.xp_off`.

**Plausibility flags.** A session with any flag is stored and its fact rows carry `counted = false`. A character with a
flagged session is `flagged`: it stays off the public leaderboards, the feat pages (tops, latest earners, holder counts,
shares, places), the class standings and the account crests, and a flagged session never votes on a shared name, item,
zone, recipe, spell or talent layout. Every margin is far above what the game allows. The decoder writes its flags in
`part/src/plausibility.rs`; `CheckSessionPlausibility` writes the four that need ingest context or other sessions.

| Flag | Raised when |
| --- | --- |
| `time_order` | a part has a line earlier than the one before it (a negative `dt`). The first line of a part has none before it: its `dt` counts from the session's start, and a line from just before the session began is not a step back |
| `session_over_24h` | `played_ms` is more than 24 hours |
| `xp_over_level` | the XP gained at one level is more than 1.5 times the XP that level needs (OVERVIEW.md table, levels 1 to 59), an `X` line has a negative amount, or XP is gained at or above the level cap (at most 60) more than 5 seconds after reaching it |
| `level_skip` | an `L` line raises the level by more than 1, lowers it or passes the level cap (at most 60), or the `S` line's level does |
| `levels_too_fast` | `played_ms` divided by the levels gained in the session is under 20 seconds, or when two or more levels are gained in one session `played_ms` is under the summed minimum time for the full levels after the first (15 s for levels 2 to 5, 30 s for 6 to 10, 90 s for 11 to 20, 180 s for 21 to 30, 300 s for 31 to 40, 450 s for 41 to 60). An `L` line that repeats the current level gains none |
| `ruleset_changed` | a later `GR`, `PB`, `XD`, `GA` or `RU` (record) line differs from the first one |
| `kills_rate` | more than 500 plus one kill (`K`) for every second played |
| `bosses_rate` | more than 20 plus one boss kill (`B`) for every 30 seconds played |
| `movement_impossible` | a `W` line has a mode other than `f`, `w`, `m`, `s` or `a`, a negative yard, second or jump count, more yards than its mode allows (`w` 12 yd/s plus 25, `s` 25 plus 30, `f` and `m` 35 plus 50, `a` 60 plus 100) or more jumps than 15 a second plus 100; the stretches add up to more than the session's seconds plus 120, more than 40 yards a second plus 500 or more than 10 jumps a second plus 200; a flight lasts over an hour, or there are more than 10 flights plus one for every 15 seconds |
| `casts_rate` | more than 200 plus 6 casts (`C`) for every second played, more than 100 plus 2 casts of one spell for every second, or cast or channel time (`C`, `CH`) above the session's length plus 60 seconds |
| `meter_impossible` | a damage, healing, damage taken or absorb total (`DM`) over 50 million or over 100,000 for every second of its fight plus 500,000, a session's total of one such meter over 50,000 a second plus 1 million, an interrupt or dispel total over 500 plus 5 for every second of its fight, the session's interrupts and dispels together over 500 plus 5 a second, or a top spell (`DS`) over 50 million |
| `death_impossible` | a recap hit (`DR`) with a negative amount, an amount or overkill over 5 million or an overkill below -1 (the client's "none"), or more than 50 deaths plus one for every 10 seconds played |
| `camp_time_impossible` | an aura of the campsite (`A 0`) ended with negative seconds, with more seconds than the session plus 120, or 120 seconds off the time between its lines |
| `money_impossible` | the opening balance or a balance (`S`, `ST`, `M`) is negative or over 10 million gold, or the session earned or spent over 5 million gold |
| `activity_rate` | more quests turned in than 100 plus one for every 5 seconds, abandoned than 100 plus one for every 2 seconds, emotes than 200 plus 3 a second, loot windows than 300 plus 2 a second, object gathers than 100 plus one for every 2 seconds, crafts than 200 plus 2 a second or creatures seen than 500 plus 2 a second; a creature level outside 1 to 100 (or -1); an item quality outside 0 to 7, an item level outside 0 to 1000 or a sell price over 100,000 gold |
| `played_time_impossible` | a `TP` read is negative or exceeds the time elapsed since 2019-08-25, has a level time more than 60 seconds above its total, a total more than 60 seconds below the read before it in the session, or one that gained more than the clock plus 300 seconds |
| `session_date_impossible` | (ingest) the session started before 2019-08-25 or more than one day ahead of when the server first decoded it |
| `distance_rate` | (ingest) the measured distance of the session is over 0.015 world widths for every second played plus 2.5 |
| `session_overlap` | (ingest) the session overlaps another session of the character by more than 60 seconds; both are flagged |
| `played_counter_jump` | (ingest) the played counter at the start of the session is more than the wall-clock gap since the session before it plus 300 seconds above that session's counter at its end, both sessions otherwise clean. A counter that falls is not flagged: a hardcore character made again under the same name starts at zero |

The ingest flags are written after every decode of the character (`sessions.flags`, `sessions.counted` and the fact rows
of a session that starts or stops counting), so they follow the character's other sessions and not the decoder version.

## Sales rows

```
scarlet-part sales --stdin [--out <file>] [<name>...]
```

Reads the stored parts of **one character** (the `--stdin` framing of `decode`), of the groups `loot`, `economy`,
`imports` and `names`, in any order, and writes the rows below, newline-delimited with `"t"` first. The `<name>`s are
every name the character is known by, its current one and its former ones (DESIGN.md, Renames). Parts of other groups
and lines the rule does not read are ignored; a part whose header names neither the first part's character nor one of
the `<name>`s is an error. Times are epoch milliseconds
(`session * 1000` plus the sum of the line's time and every time before it in the part). A line whose time is not within
400 days of the part's start is dropped, and its time still counts in that sum. The rule is `scarlet_part::sales` (DESIGN.md,
"Sales and holdings"); the output is a pure function of the parts given and does not depend on their order.

### `sale` (`I`, `AU`, `AV`, `IN`, `YS`, `YU`)

`item_id`, `units`, `copper`, `via`, `obtained_at`, `sold_at`. One row per credit, oldest `obtained_at` first, then
`sold_at`: `units` of the item, `copper` their share of the sale's net, `via` `auction` or `vendor`, when the units were
looted or crafted and when they sold. `item_id` is 0 when the sale named none. Units that were bought or of unknown
origin have no row; their money is in `sales_summary`.

### `holding` (`I`, `AU`, `AV`, `IN`, `YS`, `YU`)

`item_id`, `units`, `obtained_at`. One row per looted or crafted lot the character still owns or has posted, oldest
first.

### `sales_summary`

Exactly one, last. `total` (copper of every sale), `attributed` (the part credited to a lot), `unattributed`,
`auction_sales`, `vendor_sales` (counts), `unpaid_notices` (`AU s` notices that matched no invoice or import).
`total = attributed + unattributed` and `attributed` is the sum of the `sale` rows' `copper`.

### `vendor_price` (economy: `VS`)

`item_id`, `copper`, `at`. One row per item, by item id, over every `VS` line given: `copper` is the lowest price for
one unit (an entry's price divided by its stack and rounded up) and `at` the newest time of any entry kept for the item.
An entry whose `cost` is not empty, with a stack under 1 or with a price under 1 copper is skipped. `limit` is not read.

## Missing groups

A session with no part for a group (the player switched it off, or the session had no line of it) cannot be told from
a session where the thing did not happen, except by `groups` on the `sessions` row. The decoder therefore writes
nothing it cannot know: the `sessions` counters of a missing group are null, not 0; `play_spans.afk_ms` is null
without an `xp` part; no `dungeon_runs` row, no `boss_kills` row and no `money_changes` row of `src` `S` is written
without a `combat` or an `economy` part. A job that sums counters treats null as "not sent", never as 0.
Removing a group from the server nulls the same counters (`SessionRows::GROUP_COUNTERS`, `distance` for `movement`
included) and `play_spans.afk_ms` for `xp` (`FactTable::groupColumns`), so a removed group reads as one never sent.
The same holds for `camp_stays`: `afk_seconds` is null without `xp`, `crafts` without `professions`, and `map`, `x`, `y`,
`u`, `v` without `movement`. `camp_benefits.xp` is null without `xp`.
`gathers` and `gather_items` are written only with a `professions` part. `gathers.looted`, `source_id` and `again` are
null without `loot` and `in_combat` without `combat`, and `map`, `x`, `y`, `u`, `v` without `movement`
(`gather_items.map` too); a removed group nulls the same columns, and a removed `build` nulls `pole_item`.
Every `gather_items` row is read from loot lines, so a removed `loot` deletes those rows (`FactTable::alsoNeeds`).
`loot_opens.read` and `loot_drops.read` are null without a `combat` part, since the casts that name a gathering window
are `combat` lines; `loot_opens.map`, `x`, `y`, `u`, `v` are null without `movement`; `kills.loot_rule` and
`kills.group_size` are null without `loot`. A removed group nulls the same columns.
`peer_opens` and `peer_drops` are written with a `loot` part and deleted with it; `peer_opens.group_at` is null without
a `social` part and a removed `social` nulls it. `corpse_key` of `kills` is read from the combat part and of `loot_opens`
and `loot_drops` from the loot part, so a removed group deletes it with its rows and no group nulls it.
`group_spans` and `group_mates` are written only with a `social` part, and `kills.group_at` and `loot_opens.group_at` are
null without one; a removed `social` deletes the spans and the mates and nulls `group_at`, and nulls `class_file` of `group_loot` and
`loot_rolls`, which are written with a `loot` part and deleted with it. `group_spans.skinners` is null without a
`professions` part and a removed `professions` nulls it.
`spell_casts`, `meter_totals`, `meter_spells` and `class_tallies` are written only with a `combat` part: without one the
session has no `C`, `DM`, `DS` or `K` lines, and a removed `combat` deletes the rows it holds. `state_times` reads the
lines of three groups, and each kind is written with its group: `a`, `b`, `x`, `r`, `t` and `f` with `combat`, `m` and
`k` with `movement`, `p`, `h`, `w` and `o` with `build`. A removed group deletes the rows of its own kinds
(`StateKind`, `FactTable::kindsOf`) and a removed `combat` nulls `fight_ms` on the rows that stay, as does a session with
no `combat` part. `item_flows` is read from `I` and `DI` lines, so it is written with a `loot` part and
deleted with it; its `spell_id` is null without a `combat` part and a removed `combat` nulls it, so a removed group
reads as one never sent.
The sales rows are not session rows. They are stored per character as `character_sales` (`sale`: `item_id`, `units`,
`copper`, `via`, `obtained_at`, `sold_at`), `character_holdings` (`holding`: `item_id`, `units`, `obtained_at`) and
`character_sale_summaries` (`sales_summary` and `status`, `missing_groups`, `built_at`, `source_at`, `source_parts`, `source_digest`), and `vendor_price`
is folded into `vendor_prices(item_id, copper, seen_at)`. A character with no `loot`, no `economy` or no `names` part has no
sale or holding rows and `status` `blocked`; one with no `imports` part has rows built from what it has, and
`missing_groups` lists the four groups it has no part of.

## Counting rules

The decoder follows docs/OVERVIEW.md of the Scarlet repo. Level and zone splits: time, XP, kills, deaths and quests
go to the level and zone current when they happen (`level` and `zone_id` on the row; the zone's time is the sum of
`play_spans` by `zone` name). A line before the session's `S` line is not counted, except that the signal lines `GR`, `PB`, `XD`, `GA`, `RU`, `CD`, `GP`
and `LM` and the name lines are read from the login lines that precede `S`, so the ruleset is known. Nothing after
`ES` is read. Lines the builder holds back after the last `ES` are not in any part.

### Ties

The parts keep each group's lines in recorded order but not the order between groups. Lines in the same millisecond
are merged by group (core first, then the order of `groups.tsv`) with `ES` last. This is exact for live lines, which
are recorded to 10 ms, and for ties inside one group. It can put a line one position off when a core line and a line
of another group share a millisecond. Measured against the companion's overview on the three real characters
(MEASUREMENTS.md): every per-session total matches; the only differences are in the per-level split, where a quest
turn-in and a level-up in the same second land on the other side of the level boundary in a few sessions.
