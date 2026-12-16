# Scarlet web app and API: design

Scarlet records what a WoW Forever character does. The addon writes the lines, the desktop app keeps them on the
player's PC. This repo is the part that is shared: an API the app uploads to, a database that rolls the uploads up, and
a web app that shows the results.

This file is the design. Build nothing that contradicts it; change it first. Numbers marked *measured* come from
[MEASUREMENTS.md](MEASUREMENTS.md). The line format is Scarlet's
[FORMAT.md](https://github.com/Medalink/scarlet/blob/main/docs/FORMAT.md) and
[ADDONS.md](https://github.com/Medalink/scarlet/blob/main/docs/ADDONS.md).

## Decisions

| Question | Decision | Why |
| --- | --- | --- |
| Stack | Laravel 13 on PHP 8.5, Livewire 4 + Blade + Alpine, PostgreSQL 18 + TimescaleDB, Redis, Horizon | The owner's house stack. One app serves the API and the pages |
| Upload unit | A *part*: one session of one character, one sharing group | A session never changes once it ends, so its parts are immutable and a hash names them for good |
| Identity of a part | SHA-256 of its text | Nothing is sent or stored twice, whatever PC or reinstall it comes from |
| Filtering | In the app, before hashing | The hash covers exactly what is shared. A group that is off is never built, so the server cannot see it |
| Wire compression | One zstd frame per request over many parts | Parts are small; compressing them together keeps the ratio of a whole file. *Measured:* a 125-hour history (148 sessions) is one request of 1.2 MB, a typical new session 2.8 KB, about 10 KB per hour played; stored alone the same parts take 25 percent more |
| Decoding | A small Rust tool, `scarlet-part`, that the queue job runs | Stock PHP has no zstd. The same crate builds the parts in the app, so the format lives in one place. *Measured:* the bare line-parsing loop takes 62 ms in PHP and 30 ms in Rust on 258,000 lines; the full decode of a 125-hour history takes 121 ms in Rust |
| Upload credential | An Ed25519 key per install, every request signed | No password, no secret on the wire, and the server stores only public keys |
| Accounts | Sign in with Battle.net. The account owns installs and characters | Private views and control from the browser. Battle.net is also what proves a character (Claims with Battle.net), so it is the one sign-in; Google was removed on 2026-12-02. The subject id and the BattleTag are stored |
| Who owns a character | The first install to upload a name, unless a player claimed it with Battle.net, whose profile API lists the account's WoW Forever characters | An upload proves nothing; Battle.net does. A claim keeps what Battle.net answers: the BattleTag and each character's entry |
| Linking the app | The app shows a code and opens the browser; the player confirms while signed in | No local listener, no token handed to the app, works from another device |
| Other players' names | Stored and shown as the game gives them, on public pages too. Chat keeps counts only | The names are in the game for everyone beside them. A link to a player's own page still follows that character's public switch |
| Other addons' counts | Each additive statement another addon makes is an addon claim, decoded into its own table and reconciled per character and kind against Scarlet's own rows | History from before Scarlet and from moments it missed joins the totals, and nothing is counted twice (Addon counts) |
| Repo | One Laravel app in this repo is the website and the API. The static pages keep serving from the `gh-pages` branch until the public deploy | Sign-in, search and private views need a server, and the owner wants the API to be part of the web |

## Words

- **Install**: one copy of the Scarlet app on one PC, with its own key.
- **Account**: a signed-in person. Owns installs and the characters they upload.
- **Character**: `Name-Surname`. WoW Forever has no realms. Pages show the first name and surname apart, `Name Surname`
  (`Format::characterName`); URLs, the API and the database keep `Name-Surname`. Search finds a character by either.
- **Session**: from an `S` line to its `ES` (login or reload to logout or reload). Keyed by its start in epoch seconds.
  A row of `sessions` is a *piece*.
- **Run**: what the app shows as one session: the pieces of one character where each starts at most 300 seconds after
  the latest end so far (`end_at`). The app compares milliseconds and the site whole seconds, so a gap within a second
  of 300 can fall on either side. Played time adds the pieces up, so pieces that overlap count their shared time twice
  where the app counts it once. A run never spans characters and is read over the
  character's whole history, at request time, by `App\Support\Recap\Runs`; nothing about it is stored. Its address is
  the start of its first piece. The recap, the session page, the session list and the session API show runs: played
  time, kills, deaths, quests, xp, copper and distance are the pieces' added up, the levels run from the first piece's
  start level to the highest end level, class and ruleset are the first piece's, the end is the latest end, and
  `runs` counts `dungeon_runs` rows that do not continue the run before. `/c/{name}/sessions/{start}` answers 200 for
  a run's first piece, 302 to it for any other piece of the run and 404 for a number that is no piece; the API show of
  an inner piece answers 200 with the run, under the run's own `start` and `links.page`. The earlier and later links
  are the previous and next run with at least 60 seconds played. The history table and the character API's `sessions`
  key stay per piece, and `own` still compares with earlier pieces of 10 minutes or more.
- **Account run**: what the app's Sessions view shows as one session: the pieces of any of the account's own
  characters, where each starts at most 300 seconds after the latest end so far over all of them (Session bands).
  A character's own run is always inside one account run; the reverse does not hold. `App\Support\Recap\AccountRuns`
  numbers the pieces of a list of character ids in one query, read at request time; nothing about it is stored.
- **Sharing group**: a set of line codes a player can stop sharing. Every code is in exactly one group
  ([groups.tsv](groups.tsv)).
- **Part**: the lines of one group in one session.
- **Ruleset**: how a character plays, read at the start of each session (see Rulesets).
- **Origin**: where a number comes from: `scarlet` (its own lines), `backport` (the one-time Warchive import of
  2026-11, sessions with no build), or an addon key (`fl`, `ff`, `mc`, ...).
- **Addon claim**: one additive statement another addon makes, from a `YC` line (Addon counts). Not to be confused
  with `part_claims`, which records the installs that listed a part.
- **Store**: tells two histories of one addon apart, and is only a value the addon never rewrites while it keeps its
  records (Mastercraft's `life.since`). Session claims have none: a session is its character and its end.

## Dates

Every date a person reads follows one contract (owner, 2026-11-27: "Can we make dates across all surfaces more human?",
then "use American"). American order, the year only when it is not the current year, a 12-hour clock, and times in the
reader's time zone.

- **A moment** (when one thing happened: last seen, uploaded, a session, a scan, a rank change) reads `just now`,
  `N seconds ago`, `N minutes ago`, `N hours ago`, `yesterday`, `N days ago` up to six days, then `Nov 22`
  (`Nov 22 2025` in another year). A future moment reads `in 2 hours`, then the date.
- **A calendar day** (a record's day, a chart axis, a range, a UTC bucket) never goes relative: `Nov 22`, `Sat Nov 22`,
  `Nov 22 to Nov 28`, `Nov 22 8:19 PM`. A day key (`2026-11-22`) is that day in every time zone.
- `App\View\Dates` writes every date. `moment()`, `day()`, `weekday()`, `clock()`, `dayTime()` and `range()`
  return a `<time datetime data-when>` holding the ISO value, the short UTC form as its no-script text and the exact UTC
  value as its title. `text()` writes the same forms as plain UTC text for chart axes, readouts, descriptions and
  attributes, `join()` and `implode()` put dates into a line of text, and `hour()` and `hourMark()` write an hour of
  the day. Public pages are cached per URL, so the server never writes a relative date.
- `resources/js/local-time.js` rewrites every `time[data-when]` in the reader's time zone, sets the exact local value
  (`Sat Nov 22 2025 8:19:47 PM`) as its title, and refreshes moments from one timer: every second while a moment under a
  minute old is on the page, every 30 seconds otherwise, and when the tab shows again. `play.js` and `sc/strip.js`
  take their day and clock text from the same module.
- API fields, stored values, day keys and filenames keep their ISO or epoch form. Only text a person reads changes.
- Admin day buckets are UTC days and say so; every other time on the page is the reader's.

## Sharing groups

`docs/groups.tsv` is the one source: `key`, `label`, `codes`. `scarlet-part check-groups <FORMAT.md>` fails when a code
is in no group or in two, and the app, the decoder and the settings page all read the same table.

| Key | Label | What it holds |
| --- | --- | --- |
| `core` | Character and sessions | Sessions, levels, the zones you enter, the experience preset, war mode, time played. Always sent while uploading is on: every chart needs the session, the level and the zone |
| `xp` | Experience and levelling | Experience gains and their sources, rested state, AFK, camps |
| `quests` | Quests | Accepts, turn-ins, objectives, rewards, gossip choices, scenarios |
| `combat` | Combat, kills and deaths | Kills, deaths and their recap, fights, bosses, casts, auras, damage totals |
| `combatlog` | Combat log fights | Every fight the game's combat log holds, read by the app: each player in it with their gear, talents and stats, damage, healing, absorbs and damage taken by spell, creatures fought, interrupts and dispels, deaths and aura uptime |
| `pvp` | PvP and duels | Honor, player kills, battlegrounds, duels |
| `movement` | Movement and map paths | Path points, distance, flights, mounts, teleports, waypoints |
| `world` | Creatures and places seen | Creatures and objects you met and the map cell you stood in, NPC windows, vignettes |
| `loot` | Loot, items and drop rates | What you looted and from what, the loot rule, rolls, bag changes |
| `economy` | Gold, vendors, auctions, mail and trade | Money, vendors, the auction house, mail, trades, the bank, currencies |
| `professions` | Professions and crafting | Skills, crafts, recipes, orders |
| `build` | Character build and gear | Stats, gear, talents, spells, action bars, pets |
| `social` | Social and the players you meet | Groups, guild, friends, players seen, chat counts |
| `collections` | Collections, achievements, Legacy and reputation | Legacy Challenges and points, mounts, pets, reputation, statistics |
| `client` | Game client and addons loaded | Client checks, addon list, UI errors, screenshots, pinned moments and their notes, loading screens, client performance, display and input setup, input counts |
| `addons` | Other addons | The whole addon stream of ADDONS.md, every integration |
| `imports` | Imported history from other addons | Gold balances, sales, purchases, returned auctions and other income and expense read from other addons' saved variables; owner-only, never in a board |
| `fishing` | The Fishing Log | Records, journal, fishing sessions, bounties and the spot leaderboards the companion read from The Fishing Log's saved variables, other anglers by name |
| `counts` | Counts from other addons | Casts and catches, kills, runs and other totals other addons counted, added to Scarlet's own without counting anything twice (Addon counts). Includes The Fishing Log's and ForeverFishing's session totals; turning off `fishing` does not remove them |
| `errors` | Scarlet errors | The errors Scarlet's own code hit: the file and line, the error text and the Scarlet frames it ran through, never a local value. Only the site's admin sees them (Scarlet errors) |
| `names` | Names and item facts | Not a switch. A name line (`N`, `SN`, `IN`, `II` and the like) is sent only in a session where a sent line uses that id |

Rules:

1. Uploading is off by default. Turning it on turns every group on. Each group except `core` has its own switch.
2. An off group is never built into a part, so it never leaves the PC. Recording and the local app are not affected.
3. Turning a group off asks one question: keep what the server already holds for it, or remove it. Removal is one
   request and is final.
4. "Delete everything I uploaded" removes every part, every decoded row and the characters themselves.
5. Turning a group back on sends its parts from the local history. Nothing else is re-sent, because the other parts'
   hashes did not change.

### Other players' names

Lines in many groups name another player (`LT`, `DP`, `PK`, `TR`, `ML`, `QA` and others). They reach the server as
the game and the addon wrote them: the app builds parts from the lines as they are and replaces no name. Guild
names of other players travel the same way. Chat does not change: `CT`, `WD` and `EM` carry counts only, with no
text and no names. Pages show a name to every viewer, signed in or not. A page links to `/c/{name}` only when that
character is public, so the character's own switch still decides who can open its page.

A group's switch still decides whether a line leaves the PC (Sharing groups, rule 2): a name is sent with the group
its line belongs to. `GM` and `GL m` (the players a character was grouped with) are stored in `group_mates` as the
upload carries them, and the Sessions page and `/account/together` read them for the account's own characters as
before. With `social` removed, the rows are deleted with the rest of the group.

**Parts built before this change.** Those parts hold `~` pseudonyms (`~` and 10 base32 characters), and the social
and fishing parts carry `pn` lines (`<dt>\tpn\t<pseudonym>\t<Name-Surname>`) that explain them. The decoder keeps
reading both, and `pn` rows still go to `pseudonyms` (primary key `character_id`, `pseudonym`; indexed by `pseudonym`
too). `ResolvePlayerName` turns a pseudonym into its name for every viewer, owner or not, public or not: with a
character, from that character's own upload; without one (the aggregates), from the newest upload that explained it.
A pseudonym that no `pn` row explains reads "a player" until the uploader's app rebuilds its history. The rebuilt
parts hold real names, so they get new ids. The next manifest no longer lists the old ids, so the server drops that
install's claim on them and deletes a part when no install claims it (Upload protocol, step 2). The session decodes
again from the parts it holds and replaces its rows (Parts), so nothing is counted twice. A character uploaded from a
second install keeps that install's old parts, and their pseudonyms resolve as above, until that install rebuilds
too. No decoder version changes: names are read at display time, not stored resolved.

## Parts

```
scarlet-part\t1\t<Name-Surname>\t<session start, epoch s>\t<group key>
<dt>\t<code>\t<field>\t<field>...
```

- UTF-8, `\n` line ends, fields as in FORMAT.md. `dt` is milliseconds since the previous line of this part, counted
  from the session start for the first line. Lines of one part keep their recorded order.
- The addon stream's part uses group `addons` and lines `<dt>\t<key>\t<code>\t<fields>`.
- A session with no line in a group has no part for it. A `social` part that has only `pn` lines exists.
- The part's id is the SHA-256 of this text, 32 bytes, written as lower-case hex.
- How lines become sessions: all payload lines of a character are put in time order (a stable sort, ties keep the
  recorded order). A session runs from an `S` line to its `ES`, or to the line before the next `S`. Lines between an
  `ES` and the next `S` are that login's own first lines (durability, pet, client checks) and join the next session;
  lines after the last `ES` are held back and join the next session that starts, so a closed session never changes (the
  builder counts them in `Stats.held_back`); lines of a character with no `S` at all form one session keyed by the first
  line's time, which never closes.
  The key is the `S` time in epoch seconds, raised by one second until it is unique for the character. `dt` can be
  negative when a recorded line is earlier than the one before it.
- A line whose code is in no group is never sent. The `names` group needs no switch: a name line (`name-refs.tsv`,
  rows with shape `def`) goes into the session's `names` part when a line of a group that is on references its id
  (rows of every other shape say which field holds which kind of id). A part built before names were sent as written starts with `pn` lines, `dt` 0.
- Parts are listed in order of session, then group (the order of `groups.tsv`). Nothing depends on hash order.
- A session still open when the app exports is not uploaded until a later session of that character exists or its
  `ES` line is present. A part therefore never changes. If a recovered chunk later adds lines to an old session, its
  parts get new ids and replace the old ones in the next sync.

The companion builds parts from its payloads (`out/<Name-Surname>/payloads/*.scl` and `addons/payloads/*.scl`), which
stay as they are. `scarlet-part` is a Rust crate in this repo (`part/`). The companion depends on it by git revision;
the server runs its binary.

### Imported history

The `imports` group carries gold balances, sales, purchases, returned auctions and other income and expense that the companion read from
other addons' saved variables (Scarlet's FORMAT.md, "Imported history"). They are a third kind of record beside lifetime
and observed numbers and stay apart from both:

- One part per UTC day, whose session key is that day's start in epoch seconds. `DecodeSession` sends these parts to
  `scarlet-part decode --imports` and `StoreImportedRecords` replaces the day's rows in `imported_records`; the session
  decoder skips the group, so no session, fact row, rollup or board ever sees them.
- A line is `YG` (kind `gold`; `source` is `TSM` or `Mastercraft`), `YS` (`sale`), `YB` (`buy`), `YM` (`other`) or `YU`.
  `YU` is an auction that came back: kind `e` becomes `expired` and `x` becomes `cancel`, with `item_id`, `quantity` = the
  line's count, `copper` 0 and the stack size in `via`. A `YU` of any other kind is skipped. The decoder fails a day on
  a code it does not know, so a decoder that reads a new code ships before any app writes it.
- `imported_records` has no public reader. `ShowImportedHistory` feeds the signed-in owner's character page and the
  account page, both labelled with the source. Both show the returned auctions (expired and cancelled) as a count, with the items in all.
  Removing the group or the character deletes its rows.

### Sales and holdings

For each character the site works out what was sold at auction, what was sold to vendors and what is still held, by
the rule the desktop app uses. The rule is one piece of code, `scarlet_part::sales` (`part/src/sales.rs`). The website
runs it through `scarlet-part sales`, and the app runs the same code from the same crate, so the two never differ. It is
not written twice, in PHP or anywhere else.

- **What the rule reads.** Only these lines: `I` (items that entered or left the bags, with where), `AU` (kinds `s`
  sold, `e` expired, `x` cancelled and `y` bought), `AV` (seller invoices, which hold the money of an auction sale), `IN`
  (item names), `YS` (imported sales) and `YU` (imported returned auctions). Each item has a first-in first-out queue of
  lots the character owns and one of lots it has posted. A lot is looted (`I` where `l`), crafted (`c`), bought from a
  vendor (`v`) or of unknown origin. A sale takes units from the posted queue first and then the owned one, and credits
  each unit's share of the net to the time its lot was obtained. Only looted and crafted units are credited; units
  bought or of unknown origin count in the totals as unattributed. Units still in a queue that were looted or crafted are
  the holdings. An `AU s` notice has no money, so it pairs with the seller invoice that holds it (same item, same count,
  the invoice read up to 30 days after the notice, 60 seconds of clock slack) or with an imported sale within 48 hours;
  a notice that pairs with neither is counted in `unpaid_notices` and sells with no money.
- **The whole history, in time order.** The result depends on everything the character has ever done, since a sale
  takes the oldest unit first and an invoice can arrive weeks after its notice. A rebuild therefore reads all of the
  character’s parts of the four groups below, never one session. A rename never rewrites the stored parts, so the
  parts of a renamed character name its former name in their headers as well; the rebuild passes the names the
  character is known by (its current name and its former ones, Renames) and a part whose header names one of them
  counts as the character’s. The binary turns each part's times into absolute
  milliseconds by adding every line's time to the one before it, as the writer stored it, and drops a line whose time is
  not within 400 days of its part's start without losing its place in that sum, so the lines after it keep their times.
  It collects every line and sorts them by time, then by group, then by session, then by position in its part, before the rule runs, so the result does not depend on the order the parts were read in. Two lines of
  different groups at the same millisecond keep a fixed order, not the order the recorder wrote them in; the rule ranks
  returns and purchases before items and items before sales at one time, so this changes nothing but ties of equal rank.
- **Groups it needs.** `loot` (`I`), `economy` (`AU`, `AV`) and `names` (`IN`) are required: a character that lacks
  any of them is `blocked`, has no rows, and its summary says which are missing. Without `names`, an item name in an
  `AV` invoice and an `AU s` notice's item cannot be matched, so no notice pairs and the auction money cannot be tied
  to an item; the site shows no figure from such a build rather than one with the auction money missing. `imports`
  (`YS`, `YU`) is not required: without it the sales and returned auctions that the companion read from other addons
  are not seen, and the rule runs on what it has. The summary names every one of the four groups the character has no
  part of, and a group counts as shared when the character has a stored part of it. `missing_groups` lists the missing
  groups, required or not, and `status` is `blocked` when a required one is among them.
- **Tables.** Three plain tables, one set of rows per character, with foreign keys to `characters` that delete them
  with it. `character_sales` has one row per credit: the item (0 when the sale named none), units, copper, `via`
  (`auction` or `vendor`), when the units were obtained and when they sold. `character_holdings` has one row per
  unsold lot: item, units and when obtained. `character_sale_summaries` has one row per character: the totals
  (`total`, `attributed`, `unattributed`, `auction_sales`, `vendor_sales`, `unpaid_notices`), `status` (`built` or
  `blocked`), the missing groups, when the rows were built, and the time of the newest part, the number of parts and
  the digest of their ids they were built from (`source_at`, `source_parts`, `source_digest`: the XOR of the first 8
  bytes of each id, which is the hash of the part's text; part times have a precision of one second, so other parts can
  share the newest time and the number). The
  rule carries no looted or crafted flag on a credit, so the rows do not say which it was. None of these tables is a
  hypertable, and none belongs to a session. A rebuild writes its rows first to two staging tables,
  `character_sales_staging` and `character_holdings_staging`, which have the columns of the two tables above plus the
  build that wrote them (a uuid) and when; they go with their character and with the rows above when a group or the
  character is removed. A build deletes its own staged rows when it ends however it ends, and every tick of
  `sales:rebuild` deletes the staged rows an hour old of every character, which a build that died left, so they go
  even when the character is never built again. Then one short transaction takes the character's row
  lock (the one a group removal and a decode take), checks that the parts are still the ones the build read, deletes the
  character's rows, copies the staged rows in with one statement per table and writes the summary. The lock is held for
  that copy and not for the binary or the inserts of staged rows. A reader sees the old rows or the new ones, never a
  mix, because the swap is one transaction. A character deleted or a group removed while a build stages leaves nothing:
  a deleted character takes its staged rows with it by the foreign key, a removal deletes them with the sales rows, and
  a build whose parts changed copies nothing and queues itself again. A build also counts the parts it streams to the
  binary: when that is not the number it counted at its start, a part came or went while it read, even one that came
  and went again before the swap, so it keeps no vendor price, copies nothing and queues itself again.
- **When they are rebuilt.** `RebuildCharacterSales` is a bounded job, unique per character while queued and safe to run
  twice. It is queued after a session of the character is decoded, after `StoreImportedRecords` stores records, and when
  a sharing group of the four is turned off or deleted. In that last case the rows are deleted at once, before the job
  is queued, since a rebuild may wait behind others and the removed group's data must not stay. A rebuild does nothing
  when the summary's `source_at`, `source_parts` and `source_digest` are the newest part's time, the number and the
  digest of the character's parts of the four groups, and it writes nothing when those changed while it ran: it queues
  itself again instead. A summary built before the digest existed has none and is built again once. A rebuild
  also follows the parts a link of two characters moves to the survivor, since a link decodes the moved sessions again.
  `sales:rebuild` queues the characters that have no summary or whose `source_at`, `source_parts` or `source_digest`
  differ from their parts of the four groups, a few at a time, on the backfill queue, whether or not that queue holds other jobs.
  A tick looks at the next `scarlet.sales.scan_limit` characters by id after a cursor and aggregates only their parts, so
  its cost does not grow with the whole table (measured at 2,000 characters and 500,000 parts: 270 ms when it
  aggregated every character, which is why it is bounded); the cursor stops at the last character queued when the
  queue limit was reached, and otherwise at the last character looked at, and wraps to the start after the last
  character, so every character is reached once a pass. A character whose parts changed waits at most one pass for
  this scan; the upload that changed them queues its own rebuild. It runs
  every ten minutes, ahead of the outdated redecode on the same tick, which waits for an empty backfill queue and so
  must not be what the scan waits for.
- **Memory.** The rebuild streams the character's parts to the binary one at a time, oldest first, and holds no more
  than a chunk of them. The binary holds the character's lines of the four groups, each as a 32-byte entry and its
  fields in one shared buffer with no allocation of its own, about 170 bytes a line, and writes its rows to the work
  file as it makes them, after the rule's totals are checked. A character of 1.5 million lines peaked at 252 MB, where
  one allocation per field took 744 MB. The rows it writes go to a work
  file and are read back a row at a time into the staging tables in chunks, so the job holds no more than a chunk of
  rows either.
- **Vendor asking prices.** `VS` lines (`itemID:price:stack:limit:cost`) give what a vendor asked. The binary writes
  one row per item: the lowest copper for a single unit (the price divided by the stack and rounded up) and when it
  was last seen. An entry
  whose `cost` names currency or items is skipped, since its gold price is not the price. A limited stock (`limit`) does
  not change the price and is not read. An entry with a stack under 1 or a price under 1 copper is skipped.
  `vendor_prices(item_id, copper, seen_at)` keeps the lowest unit price seen for each item by any character and the
  newest time any entry for the item was seen. It is reference data like `items`: it names no character or account, a
  character's deletion leaves it, and it is read by the reagent cost of Your professions, through `ReagentValues`.
- **The app.** The desktop app calls the same `scarlet_part::sales` code over the same lines, so its figures and the
  website's agree because the code is the same.

### Imported market prices

Beside the prices our own players saw (`auction_prices`), the site imports each Forever auction house's prices from
AHledger's public API (`https://api.ahledger.com`), whose scans come from the players running its addon. Its terms ask
for a credit link wherever the figures show (owner, 2026-11-23, chose to show it), and a licence once the site makes
money from them. AHledger asks to be cited by that spelling, with a link to the page the figure came from and the
market and scan time beside each price.

- `prices:pull` runs every 15 minutes on one server. It reads `GET /v1/markets` into `markets` (source `ahledger`),
  marking `pulled` the Forever markets of the regions in `scarlet.ahledger.regions` (US) and clearing it on any market the
  list no longer names, then asks for each pulled market's price table (`GET /v1/pricetable/{market}`) with the ETag it
  stored, whether or not readers use that market this hour: it is the fallback of a cell Blizzard's prices serve. An
  unchanged table answers 304. One request at a time, a second apart, each waiting at most 10 seconds for an answer.
  The market list is tried up to eight times, 3 seconds apart, when the host is unreachable or answers 429 or a server
  error; a list that still cannot be read is logged with its status or error and the command fails. A market whose
  table cannot be reached is marked refused and the run goes on to the next market; a 429 or a server error ends the
  run and the next run tries again. That is at most sixteen requests every 15 minutes against a limit of 300 a minute.
- A table is read only whole: a header of another version or market, a malformed row or a row count that does not
  match the header stores nothing and sets the market's `status` to `unreadable`. A readable table's rows and the
  market's scan time are written in one transaction.
- `market_price_days` (hypertable on `day`) holds one row per market, item and UTC day. Each newer scan of the day
  replaces the row's latest figures (`min_buyout`, `median`, 7 and 30 day medians, `quantity`, `scanned_at` and
  `sold_x10`, the estimated units sold a day times ten, null until AHledger has enough hours of a market's scans; the
  7 and 30 day medians are null for an item first listed in the latest scan) and
  keeps `low`, the lowest minimum buyout of the day. Single scans are not kept, since the table already carries the 7
  and 30 day medians. About 6,800 items a market, so 8 US markets add about 20 million rows a year. Blizzard's markets
  add rows of the same shape, estimated at up to the same again once every US cell is mapped (HOSTING, Auction prices).
- A market is a ruleset (`normal`, `pvp`, `rp`, `rppvp`), a faction and a region. Hardcore has no market. A market cell
  is one ruleset, faction and region, and has at most two markets: AHledger's (`forever.{ruleset}.{faction}.{region}`)
  and Blizzard's (`bnet.{ruleset}.{faction}.{region}`, Battle.net game data, Auctions). `pulled` says its importer
  fetches it; `enabled` says readers use it. A partial unique index, `markets_one_active_per_cell`, lets one market of a
  cell be enabled, so no value ever mixes the two sources. `ChooseActiveMarkets` sets `enabled` once at the end of each
  importer run (`SettleMarkets`): Blizzard's market when it is pulled, was scanned within `fresh_hours` (3; one that is already read
  stays until `stale_hours`, 6) and has rows on `warm_days` (7) of the last `warm_window` (8) UTC days, today included;
  else AHledger's when it is pulled; else none. Both switches happen in one transaction for the cell. A new Blizzard
  market therefore changes no page until it has 7 days of rows. When AHledger's market list moves an enabled market to
  a cell where another market is enabled, the import turns the moved market off first and the settle step at the end of
  the run chooses the cell's market again.
- Every reader of today's prices reads `enabled` markets. A reader of past days keeps a cell's history across a switch:
  for each cell and UTC day it takes the enabled market's rows when that market has the day, else the cell's AHledger
  market's, pulled or not (`App\Support\MarketHistory`, the one place that holds the rule). AHledger's market has every
  day it has rows for; a Blizzard market has the days of `bnet_market_days`, one row for each day a scan was stored. A
  day is one source's rows for a cell, so no price mixes the two sources, and the record start (`MarketRecordStart`),
  the first price of an item (`FirstMarketDays`), the day values (`ItemDayValues`), an item's 30 day series
  (`ItemMarketDays`) and the crafting trend (`CraftingMatrix`) do not move when a cell switches. Units sold a day (`sold_x10`) are AHledger's alone, so the readers
  that show or weigh them (the install market table's `sold_x10`, `MarketVolumes` for crafting volume and the farming
  caps) read AHledger's pulled markets, and a Blizzard row shows "–" for them.
- `ItemMarketPrices` reads each enabled market's newest row of an item from the last 7 days. The item page shows them
  under "Auction house prices", after our own players' "Auction price", one row per house with its median, lowest
  buyout, quantity on sale, units sold a day and scan time. An AHledger row's house links to AHledger's page of the
  item on it; a Blizzard row has no link. The note under the rows credits AHledger when an AHledger row is shown and
  names Blizzard's own auction houses when a Blizzard row is. `/public/items/{id}` returns them as `market_prices`, each
  with its `source` (`ahledger` or `battlenet`).
- Credits follow the sources used. Every answer that prices items carries `credit` (AHledger's name and link, `null`
  when no AHledger market is read) and `credits` (every source used, AHledger first: `AHledger`, `Blizzard`), and every
  page's credit line names the same sources, linking AHledger as its terms ask and Blizzard as plain text. An answer that
  prices past days (the earnings "At the time" basis, the crafting trend) also names AHledger once any AHledger market
  has been scanned, since a switched cell takes its older days from it. Before any market is enabled AHledger stands as
  the source.
- `PriceLootTable` values every drop table that `SourceDrops` builds for a page: a creature's drops and skins, an
  object's openings (chests, veins, herbs) and a container item's contents (clams, lockboxes). An item's market value is
  the median over the enabled markets of each one's newest 7 day median from the last 7 days; the 7 day median keeps
  one odd listing on a thin market out. The value is the vendor price instead when that is higher, when the item is
  poor or when it binds on pickup; a quest item has no value. The table's worth a corpse, skin or opening is the sum of
  each item's quantity times its value over the table's windows, the same windows its rates use, and is shown only
  from 10 windows, where the rates are stated. Coin is not counted. Each table gets a Value column and a note under it
  with the worth, the newest scan used and the credit of the sources used. A creature page shows the worth a corpse, and an object page
  the worth an opening, as the last figure under the page head. On both, the drop table spans the full width so its
  columns fit; the map sits under it, beside the deaths chart on a creature page. The creature API returns `drop_value` and
  `skinning.value`, the object API `drop_table.value`.

### The market table

`GET /installs/me/market` (docs/API.md) gives the app the whole market in one compact answer, for `ScarletData/Market.lua`
(scarlet docs/OVERVIEW.md, Market.lua and World.lua). `ShowInstallMarket` builds it from the rules the site already has and
adds none: an item's `market_copper` is the value `ItemValues` gives when its `from` is `market` (the median over the
enabled markets of each one's newest 7 day median of the last 7 days, never under the vendor price), and `0` otherwise;
`vendor_sell_copper` is `items.sell_price`; `vendor_buy_copper` is the lowest `vendor_prices` ask. `sold_x10` is the
estimated units sold a day times ten that AHledger gives, summed over the enabled markets' newest row of the last 7 days
that have one (the rows `ItemMarketPrices` shows one by one) and are AHledger's, whichever source prices the cell, and
`null` when no market has a figure: unknown is never written as 0. The list holds every item with a market value, a vendor price, a vendor ask or a sold figure above 0.
`recipes` holds every row of `recipes` with an `output_item_id`, its smallest made quantity (1 when null) and its
`recipe_reagents`.

The answer is built once for each importer run: `SettleMarkets` ends `prices:pull` and the hour's Blizzard cells (one
unique `SettleBattlenetAuctions` job queued after the cells, not one build for each cell), chooses the active markets
once, and builds (`BuildInstallMarket`) when the enabled markets or their scan times differ from those of the last
build (`MarketScans`, kept under `BuildInstallMarket::BUILT`), which covers a market that flipped and an enabled market
that stored a scan. It builds under the lock a request builds under (`BuildInstallMarket::LOCK`) and keeps the answer,
gzipped (`PackedAnswer`), under one key for a day, in place of the one before. A request only reads it. With none kept
(the first read after a deploy, or after it expired) one request builds it under the same lock and the others wait for it. The `ETag` is the hash of the body and an `If-None-Match` that matches answers `304`; the match is the
weak one, so the `W/"…"` tag a compressing proxy sends back matches too, and so does a list of tags. The answer carries `credit` and `credits` as in item-values.

### Market Atlas

Two public pages put the market to work: where to farm and what to craft. Both add no price rule. An item's worth is
`ItemValues` (Imported market prices), a reagent's cost is `ReagentValues` (the lower of its value and the vendor's ask),
and both pages show the credit of the sources used and the newest scan used, as every priced figure does.

**Farming, `/market/farming`.** A rank of places to farm by the gold an hour players' own loot made, over the last 30 UTC
days, read straight from the fact rows (`loot_opens`, `loot_drops`) by `FarmingBoard` and kept for 10 minutes for each
filter. The rollups cannot give it: they carry no time, no ruleset and no character level.

- **Unit.** A window is one character's first read of one corpse or object (`first_read is not false`, counted, the
  source known) whose loot rule is not personal loot and whose group size is 0 or 1. A herb or ore read keeps its later
  strikes too (`again`, docs/ROWS.md: a second strike on one vein reads as `first_read` false), since each strike is time
  spent and loot made. Group windows are left out: a group
  corpse has one first read while every member spent the time, so a rate over them would only measure who looted. The
  reads are `loot`, `skin`, `herb`, `ore` and, for fishing, `fish`; `bag` and `other` are not farmed.
- **Time.** A window is credited the seconds since the same character's previous window of the same session, at most 120.
  The first window of a session is credited 0. Seconds add up per source; a row's hours are those seconds over 3600.
  The cap keeps a break from counting as farming, and it is the only place the page invents a number, so the page
  prints the hours beside every rate.
- **Sources.** A `creature` (kind `c`; its skinning windows are its own) links `/creatures/{id}`; an `object` (kind `g`: a
  chest, an herb, a vein) links `/objects/{id}`; a `zone` is every window of a zone, creatures and objects together, and
  links `/zones/{id}`; `fishing` is the windows read for fishing, by zone, and links `/zones/{id}`. The bobber is not an
  object row. `?kind=` picks one; the default is all four.
- **Worth.** The items of the windows, each valued by `ItemValues`, an hour at a time: a row's items an hour are its
  quantity over its hours. An item counts at its value for up to what the market absorbs in a day, `sold_x10 / 10`
  units, summed over the enabled markets' newest row of the last 7 days (`ShowInstallMarket`'s figure); the units of an
  hour beyond that count at the vendor price (`items.sell_price`), and so does every unit of an item whose
  `sold_x10` is unknown or whose value already comes from the vendor (`from: vendor`). A quest item and an item with no
  sell price and no market count 0. An hour of farming is read against one day of the market's volume, so the cap is the
  loosest honest one. A row says when any of its worth was capped. Coin is not counted.
- **Filters.** `ruleset` and `server` (as on `/stats`; windows carry their ruleset), `level` (the bracket of the
  character's level at the window, `10-19` to `60`; windows carry it), `faction` (`alliance` or `horde`; the character's
  faction, which windows reach through `characters`), `kind`, `sort` (`rate`, the default, `windows` or `hours`) and
  `limit` (1 to 100, default 25). There is no market filter: the value rule is one median over every enabled
  market, so a ruleset filter changes whose loot is counted, never whose price. Hardcore has loot but no market of its own; its
  loot is valued at the same median.
- **Minimum samples.** A source is ranked only with 10 windows (`RateSample::HOLLOW_FROM`), 600 seconds of time, 3
  sessions (distinct character and session start) and `scarlet.min_characters` characters, all under the filters asked
  for. Under the minimum it is not listed, so one lucky session never tops the board. Each row prints its windows,
  hours, sessions and characters.
- **Rows.** A creature or object row names its zone (the zone most of its windows were in); a zone or fishing row is
  its zone and names none. The level column is headed Looter level: the lowest and highest level of the characters
  who made the windows, not the level of the source. Pages continue by an opaque `cursor`.
- **Totals.** The page's figures (Windows, Hours, Characters) and the dates of its sentence count the windows of the
  sources of the `kind` asked for (all four when none), under the other filters. They are shown only when at least
  `max(1, scarlet.min_characters)` characters made them, as a source is; under that they are left out (null in the API)
  and the page says no solo loot is recorded. The first and last day are UTC days, never an instant.
- **Cache.** The ranked rows of a filter (every kind, with the totals of each kind, read in one statement) are kept under
  a key of the ruleset, level and faction; `kind`, order and page only slice it. The kept board is the board itself with
  `at`, the second it was ranked, beside its rows, so the release before and the release after read each other's keys; a
  board with no `at` counts as old. A board younger than `scarlet.farming_cache_seconds` (10 minutes;
  `SCARLET_FARMING_CACHE_SECONDS`, 0 in the e2e lane) is served as it is. An older one is still served, for six times as
  long, while `RefreshFarmingBoard` (queue `rollups`, one per reading at a time) ranks it again, and the schedule ranks the
  unfiltered board every 10 minutes. A filter nobody has read for that long is built by the request that asks, under a lock,
  and the others wait for it and read what it kept. With the cache at 0 nothing is kept and every build ranks. The build reads
  30 days of facts, so it runs under its own statement cap, `scarlet.farming_build_seconds` (45;
  `SCARLET_FARMING_BUILD_SECONDS`), below the 60 seconds a waiter blocks and php-fpm answers for, instead of the 10 seconds of
  every other page statement. The page's cap is put back when the build ends, and a build that passes the cap still fails
  and logs.
- **API.** `/public/market/farming` with the same query parameters, `data` as the rows and `meta` as the filters, the
  minimums, `scanned_at` and the credit. The origin's answer cache and the signed-out page cache both key on `faction`
  and `limit` with the other parameters, so one filter never serves another's body, and a bad value is a 422 every time.

**Crafting, `/market/crafting`.** Every row of `recipes` that has an output, one row each, read by `CraftingMatrix`.

- **Figures.** The output's value (`ItemValues`) times its smallest made quantity, the reagents' cost (each reagent's
  quantity times its `ReagentValues` cost), profit (value minus cost), margin (profit over cost, in percent), the
  output's volume a day (`sold_x10 / 10`, null while unknown) and its 7 day trend: one point a UTC day, the median over the cells of the
  median that day of the market the history rule gives each (`market_price_days`), in one query per 5,000 outputs; a day no market
  priced is a gap in the line. The whole matrix is kept for `scarlet.crafting_cache_seconds` (10 minutes;
  `SCARLET_CRAFTING_CACHE_SECONDS`, 0 in the e2e lane), whatever the sort or page, and a sort or page only slices it.
- **Uncosted.** A recipe with no reagents on record, a reagent with neither a value nor a vendor ask, or an output with
  no value is uncosted: cost, profit and margin show "–", it is never counted as 0, and it sorts after every costed recipe
  under every sort.
- **Sort and size.** `sort` is `profit` (default), `margin` or `volume`, best first, ties by recipe id; `limit` (1 to
  100, default 50) and `cursor` (the offset the previous page gave as `next_cursor`).
- **Mine.** Signed in, `?scope=mine` narrows the rows to the recipes the account's characters know: the recipes they have
  crafted (`crafts.recipe_id`, counted), since the game's list of known recipes is not uploaded per character. The ids
  come from `ScopeRequest::ownCharacters()`, never from the request. A visitor's `?scope=mine` is the public page. The
  signed-in page is private as `/account/professions` is: noindex, no canonical, `Cache-Control: private, no-store`. The
  public API has no such filter, since it knows keys, not accounts.
- **API.** `/public/market/crafting` with `sort`, `limit` and `cursor`: `data` rows with the recipe, output, quantity,
  `worth`, `cost`, `profit`, `margin`, `volume`, `trend` and `reagents`, `meta` with the totals, `scanned_at`, the credit
  and `next_cursor`.

Both pages sit in the professions nav as a pair, Farming and Crafting, linked from `/professions` and from each other.

### World lethality

`GET /installs/me/world?levels=` (docs/API.md) gives the app where characters of its level die, for `ScarletData/World.lua`.
`ShowInstallWorld` reads `deaths` only, by the rule every public death aggregate follows (Sharing groups): a death exists
in `deaths` only when its uploader shares the `combat` group, and only `counted` rows are read, so a character that
shares nothing, a session flagged implausible and a re-uploaded session add nothing. The window is the last 7 UTC days,
today and the 6 before it, by `at`; a death with no level is left out. The bracket is the level divided by 10, rounded
down, times 10.

- A zone is a `map_id` with its counted deaths of any cause. A cell is the `[cell, n]` of deaths that have a position:
  `min(19, y / 500) * 20 + min(19, x / 500)` over the position the `DL` line gives (the map coordinate times 10000).
  Deaths without a position count in the zone and in no cell.
- `killers` and `npcs` count deaths whose killer is a creature (`killer_kind` `c`) with a `killer_npc_id`. A player
  killer is never counted, named or listed, and the answer counts creature killers only. `spell` of an npc is the spell of its
  most frequent killing blow in the bracket among the blows that pass the minimum, melee (a blow with no spell) counted
  as spell 0, ties to the lower id, so 0 when melee is the most frequent or no blow has a spell.
- Minimums count distinct characters, not deaths: a zone needs 3 characters who died in it, a cell 3, a killer 2 in its
  zone and an npc 2 in its bracket, or `min_characters` when that is more (the rule of the public aggregates), so no
  cell or killer shows what one player did. What is under a minimum is left out; the `deaths` of a zone and the `n` of
  a killer or npc are still their whole counts of deaths.
- At most 8 cells (most deaths, then lowest cell) and 5 killers (most, then lowest id) are kept for each zone, and the
  zones come most deaths first. Each bracket is kept for 15 minutes and then served for up to 15 more while one request
  builds it again; an answer is the kept brackets joined.

### Levelling comparisons

`GET /installs/me/levelling/{character}` (docs/API.md) gives the app's Levelling tab what to set one of the install's
own characters, private ones too, against. It reads what the character page already uses: the level-time rollups
(`reach`, `spent`), `character_rates_bracket` (`rates`, `peers`), and the fastest-to-20, 40 and 60 boards (`boards`, the
place the character's time would hold among the listed characters of the ruleset, never counting the character twice).
`zone_rates_bracket` is new: for each ruleset, class, ten-level bracket and zone, the quartiles of the XP an hour of the
plausible, counted characters that played at least 15 minutes there over the last 90 days (`xp_gains` over `play_spans`,
read by time so only their recent chunks are scanned). `characters:rates`
rebuilds it with `character_rates_bracket` at 04:45 each day. The ruleset is the one of the character's latest counted
session. Every comparison needs at least the larger of `min_characters` and 20 characters and is an empty list below it.

### Your professions

`/professions?scope=mine`, signed in only, is the player's earnings page: what the account's characters gathered and
crafted, what it is worth, at today's prices or at the prices of the day it was made, and where gathering pays most.
Every other form of `/professions` is the
public page and is unchanged. The page is private (`ScopeRequest::PRIVATE_CACHE`, `noindex`) and reads only the account's
own character ids. The comp is `docs/comps/professions.html`.

**Definitions.** The page is built to these, and `e2e/checks/earnings.mjs` checks them on the fixture.

- A period of N days is today and the N-1 days before it, whole UTC days (the site stores no time zone), so it starts
  at 00:00 UTC of `today - (N - 1)`. Totals, lists, the items table and the chart use the same days. All time is all
  time.
- A farming run is the attempts of one profession by one character in one session, each starting within 10 minutes of
  the one before. It is computed from `gathers.at` with `lag`, since `gap` stops at 120 s and would cut a herb or ore
  route at every long walk. Only `counted` rows are read, as the trips read them.
- The time of an attempt is its `seconds` plus the time between the end of the previous attempt of its run and its own
  start, never under zero. A run's time is then its first start to its last end, and nothing is counted twice. The
  first attempt of a run counts its own `seconds` only. (`gathers.at` is the start of the cast, so the previous start
  to this start would count the previous cast again.)
- A place is `gathers.map` and the heat cell of the attempt (`x / 100`, `y / 100`, as the heat aggregates group). It is
  shown as the zone name and the coordinates of the cell's centre, and pinned on the map at the mean position of its
  attempts. A place's time is the sum of the time of its attempts.
- An item belongs to the place of the attempt that opened its loot window: the last `counted` row of `gathers` of the
  same character and kind at or before the item's `at`, within 10 minutes, found by a lateral join on the
  `(character_id, at)` index. An item with no such attempt, or with no `source_id` (the contents of a container opened
  later), counts in the totals and in no place. A place with no coordinates (no heat position on any of its attempts)
  stays in the list and has no mark on the map. A place is listed for an item with no value too, with no rate.
- An item belongs to the period of the attempt that produced it, and to the period of its own time only when it has
  no attempt. The attempt is found as above, and it decides the day, the period and the item's place.
- Worth is the quantity times the item's value at the price basis, picked with `prices`. At `now`, the default,
  labelled "Current", the value is today's, from the value rule of Imported market prices (`ItemValues`, read by the
  loot tables, this page and the app's price endpoints). At `then`, labelled "At the time", it is the item's day value
  on the day the item belongs to (the UTC day of the attempt that produced it, or of the craft).
- The day value of an item on UTC day D is the value rule as it stood on D. Its market part takes, for each market
  cell, the newest `market_price_days` row with `day` in `[D - 7, D]` that the history rule gives the cell (Imported
  market prices), that row's `median_7d` or else its `median`, and the median over the cells. The vendor price, poor quality, bind and quest parts are the rule's own and do not
  depend on the day. The day value of today is today's value, so the two bases agree on anything made today. An item
  made before its first market row on record takes the day value of that first day, "the first price on record",
  never the vendor price for want of a row. One Action, `ItemDayValues`, owns the day value; it and `ItemValues` apply
  one rule (`App\Support\ItemValueRule`), so the two cannot drift.
- Everything worked out from a price follows the basis: worth, gold per hour, reagent cost, profit, whether a craft is
  costed, the value of what is held, what a profession and a character made, every ranking and every sort. Sold money
  is real coin and never changes. Every read returns each figure at the chosen basis and at the other one from one
  pass over the rows, so the page can show both. The change of a figure is `(current - at the time) / at the time`
  whichever basis is shown: up means the price rose since. A change under 0.5% is no change.
- The gold per hour of a place is the worth of its items divided by its hours. A place with under 5 minutes of time has
  no rate and sorts after every place with one when sorted by rate.
- The reagent cost of a craft is the sum over its recipe's `recipe_reagents` rows of quantity times the reagent's value,
  read through `ReagentValues`. A reagent's value is the lower of its market value (the value rule above) and its
  vendor asking price from `vendor_prices`, when it has one, so a reagent a vendor sells costs what the vendor asks
  when that is less than the market. At `then` the market value is the reagent's day value on the craft's UTC day; the
  asking price is the one on record on both bases, since `vendor_prices` keeps no history. One `crafts` row is one
  craft, whatever its output quantity. The profit of a craft is the worth of what it made minus its reagent cost.
- A craft is costed only when every number it needs is known, the rule of the app's professions view: its recipe has
  `recipe_reagents` rows on record, every reagent has a value (the vendor's asking price counts), and the item it made
  has a value. When any one is missing the whole craft is uncosted: it has no cost and no profit, never a cost that
  counts the missing reagent as nothing. An uncosted craft is left out of every sum of cost and profit: the figures of
  a tab, the headline of All, the day chart, the Cost and Profit of an item row and of an item's detail, and "Reagents
  used". Worth crafted is still the worth of every craft. The crafting tab says how many crafts are left out, with the
  app's two sentences and its plurals: "N craft has no recipe on record and is left out of profit" and "N craft has an
  item with no price and is left out of profit" (a craft with a reagent or an output of no value is counted in the
  second; "N crafts have ... and are left out of profit"). A craft with `item_id` null is left out of every figure and
  row. A crafted item with no costed craft shows "–" for cost and profit, and so do the figures of a tab with no
  costed craft; an item with some costed crafts shows the cost and profit of those crafts only, as the app does.
- What a profession made is its gathered worth for a gathering profession and its profit for a crafting one. The
  headline of the All tab is gathered worth plus crafting profit, so nothing is counted twice. Professions and tabs are
  ordered by what they made. A crafted item's worth is shown beside its cost, never added to a gathered worth. The
  day chart of All and of a crafting tab adds the profit of each day's costed crafts, never their worth.
- The best character is the one that made the most. Its share is its figure over the account's, shown only when the
  account's figure is above 0; otherwise the card shows the figure alone.
- Sold and held of an item counts, for the characters in scope, the sales credited to the units that came from the
  item's rows in the tab and period. The origins are the times of all the item's rows the tab holds, its hauls
  (`gather_items.at`) and its crafts (`crafts.at`), whatever the row's kind. A `character_sales` credit counts when its item
  matches and its `obtained_at` is within `[origin - 2 s, origin + 5 s]` of an origin of the same character; credits
  are added by `via` (auction, vendor) into units and copper, whenever they sold. Held is the units of each
  `character_holdings` lot of the item whose `obtained_at` is near an origin the same way, counted once, valued at
  the item's value at the basis: today's value, or the day value of the lot's origin day (0 with none). Units bought,
  of unknown origin or never looted or crafted are not in it.
  A character whose sales are `blocked` or not yet built, and that has an origin of the item, makes the page say so:
  "Sold and held needs {labels of the missing groups} shared. Turn them on in What you share." with a link to
  `/account`, and no figure at all, since a figure from the others would be partial. With one missing group the
  sentence says "Turn it on", with several "Turn them on". A character whose sales are on but not built yet says "Sold
  and held is not worked out yet." A character with no origin of the item is not asked about. The block is left out
  when every count is 0. `e2e/checks/earnings.mjs` reaches both sentences.
- On the All tab the detail of an item is merged per item: the quantities, worth, cost and profit of every row the item
  has in the tab, a gathered one and a crafted one together. The app shows the detail per row. The page keeps the
  merge; the difference is deliberate. The detail reads "Crafted" and "Profit" only when every row of the item is a
  crafted one. An item with a gathered row reads "Quantity" and "Worth" over all its rows, and when it also has a
  crafted row it adds "Reagent cost" and "Crafting profit" of its costed crafts. "Where you get it" is shown whenever
  the item has a place and "Reagents" whenever it has a costed craft, so an item both gathered and crafted shows both.
- An item whose worth is unknown shows "–" everywhere, in the row and in the detail's Worth, never "0c". A day chart
  with fewer than 7 days draws bars of the width 7 days would have, so one day is one bar of a seventh of the chart,
  not the whole width.

**Query parameters.** All state is in the address and validated by `ProfessionEarningsRequest`. An unknown value falls
back to the default, a `character` of more than 64 characters included; a `character` that is not the account's own
is a 404.

| Parameter | Values | Default |
| --- | --- | --- |
| `scope` | `mine` | |
| `tab` | `all` or a profession slug | `all` |
| `character` | the name of one of the account's characters | the whole account |
| `days` | `7`, `30`, `all` | `30` |
| `prices` | `now` (Current), `then` (At the time) | `now` |
| `sort`, `page` | places by `rate`, `worth` or `hours`; the page of 10 | `rate`, 1 |
| `q`, `by`, `dir`, `p` | the items table: search text, `item`, `quantity`, `each`, `worth`, `change` (and on a crafting tab `cost`, `profit`), `asc` or `desc`, the page of 25 | none, `worth` (`profit` on a crafting tab), `desc`, 1 |
| `item` | an item id | none |

**Modules, in order.** The head has the scope switch, a character select and the period. Under it one line credits the
prices: "Auction prices from AHledger, scans to {scan time}. Worth is the market price, or the vendor price when that is
higher." With no market row it says "No auction prices are on record. Worth is the vendor price." The scan time is the
newest of the prices used, as the item page shows it. The tabs are All and one for each
profession the account has rows for, best first by what it made, each showing that figure. A strip of figures and the
callout cards (best place, best item, on All the best profession, and with more than one character the best character)
follow. The strip's time figure is labelled "Time". All shows the professions ranked by what they made, the characters
by the same figure and "Total by day", the gathered worth plus the crafting profit of each UTC day: the last 7 or 30
days, or all time from the first day with rows. An all-time chart over 60 days or more adds the days of each week
and is titled "Total by week". A gathering tab titles it "Worth by day" ("by week"), a crafting tab "Profit by day"
("by week").
A gathering tab shows "Places by gold per hour", a numbered ranked list of 10 beside a map marking the same 10 places,
sorted by "Gold per hour", "Total gold" or "Time spent" (`sort=rate|worth|hours`; the heading follows: "Places by gold
per hour", "Places by total gold", "Places by time spent"), each row with an "Open in map" link to the map's places
layer (Maps, "Best places"). The map has no note under it. The items table is searchable, sortable and 25 a
page; items that tie on every sort key keep a fixed order, with the profession last. A selected item adds "Where you
get it" ranked best to worst, "Sold and held", its market price over the last 30 days and its worth by character; on a
crafting tab the characters count the item's crafts, on a gathering tab its hauls, and on All both. "Sold and held" has
the rows "Sold at auction", "Sold to vendors" and "Held", each as units and money, and a row shows only when its units
are above 0. A crafting tab has the figures (worth crafted, reagent cost, profit, items crafted, recipes, skill
gained), the items table with Cost and Profit columns, sortable and profit first, and no map; the detail of a crafted item
lists "Reagents used": the quantities and costs summed over every costed craft of the item in the tab, character and
period, with the price each used, market or vendor, so the Cost column adds up to the item's Cost. An account with no
gathering or crafting rows sees a state naming what is missing.

**The price basis on the page.** A row under the tabs reads "Prices" with a two-option switch, "At the time" and
"Current" (`prices=then|now`); every link of the page carries the choice. Nothing else is added to the head.

- A figure that follows prices shows a change chip beside it and the same figure at the other basis in muted text:
  "was {figure}" at Current, "now {figure}" at At the time. The chip is ▲ with the percent in green (`#43b581`) when
  prices rose since and ▼ in amber (`#f0a23b`) when they fell, one decimal under 10% and whole above; with no change
  the chip and the other figure are left out, and the items table shows "same". A figure at or under zero at either
  basis, a loss for one, has no chip, since a percent of it would mislead. The strip's worth, cost and profit figures,
  the callout cards and the ranked professions and characters have it. An item row has the chip in its "Price change"
  column and the other figure under its worth, cost and profit. Counts, time and skill have none.
- The prices line under the head follows the basis. At Current: "Auction prices from AHledger, scans to {scan time}.
  Worth is the market price, or the vendor price when that is higher." At At the time: "Auction prices from AHledger.
  Worth is the market price on the day each item was gathered or crafted, or the vendor price when that is higher."
  ("gathered" alone on a gathering tab, "crafted" alone on a crafting tab), and when the period has a row before the
  first day `market_price_days` holds: "Prices on record start {date}. Earlier hauls use the first price on record."
- The day chart draws each bar at the chosen basis and a tick at the other, with a key naming both.
- A place row shows its rate or total with the chip and the other figure, and a track of two dots on one scale for the
  10 places of the page: a hollow dot at the other basis, a filled accent dot at the chosen one, joined green when the
  current figure is the higher and amber when it is the lower, as the chip reads. The rank is the rank at the chosen basis. When the place
  ranks differently at the other basis (`sort=rate|worth` only, over every place of the tab, not only the page), a
  marker under the rank says how far it moved, titled "Ranked {n} at the time, {m} at current prices". The module head
  has a key for the two dots.
- The items table has a "Price change" column, sortable (`by=change`); an item with no value at either basis shows "–"
  and sorts last.
- The detail of a gathered item shows its quantity, "Each, at the time", "Each, current", "Price change", "Worth, at
  the time" and "Worth, current". A crafted item shows worth, cost and profit as pairs the same way and no quantity,
  which its row in the table has. An item that is both shows all of them. At the time comes first on both bases, so
  a figure keeps its place when the switch changes, with the basis not chosen muted. "Each, at the time" is the worth
  at the time over the quantity. Its 30 day price chart marks the days the item was gathered
  or crafted with a dot sized by the quantity, draws a dashed line at the average price at the time and an accent dot
  at today's value, with a key: "Days you gathered it" ("crafted"), "Your average, {price}", "Now, {price}". When
  units fell back to the first price on record it says "{n} from before {date} use the first price on record."

The All tab reads the top place of every gathering profession in one query.

Reads are Actions under `App\Actions\Earnings`, aggregated in SQL over the account's character ids and kept as
`RollupRead` keeps a read. They are priced through one `PriceBook` per request, built by `EarningsPrices`: for every
item and UTC day the scope has a row on, today's value (`ItemValues`) and the day value (`ItemDayValues`), and the same
for every reagent and craft day. A read joins it as one relation of item, day, chosen value and other value, on the item
and the day the row belongs to, and returns both sums. The basis is part of every kept read's key.

**The app's price endpoints.** All are install-signed, read the same Actions as the page and are in API.md.
`GET /installs/me/item-values?ids=` returns the value of up to 500 items, each with the vendor's asking price when
`vendor_prices` has one, and the newest scan time. An item with an asking price and no value is returned with the
asking price alone, so the app costs a reagent as `ReagentValues` does. `GET
/installs/me/item-values/{item}/days` returns the last 30 days of one item's median market price. `GET
/installs/me/item-values/days?ids=&from=` returns the day values of up to 200 items for every UTC day from `from` to
yesterday, with each item's first day on record, so the app prices a haul at the time as the page does. A day that
is over does not change, so the app keeps what it read and asks only for the days after it. While the app holds no
answer (it has not reached the website, or uploading is off), its "At the time" option is disabled, it leaves out the
"Price change" column and the paired figures, and it shows current prices. An item with no priced day in the answer is
worth on every past day what it is worth today.

### The Fishing Log

The `fishing` group carries what the companion read from The Fishing Log's saved variables (Scarlet's FORMAT.md, "The
Fishing Log"): the character's records, journal, fishing sessions and bounties, and its game account's shared record
book, bounty boards, anglers met and surveys.

- One part per UTC day, as imports. Every line is a snapshot with the time of what it describes, so a record that is
  beaten or a count that grows changes its day's part, which replaces the old one in the next sync.
- Other anglers' names (holders, standings, anglers met, champions) are carried as the addon wrote them. A fishing
  part built before names were sent as written starts with `pn` lines (`dt` 0), which still join the character's
  `pseudonyms`.
- `DecodeSession` sends a key's `fishing` parts and `addons` parts to `scarlet-part decode --fishing`, and
  `StoreFishingLines` replaces the key's rows in `fishing_lines`: one row per `J` line, and one per `fl C` catch of the
  addon stream (code `fl.C`), with `code`, `at` (epoch seconds) and the line's fields by name in `fields` (jsonb). The
  session decoder skips the group. A decode with no such part clears the key's rows, so a removed part takes its rows
  with it.
- The account's record book reaches the server once per character of the account and once per uploader who heard it;
  a board takes the heaviest weight per spot, species, scope and season.
- Nothing reads `fishing_lines` yet. Removing the `fishing` group deletes its `J` rows, removing `addons` its catches.

### Scarlet errors

The `errors` group carries the `ER` lines the addon writes when its own code fails (Scarlet's FORMAT.md, "ER"): a kind
(`e` a Lua error, `b` a blocked call, `f` a forbidden call), the first Scarlet frame as `File.lua:line`, a count, the
message and up to 8 Scarlet frames. The fix for an error is in Scarlet's code, so the site's admin reads them and
nobody else does.

- One part per session, under the session's key like any session group; the session decoder skips it. The group is
  switchable and on by default: the app treats a group with no setting as on, so errors upload unless the player
  turns the switch off, and turning it off asks the same keep-or-remove question as any group.
- `DecodeSession` keeps the `errors` parts out of the session decode and sends them to `scarlet-part decode --errors`,
  which writes one `error` row per signature (kind, place, message) with the highest `count` any line gave it, the
  first and last time and the stack of the last line. It skips a line with an unknown kind, a count that is not a
  positive integer or no place or message, cuts every text to its limit (place 80 characters, message 240, 8 frames of
  80) and keeps at most 30 signatures a session.
- `StoreAddonErrors` replaces the session's rows in `addon_errors`: one row per session and signature
  (`character_id`, `session_start`, `kind`, `place`, `message`, unique), `count`, `first_at`, `last_at` and `stack`.
  A decode with no `errors` part clears the session's rows. The count is the highest one the session wrote, not the sum
  of its lines: the addon writes a signature again at 2, 4, 8, ..., each line holding the running count, and a part that
  a later upload replaced can sit beside its replacement, so adding lines would count a repeat twice. Rows are small
  (30 a session at most), so `/admin/errors` reads them on every request with no cache and the text stays out of Redis.
- Removing the `errors` group deletes the rows; removing a character cascades.
- Nothing but `/admin/errors` and its error report reads `addon_errors` or the group's parts: no character page,
  timeline, session list, public API answer, account page, share, export or cache holds an error's text.
- **Error report.** `addon-errors:report` runs hourly and logs one `warning` for each row of `/admin/errors` that waits
  on a fix: `state=unfixed` when `config/addon_errors.json` has no row for it, `state=again` when an addon version at or
  after the fix's version raised it. The line is `Scarlet addon error id=<id> state=<state> kind=<kind> place=<place>`
  with the message, the versions (for `again`, only those at or after the fix), the fix and the latest stack in its
  context, which the one-line log format keeps up to 1,200 characters so the message and stack arrive whole. It logs 10
  rows an hour at most, in turn by the hour when more are open, since the watch starts no run for more than 10 new
  errors in 10 minutes. `id` is 12 letters from `g` to `z` hashed from the state and the
  signature: the operator's error watch blanks digits and hex before it fingerprints a line, so the place's line number
  could not tell two errors apart, and the state in it gives an error whose fix did not hold a run of its own. The watch
  (`docs/HOSTING.md`, Error watch) starts one agent run per new `id`, which fixes the addon in Medalink/scarlet and adds
  or corrects the error's row in `config/addon_errors.json`; the row's line stops once that ships. The lines go only to
  the droplet's log and the operator's watch, and stay out of the `logs` watch, which takes `ERROR` and above. The account's storage page lists the
  group's parts and bytes beside the others, and the sharing page describes the group.

## Upload protocol

All upload requests are JSON or binary over HTTPS under `/api/v1/upload`, signed by the install (see Security).

1. **Compare.** `POST /sync` with the character, the group keys that are on, the number of parts the app holds for it
   and a set digest: the XOR of all its part ids. The server answers `{"match": true}` when its own count and XOR are
   the same. A day with nothing new costs this one request.
2. **Manifest.** On a mismatch the app sends `POST /manifest`: the character and every part as
   `id, session, group, raw bytes`, zstd-compressed. The server answers with the ids it needs, records that this install
   lists the parts it already holds, and drops this install's claim on the parts the manifest no longer lists (a group
   turned off with removal, a replaced session). A part is deleted when no install claims it. A character played on two
   PCs keeps what each PC uploaded, and each install's `/sync` compares only the parts it claims. A claim also records
   the name it was listed under (`part_claims.name_key`: the name the manifest sent, or the name of the manifest that
   asked for the part when `/parts` made the claim). The tag matters only for a character with linked former names
   (Renames, `character_names.linked`). Without one, the digest and a manifest's drops use every claim of the install.
   With some, the name sent X owns the install's claims tagged X when X is a linked name, and otherwise the claims whose tag
   is not a linked name (untagged ones too); `/sync` counts them, a manifest drops only them, and a stored part it lists
   that is outside them is claimed under X. The answer lists at
   most 50,000 ids (`need`) and counts the rest in `remaining`; the next manifest lists them once the first page is stored.
3. **Send.** `POST /parts`, `Content-Type: application/vnd.scarlet.parts+zstd`: one zstd frame (level 19, window up
   to 8 MiB) over the needed parts, each as a 4-byte little-endian length and the part text. At most 4 MiB compressed
   and 64 MiB decompressed per request, 20,000 parts; the app splits larger sets. The server recomputes each id,
   refuses a part whose id was not asked for, stores the rest and queues decoding. The answer lists stored ids.
4. Requests are idempotent. A repeated `/parts` stores nothing new and answers the same. It also accepts a part the
   server already holds even when the last manifest did not ask for it, so a retry after a lost answer works.

The wire details are in [API.md](API.md). Where the first implementation settled something this page left open:

- The manifest is one zstd frame of JSON with its own content type, `application/vnd.scarlet.manifest+zstd`. It is
  inflated with `scarlet-part inflate`, which enforces the same window and size limits as a batch.
- A batch is opened with `scarlet-part unbatch --stored`, which checks every id against the part text and writes each
  part in its storage form (zstd 19 alone), so PHP stores the bytes it is given and never recompresses.
- A manifest lists at most 200,000 parts; `sync` and `status` are bounded the same way. The server counts the
  `{` and `[` of the inflated JSON before it parses it and refuses a manifest with more than the parts' limit plus 16,
  so what it parses is bounded by shape, not only by bytes.
- A request is billed in the quota for the parts it stores: the inflated bytes, one per line and 8,192 per part
  (`scarlet.upload.part_row_charge`), so a part that is only a header still costs a row's worth. Parts the server
  already holds are neither recompressed nor billed, and `scarlet-part unbatch` recompresses nothing when the parts to
  store cost more than the install has left today.
- The XOR set digest is computed in PostgreSQL (`bit_xor` over four 64-bit words of the id), not by reading ids.
- Decoding is one queued job per (character, session) on the `ingest` queue, unique until it starts, so ten parts of
  one session uploaded in two requests decode once. A per-character lock serializes the jobs of one character.
- The job spends one of its parts' failure attempts (`ingest.sweep_max_failures`) before it decodes, so a run that
  dies without an exception (a memory fatal, a timeout kill) still counts and the sweep stops queueing the session.
- The decoder writes a session's rows to a work file. The worker spools fact rows into one file per table and reads
  them back a row at a time; the dictionary rows (names, items, zones, recipes, spells, pseudonyms, talent layouts)
  stay in memory, at most `ingest.max_dictionary_rows` (100,000, which a session of crafted item rows takes to about
  460 MB of the worker's 1 GiB; 300,000 of them is a memory fatal). The imported records of a day are read back from
  a work file the same way.
- Every statement is one round trip: the connection sends a statement and its values together
  (`ATTR_DISABLE_PREPARES` in `config/database.php`), where a server-side prepare costs a prepare, an execute and a
  deallocate each time. `tools/bench/decode-profile.php` decodes stored sessions again and prints where the time went:
  the `scarlet-part` runs, each SQL statement and PHP.

What the server already has is known two ways: the app remembers the ids the server acknowledged
(`out/upload-state.json`), and the set digest catches every case where that memory is wrong.

Server-side removal:

- `DELETE /groups/{key}` removes that group's parts and decoded rows for every character of the install's owner and
  marks the group refused, so a later sync with that group still on is answered with `group_refused` and the app
  switches it off. `PUT /groups/{key}` from the app clears the refusal.
- `DELETE /` removes everything the owner uploaded.
- Both removals lock the owner's character rows, lowest id first, before they delete anything: the same lock a decode
  takes, so a removal waits for a running decode instead of deadlocking with it on the fact rows.

The same two removals are on the account page of the web app.

### Renames

A character that is renamed in game keeps its history under the new name. The manifest may carry the character's game
GUID (`guid`, `Player-<realm>-<8 hex>`), which the app reads from the addon; `characters.guid` is nullable and unique.
`ClaimCharacter` resolves a manifest in this order:

- The GUID belongs to a character whose name differs, and the install may upload that character (it sent it, or both
  belong to one account): the character is renamed in place (`name`, `name_key`), its old name goes to `character_names`
  (`character_id`, `name_key`, `name`, `renamed_at`, `linked`; one row per character and former name; `linked` is set only by `characters:link`), and the upload carries on.
  No part moves and nothing is decoded again.
- The GUID belongs to a character the install may not upload: the GUID is ignored and the name decides, as before. No
  GUID is stored or changed and the upload never fails over it, since a GUID is visible in game and anyone can send one.
- The GUID belongs to a character and the new name is already held by another character: both stay as they are, the
  upload goes to the holder of the name by the name-holding rule, and a warning is logged.
- The GUID belongs to a character and the name sent is one that character left: nothing is renamed. An install that
  has not seen the rename yet (a second PC whose addon still has the old name) would otherwise rename the character back
  at every sync; it uploads to the character under its current name, and a sync or a batch that names the old name
  while nobody holds it reaches the same character when the install may upload it.
- The GUID is unknown: the name decides, and a character without a GUID takes it. A character whose GUID differs from
  the one sent keeps its own (a character deleted and made again under one name).
- A manifest without `guid`, or with one that is not a player GUID, is what it was before.

App 1.1.0 keeps one folder per character name and uploads each folder on its own (`/upload/sync`, then
`/upload/manifest`). After a GUID rename a newer app moves the folder to the new name, so the character has one folder
and a manifest owns all of the install's claims of it. A character joined by `characters:link` (below) has two folders
that stay: each manifest settles only its own claims (Upload protocol, step 2), or it would delete the parts of the other.

A rename the server never saw a GUID for makes a second character under the new name, so the admin list and the
public site show one player twice. `php artisan characters:link {former} {current}` joins them: the older row (`former`)
survives and takes the newer name, its own name goes to `character_names` (`RenameCharacter`, the same logic as a GUID
rename) marked `linked`, and the newer row (`current`) goes away. The command refuses when `former` is the newer row,
when the two share no install and no account, and when they hold different GUIDs. One transaction, after locking both
rows lowest id first, tags every claim of each row's parts with that row's own name (`part_claims.name_key`, any
install), moves the newer row's parts, install links and former names to the survivor, carries its account and GUID
when the survivor has none, takes the stricter of the two rows' `is_public`, `show_economy` and `show_sessions`, takes
the newer row's `pinned_feats`, and `declared_kind` when it has them, deletes its decoded rows
(`DeleteFactRows`) and the row itself, marks the addon days as not reconciled and renames the survivor. After the
commit every session of the survivor's parts without a decoded row decodes again, the rollups refresh over the
survivor's time and the claims reconcile. Run again once linked, the command changes nothing and does that last step
again, so a push lost after the commit is mended by running it a second time; it prints the sessions it queued.

The app's folder of each name goes on uploading to the survivor and the linked former name keeps its claims apart
(Upload protocol, step 2), so neither manifest deletes the other's parts. The re-decode adds one upload to
`talent_trees.uploads` per moved session and dates the newer row's feat events again; this is the known cost of a link.

While no character holds a former name, `/c/{name}` and its sub-pages and `/api/v1/public/characters/{name}` answer 301
to the same address under the current name, only for a character the viewer may see; a private character still answers
404. A name a character holds now is never a former name. The personal map, the names of other players on a character's
death log and scoreboards (`pseudonyms`, `battleground_scores` keep the name as recorded) and the admin API list read a
former name as its character's current name. Pages are kept 60 seconds by address and served up to four minutes
more while one request rebuilds them, so a renamed character's old address answers its old page for up to five
minutes; public answers are cached for 30 seconds. Rollups and continuous aggregates are keyed by
`character_id` and need no change.

## Addon counts

Other addons on the player's PC have counted what Scarlet counts: The Fishing Log, ForeverFishing and Mastercraft
count casts and catches, NaowhForever kills, ForeverDungeonJournal runs, RXPGuides experience by level. The owner's
goal (2026-11-22): every Scarlet user's addon data is "imported and part of our total scarlet data on the web and in
the app", "marked as addon data but rolled into our datasets", and "we do not duplicate data". This section replaces
the data rule of 2026-11-21 for addon claims; imported history (`imports`) keeps that rule, so it is still never added
to an observed number.

### What is summed

An addon claim is one additive statement: a scope (this character, or the characters of a game account), a kind, a
window (an event, a session, a day, a level, or a lifetime `[since, as of]`), dimensions (zone, item, npc, level, quest,
instance) and amounts in Scarlet's metric names. A non-additive fact (a record weight, a first catch, an attunement step) is not a
claim: it stays in its addon's group and is shown beside, never summed.

Only a field this table maps becomes an amount. Each row was measured against Scarlet's own rows on the owner's data
(2026-11-22, 12 sessions since 2026-11-20 19:36 UTC, 366 channel ends; the `rxp` and `fdj` rows on the owner's main
character the same day: 18 levels, 133 quest entries, 8 runs); a new integration adds its rows with its own
measurement before it ships.

| Origin | Field | Becomes | Measured against Scarlet |
| --- | --- | --- | --- |
| `fl` | session `outcomes.casts` | `casts` | equal in every session (326 of 326). Counts every fishing channel end, including the short cancelled channels Scarlet drops |
| `fl` | session `outcomes.landed` | `landed` (`gathers.looted`) | equal in every session (295 of 295) |
| `fl` | session `outcomes.unknown` | `unknown` | equal to Scarlet's dropped cancelled channels plus its unlooted rows (31 = 23 + 8) |
| `fl` | session `count` plus the sum of the session's `spots[].junk` | `items` (`gather_items.quantity`) | 320 against 316, +1.3%. A session's `spots[].count` repeats the session's own `count` and is never summed |
| `fl` | a session with no `outcomes` | `items` only | a catch started it: the player stopped the session between bite and loot |
| `fl` | `early`, `escaped`, `cancelled`, `duration`, `elapsed`, weights, `value`, `catchSkill`, journal counts | nothing | messages, not casts; `cancelled` never fires on this client; weights are random rolls; the lifetime tables equal the sum of the sessions |
| `ff` | session `casts`, `successfulCasts`, `catches` | `casts`, `landed`, `items` | as `fl`, plus one cast per cast a reload interrupted; no overlap with Scarlet, unmeasured |
| `ff` | `lifetime`, `journal`, `fishingLocations`, `activeSeconds` | nothing | the lifetime equals the sessions on the owner's data (it also counts sessions with no catch, which are not saved); rod-equipped time is not fishing time |
| `mc` | `fishing.life.casts`, `catches`, `gained` | `casts`, `landed`, `items` as an account `life` claim, reference only | 1.2%, 0.9% and 1.3% below the sum of `fl` and `ff` over its span |
| `mc` | `nodes[*].c` summed by profession | `attempts` for kind `herb` and `ore`, as an account `life` claim (store empty), reference only | measured on the owner's data: ore 272 = Scarlet's 272 gathers (77 of 77 nodes equal), herb 84 against 85 inside Scarlet's window (73 of 80 nodes equal), plus 355 herb gathers before Scarlet's first herb row that no character can be given |
| `mc` | `life.escapes`, `sessions`, `seconds`, `history` | nothing | `escapes` never fires; sessions and seconds follow its own rules; `history` is gold and skill |
| `rxp` | per level, the sum of `mobs[*].count` | `kills` of a `kill` claim, window `level`, dims `level` | at or below Scarlet's `kills` rows at 18 of 18 levels (3,624 against 4,157), and 3,482 against 3,510 kills that gave XP over the 14 complete levels. It counts only kills that gave XP, so it is a subset of Scarlet's by construction. Every Scarlet row at those levels is the backport's: no level overlaps live capture |
| `rxp` | each `quests[zone][id]` of a level, with XP above 0 | `xp` of an `xp` claim, window `level`, dims `level` and `quest`, one claim per quest id | equal to Scarlet's `turned_in` rows at the 14 complete levels (116 turn-ins, 368,090 XP both). The 4 partial levels hold less than Scarlet. RXP overwrites a repeated id in a zone, and no level shows one |
| `rxp` | `mobs[*].xp`, `deaths`, `groupExperience`, `levelsArchive`, the /played seconds | nothing | the XP is the first number of the chat line (+5,341 at one level: a boss with "6000" in its name), deaths are 27 against Scarlet's 15, the rest has no Scarlet twin |
| `fdj` | each `runLog.runs[i]` with `closed = true` | `runs` = 1 of a `run` claim, window `session` from `created` (the first kill) to `lastSeen`, dims `instance` (`map`), store `<id>:<created>` | its 8 runs are 4 of Scarlet's joined runs, and Scarlet has 16 in all, so it adds 0 runs to the owner's data. `map` equals `instance_id` in 8 of 8 (2970, 189, 129, 3039). `lastSeen` is within 2 to 3 s of Scarlet's leave, and `created` is the first kill, 39, 55, 200 and 433 s after Scarlet's entry |
| `fdj` | `kills`, `x`, `money`, `deaths`, `needs`, `party`, `exits` | nothing | kills are 235 above Scarlet's in 8 of 8 runs, exactly the kills that gave no XP; XP and money equal Scarlet's to the copper and the one death is 1 against 1, the same figures twice |
| `nf` | each `journalKills[<guid>][<encounterID>].at[i]` | `bosses` = 1 of a `boss` claim, window `event`, `from` = `to` = `at[i]`, dims `encounter` (the encounter id), store empty | 115 kills of 82 bosses, and all 115 match a Scarlet kill within 0.6 s (offset 0 ms), 5 of them kills Scarlet knows only from an `E` end; 3 Scarlet kills match no NF kill (2 encounters its journal does not list, 1 before it recorded). The character is the one `charGuid` names for the GUID; a GUID with no name there writes nothing. The store is empty, so two GUIDs of one name give one claim |
| `nf` | `n` past the 10 dated `at`, `first`, `took`, `best`, `team`, `drops`, `completoRareKills` | nothing | never written; `team` and `drops` hold other players' names |

### Lines, parts and the archive

The companion writes claims as `YC` lines (Scarlet's FORMAT.md, "Addon counts"). It keeps an archive of every claim
it has read per character, so an addon that wipes or caps its history (The Fishing Log's fresh start, a reinstall)
takes nothing back. A claim's key is (origin, store, scope, window, kind, dims, window end, and window start for a
lifetime). It never holds a part id or an install, so the same claim from two PCs is one claim. An account-scope
claim names no character and no account: it is carried with the same text by every exported character of that game
account folder.

`YC` lines travel in one `counts` part per character and UTC day of the window's end, keyed like `imports` parts.
`DecodeSession` sends them to `scarlet-part decode --counts`; the session decoder skips the group. A code the decoder
does not know is counted and skipped, never fatal to the day. The server's decoder ships before an app writes a new
kind. Scarlet's FORMAT.md lists a new code before `groups.tsv` does, because `scarlet-part check-groups` reads FORMAT.md
from Scarlet's main and fails a group that lists a code FORMAT.md lacks.

`counts` is a group of its own and does not follow the group of the dataset a claim feeds: decode routes a part by its
group, day parts (`imports`, `fishing`, `counts`) apart from session parts, and one code sits in one group. Each switch
removes its own lines. Turning off Professions removes Scarlet's gathers; the addon's fishing counts stay until
Counts from other addons is turned off. After either removal the character is reconciled again, so a claim that
Scarlet's rows had covered can count once more, never twice.

### Tables

- `addon_claims`: one row per claim key per character: `character_id`, `origin`, `store`, `scope` (`c` or `a`),
  `window`, `kind`, `from_at`, `to_at` (epoch seconds),
  `dims` and `amounts` (jsonb), and, written by reconcile only, `status`, `counted` (jsonb), `evidence` (jsonb),
  `ruleset_id`, `counted_ok`, `level` and `zone_id` (null when unknown, read as an unknown bucket, never guessed),
  `reconcile_version`. The columns from `status` on stay null until reconcile runs. `key_from` is generated: `from_at`
  for a lifetime, 0 for every other window, so one unique index holds the whole key.
  An account claim has one row per character whose parts carry it. Those characters are its scope, and the account
  page and rule 7 read it once per key.
- `addon_claim_parts(claim_id, part_id, amounts, from_at)`: the parts that carry a claim, each with the amounts and
  window start it carried.
  Decoding a part replaces its rows here and inserts claims whose key is new; a claim goes when no part carries it.
  When carrying parts disagree, the claim takes the amounts and window start of the part whose id sorts highest, and
  the audit lists the claim. Decode reads no other table and writes no fact table or rollup, so Scarlet's own numbers
  cannot move.
- `addon_days(character_id, day_key, decoder_version, reconcile_version)`: the scheduled outdated pass re-decodes and
  re-reconciles these as it does sessions.

`scarlet-part decode --counts` reads a day's `counts` parts and writes one `claim` row per `YC` line (the part's id,
the key fields, `dims`, `amounts`) and a closing `day` row with the decoder version and the lines skipped: a code that
is not `YC`, a kind the decoder does not list (`fishing`, `kill`, `run`, `xp`, `herb`, `ore`, `boss`), a line it cannot read, and a key a part
repeats (the last line wins). Nothing is fatal to the day. `StoreAddonClaims` takes the rows under the character lock;
a key whose `counts` parts are all gone decodes again, which drops the claims only they carried. Removing the `counts`
group, or the character, deletes the character's claims.

### Reconcile

`reconcile(character, kind)` is one function in `scarlet-part`, run by the server and later by the app
(`scarlet-part reconcile` reads JSON on stdin and writes JSON; `--explain` prints the table of statuses). It reads rows,
not parts: the character's claims of the kind, the character-scope claims of the characters linked to it with the
Scarlet rows each holds beside those claims (rule 4: for fishing the times of its rows within 60 s of them, for
`kill`, `xp` and `run` the rows the kind's rule reads) and its own Scarlet rows of the kind, counted or not. For fishing a row is a `gathers` row of kind fish with its `looted` and
the quantity of the loot window that followed it (the `gather_items` from its cast to the next cast of its session,
without the ones that came from opening a container). For a `kill` claim a row is the count of `kills` rows with
`player` false at one level, with the time of the last of them, and the count with no level (the decoder writes a null
level until the session has one). For an `xp` claim a row is a turn-in, from `quest_events` (`event` `turned_in`) or from
`xp_gains` (source `q`), with its quest id (null when the client hid it), `xp`, `level` and zone; both tables are read
because their groups (`quests`, `xp`) can be on apart, and the turn-ins with no quest id are those of the table that
holds more of them. For a `run` claim a row is a `dungeon_runs` row joined along
`continues_previous`: `instance_id`, the first entry and the last leave (the entry of the session's next run when
`left_at` is null, a direct move to another dungeon, and `at` plus `inside_ms` when no run follows). `inside_ms` is
the time inside over all stays, so it ends a run that was left and entered again too early.
It gives every claim exactly one status with its counted amounts
and its evidence. It reads no database and no clock; `now` is an input. Every counted amount is floored at 0 and
rounded half up in integer arithmetic; a ratio whose denominator is 0 is 0.

The order of the work is fixed, and each step sees only the claims the steps before it left:

1. Claims that fail their bounds are `rejected`; account-scope claims are `reference`; a kind with no row source
   (`fishing`, `kill`, `xp`, `run` and `boss` have one), an origin outside the kind's rank list (fishing: `fl`, `ff`;
   `kill` and `xp`: `rxp`; `run`: `fdj`; `boss`: `nf`), a metric the kind does not know (`kills`; `xp`; `runs`;
   `bosses`) and, for the kinds with a shape, a window or dimension keys other than it reads or a dimension that is
   not a whole number from 1 to 2,147,483,647 written plainly (`kill`: window `level`, dim `level`; `xp`: window
   `level`, dims `level` and `quest`; `run`: window `session`, dim `instance`; `boss`: window `event`, dim
   `encounter`) are `held` with the rule `unmapped`. A `level` is inside 1 to 100 by then,
   since the bounds run first, and the read of Scarlet's rows leaves out a dimension above 2,147,483,647, which the
   database cannot bind as an integer.
2. A character-scope `life` claim is `held` (rule 6).
3. A claim equal to one of another linked character is `superseded` (rule 4) unless its character is the one that
   counts it: the one with Scarlet rows beside the claim, else (for `boss`) the one with a session that has a combat
   part within 60 s of it, else the lowest id. The claims it moves stay known to
   steps 4 and 5, so that the claims they were one record with are decided with them.
4. Dated claims of one origin with equal dims that overlap collapse into one (rule 5, second sentence): the claims
   are taken by end, start, store and dims, latest first, and each one with equal dims overlapping a winner already
   taken loses to it.
5. For `kill`, `xp` and `run`, each claim left goes through its own rule (3L, 2Q, 3R; `boss` goes with the events
   of step 6): none has a second origin, so
   there is no rule 5 across origins, and none has a time to assign rows by. For fishing, per
   origin, highest rank first, Scarlet's rows are assigned to the claims left and settled across the seams between
   neighbouring claims (rule 3). Then each claim in turn: a
   claim that overlaps counted or residual claims of a higher rank by more than 60 s and is covered by them is
   `superseded` (rule 5); an origin that stamps with the server's clock goes through rule 1; a claim they cover in part
   counts the rest (rule 5); every other claim goes through the arithmetic of rule 3.
6. Events are matched last (rule 2).

The server runs it kind by kind in the queued job `ReconcileCharacterClaims`, or by hand with `php artisan
addons:reconcile {character?}`, after any decode of the character (its sessions and its `counts` parts), any removal of
a group or of everything, a ruleset merge, the link of an install to an account and a plausibility change. A
plausibility change happens only inside a decode, which writes `sessions.counted`. The job reads its inputs, runs
`scarlet-part` outside any transaction, then takes the locks of the characters it read, lowest id first, reads the
inputs again and writes only when they are the ones it decided on; otherwise it decides again, three times at most. A
claim row is written only where a column differs, so a second run changes no row. The scheduled outdated pass queues a
reconcile on its own, without a decode, for a character whose `addon_days.reconcile_version` is older than the rules
or null. `RECONCILE_VERSION` is 7: the `boss` kind arrives with it (6 brought the rules for `kill`, `xp` and `run` and
the equal-dims collapse), every character is decided again once, and no fishing, `kill`, `xp` or `run` verdict changes
(every other claim is keyed on its kind).

Every write that can change a verdict nulls `addon_days.reconcile_version` of the character and of the characters
linked to it in its own transaction: the store of a decoded session or of a day of `counts` parts, `RemoveGroup`,
`RemoveEverything` (for the characters linked to the removed ones), the link of an install and a ruleset merge. The
dispatch after the commit is the fast path and the outdated pass the guarantee, so a worker or request that dies
between the commit and the dispatch leaves the version null and the next pass decides again. The reconcile stamps the
version under the same locks that it writes the verdicts with, on the days of every character it decided and of the
one it was asked for, so a character whose day holds no claim (every line of it skipped) is stamped once and a pass
with nothing changed queues nothing. A write nulls the days of the characters it names whether or not they hold claims.
A page reads a claim only while its character has no null version.

Each claim stores `status`, `counted` and `evidence`, the `ruleset_id` and `counted_ok` of the session that holds the
window's end (else the nearest session in time), and the `level` and `zone_id` of the last Scarlet row assigned to it
(null when none is). A `kill` or `xp` claim stores its `level` dim instead, with a row or without; `sharedLevels`,
`killsAssigned` and the rows beside a claim for rule 4 read it. The evidence is a JSON object that always holds `rule` (1 to 7, `bounds` or `unmapped`) and
`diff`, the claimed minus the counted amount per metric, so that claimed = counted + diff for every metric. It adds
what the rule used: `rows` (`n`, `first` and `last` in epoch milliseconds, `looted`, `items`; for rule 3L `n`, `level`
and `unleveled`, the rows at the claim's level and with none; for rule 2Q `n` 1 and `quest`), `quest`, `scarlet` and
`claims` (rule 2Q: the quest id, Scarlet's turn-ins of it and the claims of it), `with` (the key of the
claim it lost to, and for rule 4 the name of its character; for rule 5 across origins the keys of the higher
claims in a list, with `minus`, their share of it per metric), `same_origin`, `origin`, `catch_started`, `row`,
`overlap`, `offset_ms` and `why`.

| Status | Counted | When |
| --- | --- | --- |
| `counted` | whole | no Scarlet row and no higher-ranked claim falls in its window |
| `residual` | part | Scarlet's rows, or the claims of a higher-ranked origin, cover part of its window |
| `superseded` | 0 | Scarlet's rows, a higher-ranked origin, the same claim on another character, or another claim of its origin cover it; the evidence names which |
| `held` | 0 | an event with no matching Scarlet row inside a Scarlet session that recorded rows of its kind (a `boss` event: within 60 s of a session that has a combat part); a claim no rule maps (a kind with no row source, an origin outside the rank list, an unknown metric); a lifetime of one character (rule 6); an `ff` claim with Scarlet rows near it and none assigned (rule 1) |
| `rejected` | 0 | it fails its bounds: an amount that is not a whole number from 0 to 9e15, a window that ends before it starts or starts before 2019-08-26 (before the addons existed), a window that ends more than a day after the clock, landed above casts, `casts - unknown` above the window's seconds / 2 + 1; a `level` dim outside 1 to 100, more than 100,000 `kills` in a level claim, more than 1,000,000 `xp` in a quest claim, a `run` claim of any count but 1 |
| `reference` | 0 | an account-scope claim: shown on the account page and checked as a ceiling, never added to a character |

Rules, in order:

1. **Clock.** Scarlet stamps with the PC's clock. `fl` session times and `mc` use the same clock and need no offset
   (within 2.5 s on the owner's data). `ff` stamps with the game server's clock; the distance is that PC's clock
   error, unmeasured on the owner's data. Until Scarlet's `S` line carries the server time, an `ff` claim counts only
   when no Scarlet row of the kind lies within 24 hours of its window. Nearer than that it is `superseded` when rows
   are assigned to it and `held` when none are, never `residual`. An event origin takes its offset per character from
   the pairs that match, never a constant per origin.
2. **Events** match one to one with an unused Scarlet row of the same key (npc, item) within the origin's tolerance.
   Matched is `superseded` with the row it matched. No mapped origin writes item events yet (`nf` writes boss events,
   2B), so this is built and not measured: the tolerance is a provisional 2 s around an offset searched within 60 s (per origin, the median offset
   of the pairs that matched). An event that names no item is `held`, as is an unmatched one that falls inside the
   span of a Scarlet session that recorded rows of the kind; any other counts.
   **2B, boss claims (`boss`).** A `boss` claim is one kill of one encounter at one second. The key is the encounter
   id and Scarlet's rows are the character's `boss_kills` (docs/ROWS.md), counted or not; the offset, the 2 s
   tolerance and the one-to-one match are those above. An unmatched claim within 60 s of a session of the character
   that has a combat part, from the session's start to its end and not from its first to its last kill, is `held`
   ("Scarlet recorded this session and has no kill of the boss"), by the claim's own time and not the offset's; any
   other counts 1. A session decoded before the current decoder version has no `boss_kills` rows, but its span exists,
   so its claims are held until the re-decode writes the rows that supersede them. A kill is also an XP kill and a
   `K` row, so it is a `boss` claim and never a `kill` claim, which would meet the `kill` claims of `rxp` and add to
   the Kills figure.
   **2Q, quest claims (`xp`).** An `xp` claim is one turn-in of a quest, and Scarlet's rows are matched to it by quest
   id, never by time: a character is one name, so both lives and every ruleset share one pool, and a one-to-one match
   cannot add. Per quest id Scarlet holds m turn-ins, the larger of its `quest_events` count (`turned_in`) and its
   `xp_gains` count (source `q`, the quest as `source_id`). With n claims for the id, the n - m claims with the smallest
   `xp` are `counted` whole (ties: the earlier `to`, then the store that sorts first) and the others are `superseded`,
   each with one Scarlet row as evidence (`rows` with `n` 1, in time order); with m at or above n all are
   `superseded`. Then the turn-ins with no quest id (the client hid it), from `quest_events` or `xp_gains`, whichever
   holds more, supersede as many of the claims that would otherwise count as they can be matched to one to one, a row to a claim at its level or the level below (any
   level when the row has none), and of the sets that size the one with the most `xp`: the turn-in that levels a
   character up is booked at the new level by Scarlet and at the old one by RXP, so a row can fit two claims and the
   match takes the claims by `xp`, largest first, and moves a row to another claim that fits when a later claim needs
   it. That is the most XP Scarlet's rows can cover, the worst case for what Scarlet already holds. A repeatable
   quest turned in twice, claims of 300 and 500 beside one Scarlet turn-in, counts 300 and Scarlet's 500: 800.
3. **Dated claims against Scarlet.** Each Scarlet row is assigned, per origin, by its `at` (the cast start) to the
   claim whose window contains it. A row in no window goes to the claim whose nearer edge is closest, within 60 s; at
   equal distance, to the claim that starts later. Seams: a window's edges are whole seconds and Scarlet's clock runs up
   to 1 s behind, so a cast within 2 s of a stop can be assigned to the neighbouring claim. For two consecutive claims
   of an origin: a claim is over when it holds more rows than its `casts` minus `unknown`, or more looted rows than its
   `landed`, and under when it holds fewer. For each metric the smaller of one claim's excess and the other's shortfall
   is what the pair counts twice. While the fewest rows at the seam, within 3 s of the other's window, can move to the
   other claim and lower that sum over both metrics, they move (the rows between them go too, so the ranges stay
   disjoint). Without it a stop and a cast 1.2 s later, as a stop-and-cast macro makes, counts a cast twice, and a
   looted one also its landed and items. With no row assigned, the claim is `counted`, unless every cast of
   it is `unknown` (and it names no landed or items) and its window lies inside a Scarlet session that recorded rows
   of the kind: Scarlet recorded the window and dropped those casts as cancelled, so the claim is `superseded` with the
   session's first and last row as evidence. Otherwise, for fishing:
   - casts: the claim's `casts - unknown` is at most the rows Scarlet keeps when it saw the whole window, because
     `unknown` holds the cancelled channels Scarlet drops. Counted casts = `casts` x the share of `casts - unknown`
     that the assigned rows do not cover.
   - landed: counted = `landed` minus the assigned rows whose `looted` is true. A row whose `looted` is not true
     subtracts no landed, whatever the reason; the decoder writes it false in the sessions of 2026-11-20 that read
     no loot windows, so their landed and items stay with the claim.
   - items: counted = `items` x counted landed / `landed`. Items follow landed so that a catch booked across a session
     seam is not added on both sides.
   - A claim without `casts` (a session a catch started) holds items of the last cast of the claim before it. It
     counts them unless a Scarlet row whose `looted` is true is assigned to it or is the last row of the claim of its
     origin that ends within 60 s before it starts; then it is `superseded` with that row as evidence. A row that was
     not looted shows only that Scarlet saw the cast, not the items, so those stay with the claim.
   - `superseded` when every counted amount is 0, else `residual`. The evidence holds the assigned rows (count, first
     and last time, looted, items) and the difference between claimed and counted per metric.
   Another kind maps its own anchor metric here in the same way before it ships. The seams and the cancelled-in-session
   test above run for fishing only, since every fishing claim is a `session` window with empty dims and no other
   claim is.
   **3L, level claims (`kill`).** Scarlet's count at the claim's `level` plus its count with no level is assigned to
   it. Counted `kills` = max(0, claimed - that count): `counted` when Scarlet has no row, `residual` above 0,
   `superseded` at 0. There is no time window. RXP counts only kills that gave XP and Scarlet every kill, and a
   null-level row subtracts from every level, so a half-seen level counts less than the truth, never more. A recreated
   character of the same name loses its first life's RXP kills where Scarlet recorded the second life at the same
   level: a cost, never a double count. The evidence holds `rows` with `n` (the count assigned), `level` and
   `unleveled`.
   **3R, runs (`run`).** Claims of one `instance` are chained in `from` order while the next starts under 2,400 s after
   the previous ends (Scarlet joins runs at 30 minutes from leave to entry, and FDJ's start is the first kill, so 40). A
   chain is `superseded` whole, with the Scarlet runs as evidence (`rows`: `n`, `first`, `last`), when any joined
   Scarlet run of its instance overlaps `[from - 600 s, to + 5 s]` of a member, or any Scarlet dungeon run of any
   instance overlaps a member's unpadded `[from, to]` (one character is in one instance at a time, so this guards the
   assumption that FDJ's `map` is Scarlet's `instance_id`). Otherwise its first member is `counted` 1 and the others
   are `superseded` with the first's key (`same_origin`, rule 5). A Scarlet run supersedes every claim it overlaps; `run`
   has no `residual`. FDJ does not store the entry, so with no Scarlet run two wings whose first kill came more than 10
   minutes after the entry can be 2 runs where Scarlet's rule would say 1, and two claims of one instance that start
   41 minutes after the previous one's end are 2.
4. **Between characters.** A character-scope claim that equals a claim of another character of the same account in
   origin, kind, window, `from`, `to`, dims and amounts (the store is ignored, events are included) is one record read
   from two folders (a restored backup, a copied folder). It counts on the character that holds the most Scarlet rows of
   the kind beside the claim, and on the lowest id among those that hold as many (among all when none holds any).
   Beside the claim is within 60 s of its window for fishing, and for the other kinds the rows its own rule reads:
   the kills at its level and with none, the turn-ins of its quest and the ones with no quest id that fit its level
   (the larger count of the two tables), the runs that overlap it. Every character counts its own rows and the others'
   the same way, once each. It is `superseded` on the others, with that claim and its character as evidence. The lowest id alone would count a copied folder's history
   twice whenever the copy was uploaded first: its claim counts on the copy and the original's rows count beside it.
   The lowest id among those that hold rows would do the same beside a character that holds more of them: with 2 rows
   of its own in the window on the copy and 50 on the original, the copy counted 48 casts beside the original's 50
   rows. Characters are of one account when they share a game account,
   or an install that uploaded both, and so on transitively among the characters that hold claims. A decode or
   removal that adds or removes such a claim or the rows beside it reconciles the other characters too, locked lowest
   id first. A claim moved to another character stays part of its record on this one. A dated `level` claim with the
   origin, store and dims of a claim moved away is `superseded` (rule 5, `same_origin`, with the moved claim as
   evidence), since a level read under two `to` values is one level whichever character holds the first reading. A
   chain of runs (3R) with a moved member and no Scarlet run beside it counts nothing here: its other claims are
   `superseded` (rule 5) with the moved claim's key, and the character that holds the record counts the run. Without
   both, one record cut in two by rule 4 counted on two characters: the original's later reading of a level, or its
   third wing, beside the copy's. The cost: a character's own run that starts under 2,400 s after a run rule 4 moved
   away is lost with it. By 3R they are one run.
5. **Between origins.** A fixed rank per kind (fishing: `fl` above `ff`). A claim whose window overlaps counted or
   residual claims of a higher rank by more than 60 s counts what it claims minus what they claim in the time they
   share with it, per metric, floored at 0: each higher claim gives its amount times the overlap over its own length,
   rounded half up, so a higher claim that reaches far past this one takes only the share it covers. It is
   `superseded` when that reaches 97.5% of it in every metric (provisional until an `ff` overlap is measured). A claim
   that overlaps only the last minutes of a long one keeps the rest, which a whole supersession would lose, and a
   short claim that straddles two long ones takes a share from each. An origin that stamps with the server's clock goes through rule 1 when it is not covered. Two claims
   of one origin and one character with equal dims whose windows overlap, or whose ends are equal, are one, whatever
   their stores: the later end wins, then the later start, then the store that sorts last. The others are `superseded`
   with its id. A level is claimed once per store: two `level` claims of one origin and store with equal dims are one
   whatever their windows, since a level read under two `to` values (a zone change, a second PC) would otherwise
   count twice. Claims whose dims differ are never one: the quests of a level, or the levels whose `to` are equal.
6. **Lifetime.** No mapped origin has a character-scope lifetime. A `life` claim with scope `c` is `held` until an
   origin maps one and this rule is written with its measurement. The undated term is empty until then.
7. **Account scope** is `reference`. Per store, the audit compares its latest read with Scarlet's rows plus the
   counted claim amounts of its characters inside `[from, to]`, and lists a sum more than 2.5% above it as a note,
   never a violation (Mastercraft ran 1.2% below the sum of the per-character addons; a character also played on
   another PC, or with Mastercraft off, honestly exceeds it). It does the same for a herb or ore read, its `attempts`
   against the characters' `gathers` rows of that kind; a kind the account page has no figure for (`kill`, `run`,
   `xp`) is never compared.

On the owner's fishing data this gives Scarlet's 343 casts, 295 landed and 316 items, plus 0 casts, 39 landed and 40
items from the two Fishing Log sessions before Scarlet read loot windows: 343, 334 and 356. With a Scarlet session
withheld, its claim counts whole; releasing the session moves every total by exactly the stored differences
(*measured*: the arithmetic of rule 3 run over R0's assignment of rows to the 12 sessions). Where only an addon saw a
trip, its casts include the short cancelled channels Scarlet drops: 23 of 366 (6%) on the owner's data.

Proven through the real upload (2026-11-22, `node e2e/boot.mjs -- node e2e/addon-counts.mjs`: an invented character
whose 12 sessions carry R0's rows per session, one `counts` part per day with the 12 Fishing Log sessions and two
Mastercraft reads): the totals are 343, 334 and 356; with the 224-cast session withheld, 347, 334 and 359, and 343, 334
and 356 again, to the hash, once it arrives; with no Scarlet rows (Professions removed) every claim counts whole,
366, 334 and 360. The scheduled outdated pass (`ingest:redecode --outdated`) decides every claim again from emptied
columns to the same hash and stamps every addon day. A second character of the same install that uploads the same
counts has its 12 character-scope claims `superseded` by rule 4 with the first character named, its 2 account claims are
`reference`, and the first character's hash does not move, with the twin there and after its parts are gone. On the
owner's data the second cast of session 8 starts at 00:13:14.50, inside the session's window; its loot arrives 9.4 s
after the stop. The Fishing Log booked its landed to session 8 and its 3 items to session 9, rule 3 assigns the row to
session 8, and both claims count 0 (*measured*: the binary on the real rows, and the proof uploads session 8 with
those instants).

The same lane holds one invented character per case a verdict can get wrong, each with the totals its history has
(2026-11-22, 58 checks): a cast 0.8 s after a stop and one at the stop, each beside a claim that began 1 or 2 s later,
make 20, 20 and 20, not 21 (seams); a session uploaded in halves counts 13, 10 and 13 beside Scarlet's 10, 10 and 13
(12.5 rounds up), then 20, 20 and 25 with the hash of the whole upload; a claim a catch started beside 3 rows that were
not looted counts its 3 items, 3, 3 and 5 in all; an `ff` session of 7200 s whose last 600 s a `fl` session covers is
residual 460, 414 and 432, 500, 450 and 470 in all; 3 cancelled casts inside a Scarlet session count nothing and the
same claim outside any session counts 3 (7, 4 and 4 with Scarlet's rows); two characters with the same counts and no
rows count once on the lower id, the twin uploaded first (366, 334 and 360), and once the rows arrive on the higher id
the counts move there (343, 334 and 356, the lower id superseded); two installs of nobody's account each count their
own history, and linking both installs to one account supersedes the twin's claims with no new upload. The lane waits
for the character to have no null `reconcile_version` and the rows and claims it uploaded, and compares hashes only
after that.

The same lane holds one invented character per case of the kill, quest and run rules, each with a Scarlet session and
one `counts` part uploaded through the real API (2026-11-22, 71 of the lane's 173 checks; `node e2e/boot.mjs --
node e2e/addon-counts.mjs levels` runs only these). The totals each history has:

- Levels. 120 kills claimed with no Scarlet row count 120. With 100 Scarlet kills at no level beside a claim of 150, the
  total is 150 (100 and 50 residual); 60 at the level beside 100 is 100 (40 residual); 130 beside 100 is 130
  (superseded). Two levels whose `to` are equal, one begun on the sentinel (`from` = `to`), both count, 50 and 70:
  120. One level read twice under one store with `to` an hour apart is 40: the later read counts, the earlier is
  superseded by rule 5.
- Quests. Four claims of one level beside Scarlet's turn-ins of two of them (one booked a level above by the level-up)
  are 3,200: Scarlet's 1,600 and the two others, 700 and 900. The same with the `quests` group withheld, so that only
  `xp_gains` hold the turn-ins, is 3,200. A turn-in with no quest id, 900 at the new level, beside claims of 500 and
  900 at the old one is 1,400, and still 1,400 with the `quests` group withheld, so that the turn-in with no quest id
  is only an `xp_gains` row. Two such turn-ins, 400 at level 9 and 500 at level 10, beside claims of 400 at level 8 and
  500 at level 9 are Scarlet's 900. A repeatable quest claimed at 300 and 500 beside one Scarlet turn-in of 500 is 800.
- Dimensions above 2,147,483,647. A kill claim of level 3,000,000,000 (rejected) and a quest claim of quest
  3,000,000,000 (held) beside a good kill claim of 30 and a fishing claim of 10, 8 and 8, on an install of their own,
  count 30 kills, 0 XP and 10, 8 and 8, and the character's addon day carries the reconcile version. A run claim of
  instance 3,000,000,000 beside a Scarlet run is held, 1 run in all, and the audit runs.
- Runs. A run whose first kill is 433 s after Scarlet's entry is superseded by Scarlet's run, 1 in all, and so is one
  of an instance Scarlet does not have where Scarlet has another run at the same time. Two claims 41 minutes apart
  under one joined Scarlet run are both superseded, 1. With no Scarlet run, two claims 39 minutes apart are 1 and two
  claims 41 minutes apart are 2; one claim alone is 1. An instance entered, left, entered again 15 minutes later and
  left by a direct move to another dungeon, with a claim of the last stay, is 2 runs in all (Scarlet's two), not 3: the
  run ends at the entry of the next one, not where its time inside adds up to.
- Two characters of one install with the same claims, one with no Scarlet rows: its three claims are superseded by rule
  4 and name the other, which counts 50 kills (20 are Scarlet's, 30 residual), 300 quest XP and 1 run beside its rows.
- One record cut in two by rule 4, the copy (lower id) uploaded first and the original holding the Scarlet rows. Two
  wings 35 minutes apart on both, the original's Scarlet run beside the second only: 1 run, not 2. Three wings 20
  minutes apart on the original, the copy holding the first two and no Scarlet row anywhere: 1 run, not 2. A level
  read under two `to` values an hour apart on the original, the earlier reading on the copy: 40 kills, not 80. A
  turn-in with no quest id, 900 at the claim's level, in the original's rows beside a claim of 900 on both: 900, not
  1,800.
- Boss claims (`nf`, window `event`) of 13 characters, each with its total and its verdicts: a Scarlet `B` 0.5 s after
  the kill, and a kill with only a successful `E` end, are `superseded` (rule 2) and add 0, and the run's `bosses` is
  1. A wipe (an `E` end with success 0 and a `B` at the same second) and the kill 4 minutes later give one `boss_kills`
  row, and the claim of the kill is superseded. A `B` with no encounter id 1 s after a successful `E` end is one row
  with the `E`'s id and the claim is superseded. A claim inside a session that has a combat part and no kill of its
  boss is `held`, as are claims 120 s before and 200 s after the one kill of a session and one 30 s after the session's
  end; one 100 s after it, and one 3 hours after, count 1. Two characters of one install with one claim: with the row on
  the higher id, the lower is superseded by rule 4 and the higher by rule 2 (1 boss in all); with no row anywhere and a
  combat session only on the higher id, the lower is superseded by rule 4 and the higher holds it (0). An encounter id
  above 2,147,483,647 is `held` (`unmapped`) and a claim of 2 bosses is `rejected` (`bounds`). With the combat group
  removed the claims no row or session holds count 1 each, and restored every character has its hash again.

The audit passes with every one of these characters held at once, reconcile from blank columns decides all of their
claims again to the same hash, and a second reconcile changes none. The fishing cases of the lane keep their verdict
hashes (every claim, status, counted amount and evidence, without the reconcile version) at versions 6 and 7: 39 of 39
equal to the ones the same lane gave when these rules first ran, and 38 of 38 equal to the ones it gave at version 5
(the herb and ore case came after it). At version 7 all 72 hashes of the cases that existed before the boss cases, and
the 15 of the decoder's boss kill cases, equal the ones the lane gave at version 6.

### Reading

- Scarlet's fact tables and rollups do not change. A total that includes addon data is three terms, each one query:
  Scarlet, addon dated (by the UTC day of the window's end) and addon undated (lifetime). A chart with a time axis has
  no undated term.
- Rates, medians, hour of day, heat, trips, waits, lures, poles and skill-ups per cast read Scarlet's rows only, and a
  page that shows them beside a total that includes addon data says which is which.
- Leaderboards read Scarlet's rows only, until the owner decides otherwise.
- A public figure split by origin is shown only when each side passes the character threshold, or when Scarlet's side
  has no character at all, which gives nothing away; a player's own pages always show the split.
- The flag. `ADDON_COUNTS_PAGES` (`scarlet.addon_counts_pages`, true unless the environment sets it to false) switches these
  reads on for the fishing page, public at `/professions/fishing` and the player's own at
  `/account/professions/fishing`, and for the Kills and Quests tiles and the boss count of the combat chapter of a character page. Only the web controllers read it:
  with it off no page reads `addon_claims`, and the public API never does. On since 2026-11-22, after the owner's 38 Fishing Log claims reconciled in production to the verdicts the design predicts; `ADDON_COUNTS_PAGES=false` turns it off.
- What a page reads. The terms are the `counted` amounts of character-scope `fishing` claims whose status is `counted`
  or `residual`. Dated are the windows other than `life`, undated the `life` windows, one query each. A claim is read
  only while its character has no `addon_days` row with a null `reconcile_version`, so a character whose claims
  reconcile has not decided again adds nothing. A claim with no ruleset (its character has no session) is missing from
  a page narrowed to a ruleset or a server.
- The fishing page. A table of casts, catches and fish gives Scarlet, From addons and Total: `casts`, `landed` and
  `items` of the claims against Scarlet's attempts, looted attempts and the quantity of the item rows that did not
  come out of a container. The head counts the total casts. The figures, ends, waits, hours, trips, poles, lures,
  creatures and the board stay Scarlet's, and the table's columns say which is which. The page has no chart over time,
  so it has no per-day term.
- The threshold. The addon term is read only when at least the scope's threshold of characters have a counted claim in
  it (the larger of the dated and undated counts, never their sum). Under it the page adds nothing, and does not show
  the split alone either: the public API gives Scarlet's figure, and the total would give away the difference. A
  player's own pages have a threshold of 1. Scarlet's side is under the threshold in two ways. With some characters
  under it (1 to threshold − 1), the page adds nothing, as above. With none (no Scarlet fishing row in the scope), there
  is no figure of Scarlet's to give away, so the addon term is shown under the addon side's own threshold.
- A scope whose fishing is only in addon claims. The fishing page shows its table with Scarlet at 0, From addons and
  Total equal, and its head counts the total casts and the characters the claims belong to. Every Scarlet-only figure
  (rates, medians, hours, trips, waits, lures, poles, heat, standings, the board) shows its normal empty state: the
  figures show a dash and the modules that have no rows are not drawn. The note that Scarlet has recorded too little
  does not show beside a table of numbers. A new player's history in an addon is part of the totals from the first
  upload, public pages (under the `scarlet.min_characters` rule above), the account's own page and the character page.
- The account page. `/account` shows, for the signed-in account only, each account-scope `life` claim once per
  origin, store, kind and dims, at its latest read, under a heading by kind: "Mastercraft lifetime fishing" (the addon's
  casts, catches and fish), "Mastercraft lifetime herb gathers" and "Mastercraft lifetime ore gathers" (its attempts).
  Each shows the read's `from_at` and `to_at`, and under it what Scarlet's rows plus the counted claims of the
  characters of the account that carry the read add up to inside `[from, to]`, the sum of rule 7 and of the audit
  (`SumScarletAndClaims`). Scarlet's rows are picked by kind: fishing's `gathers` (casts, those looted as catches) and
  `gather_items` (fish), and for herb and ore the characters' `gathers` rows of that kind, one attempt each. A kind the
  account page has no figure for (`kill`, `run`, `xp`) has no figures and no note, and the page does not show it. A sum more
  than 2.5% above a figure is written under the table as a note, for herb and ore as for fishing. A read is left out
  while a character that carries it has a null reconcile version, and the flag above switches it off with the other
  reads. The public API and the public pages never read it.
- The character page shows no fishing term and no dungeon run term: it has no Fish caught tile, and the `fdj` run
  claims reconcile and audit but add nothing to a run count it draws. An addon's casts and catches reach only the fishing
  pages above.
- Kills, quests and boss kills on the character page (`AddonCharacterTerms`, `CharacterOverview`'s `addonCounts`).
  Three terms, one query each, over the character's character-scope claims, read under the same rules as the fishing
  pages (the flag, the null reconcile version, the owner or a threshold of 1; a character-scope read has no other
  threshold). The three are read on each request, never through the rollup read cache, like the Scarlet terms beside
  them: a decode whose reconcile moves a kill from a claim to a Scarlet row never shows it on both sides. The Kills tile adds the counted `kills` of the `rxp` `kill` claims that are `counted` or `residual`.
  The Quests tile adds one for each `rxp` `xp` claim that is `counted`: each is a turn-in Scarlet did not record, and
  the claim's XP adds to nothing, since the page shows no quest XP total and no figure here reads `quest_events.xp` or
  `xp_gains`. Each tile carries its total in `data-count` and marks nothing as added: no "From addons" text and no
  "since" label. The boss count is the second figure of the dungeon line of the combat chapter ("N runs · M bosses"):
  the character's `boss_kills` rows with `counted` true (one query, `CharacterOverview`'s `bossKills`, read with the
  flag off too) plus the counted `bosses` of the `nf` `boss` claims that are `counted` or `residual`. The line is drawn
  only when the character has a Scarlet dungeon run, so a character with boss claims and no run shows no boss count;
  N and the runs with no deaths stay Scarlet's. The per-run "N bosses" of the run list stays Scarlet's distinct count,
  and the feats that read `sum(bosses)` (Vanquisher and the role boss feats) stay as they are. Everything else stays
  Scarlet's rows only: the leaderboards, the public stats and ruleset pages, the per-level charts (XP by level, time
  per level), XP per hour, the sessions table, the quest
  and kill lists, the week's figures, rates, and the public API. With the flag off these claims are not read either.

### Checks

`php artisan addons:audit {character?}` runs these as SQL over the stored columns, never by running reconcile again,
prints per character and kind the table that explains the total (one line per status, with its claims, what they
claimed, what counts and the rule most of them name, then Scarlet's own term and the total), and fails on any
violation. Scarlet's own term is per kind: for fishing its attempts, looted attempts and item quantity; for `kill` the
`kills` rows with `player` false; for `xp` the larger of the `xp` of its `quest_events` turn-ins and of its `xp_gains`
of source `q`, since the groups of the two can be on apart; for `run` the joined runs. It runs on demand; a schedule that logs breaches comes with the first page that reads statuses. Checks 1
to 5, 8, 9 and 11 run now. Check 6 runs in `e2e/addon-counts.mjs` with the flag on (its default), which compares the
terms on the fishing pages and the character page (the Kills and Quests tiles and the boss count of the dungeon line) with the totals read from the database. Check 10 is the rule of the
read above. Check 7 is the comparison of the same pages with the flag off before and after a change, which
`ADDON_PAGES_DIR` keeps.

Besides the numbered checks it prints the claims and summed amounts per character, scope and kind, and holds the
checks that need no status: every claim has a carrying part and takes the amounts of the one whose id sorts highest (a
note lists claims whose parts disagree), no character holds one key twice, and no text field names a player but the
character (check 9).

1. Every claim has exactly one status; claimed = counted + superseded + held + rejected + the stored differences.
2. 0 <= counted <= claimed; `superseded`, `held`, `rejected` and `reference` count 0. A `rejected` claim may claim a
   negative amount, so it only has to count 0.
3. Every `superseded` and `residual` claim names its evidence. A claim superseded by rule 2Q names one Scarlet row
   (`rows` with `n` 1), and one superseded by rule 2 or 2B names its row (`row`).
4. No Scarlet row is assigned to two claims of one origin: the assigned ranges of a character and origin are disjoint,
   they name no more rows than Scarlet holds, each range holds at least the rows it names, and a range lies within 60 s
   of its window. The kinds without a time to assign by hold it as follows.
   - `kill`: no two claims of one origin and store that count or are superseded by rows share a level, none of them
     shares a level with a claim rule 4 moved to another character, the count assigned to a claim equals Scarlet's
     count at its level plus its count with no level, and its counted kills are the claimed minus that count, floored
     at 0.
   - `xp`: per character and quest id, the `counted` claims number at most the claims minus Scarlet's turn-ins of it,
     the `counted` XP is at most that of the claims with the smallest `xp`, as many as the claims minus Scarlet's
     turn-ins, and no Scarlet row is the evidence of two claims.
   - `run`: no `counted` claim has a joined Scarlet run of its instance overlapping `[from - 600 s, to + 5 s]` or a
     Scarlet run of any instance overlapping its unpadded `[from, to]`, and no two claims of one instance are under 2,400 s apart when one is `counted` and the other is `counted` or was
     moved to another character by rule 4.
   - `boss`: no `boss_kills` row is the evidence of two claims, and no claim is `counted` within 60 s of a session of
     its character that has a combat part.
5. No two counted or residual dated claims of one character overlap by more than 60 s across origins, except a
   residual of rule 5, which counts only what the higher claims do not cover, or at all within one origin with equal
   dims: the quests and the levels of one origin share windows by design, and are told apart by their dims.
6. Every page total equals Scarlet + addon dated + addon undated, and every breakdown sums to it with the unknown
   bucket.
7. Scarlet's row counts and rollup sums are the same before and after each ship of this work.
8. The account notes of rule 7 are listed (a note, not a violation), and so is each claim assigned more looted rows
   than its `landed` (rule 3, seams), and the `boss` claims held beside a session already decoded at the current
   version, per character and encounter id: they measure whether the addon's encounter id is Scarlet's for a boss
   Scarlet has no kill of.
9. No text field of a claim holds a `First-Last` name other than the character's own.
10. No public bucket shows a per-origin figure from fewer characters than the threshold.
11. No dated claim is counted or residual on two characters of one account with the same origin, kind, `from`, `to`
    and amounts, and no such claim is superseded by rule 4 on a character that has a Scarlet row within 60 s of it
    in favour of one that has none. For `kill`, `xp`, `run` and `boss` the rows beside the claim are the ones rule 4 names, and
    the claim is not superseded on a character that has more of them in favour of one that has fewer.

The rest is proven on a copy of the owner's data under an invented name, through the real companion and the real
upload, before any page reads a claim: importing twice changes no row, addon parts first or sessions first give the
same hash, a wiped or truncated addon file changes nothing, a withheld Scarlet session moves totals by the stored
differences, a group removed and restored gives the same hash, two installs of one account give no claim twice, and a
Scarlet-only rate is the same before and after.

## Data model

Three layers. Only the first is the truth; the other two can be rebuilt from it.

**1. Parts, stored once.** `parts(id bytea primary key, character_id, session_start, group_key, lines, raw_bytes,
body bytea)`. `body` is the part text, zstd-compressed by `scarlet-part`, kept out of line and never recompressed by
PostgreSQL. A part belongs to one character; the same id uploaded again is a no-op. `part_claims(part_id, install_id)`
holds the installs that listed each part (rows go with the part or the install).

**2. Decoded facts, TimescaleDB hypertables.** One decode of a session reads all of its parts, merges them by time,
carries the context forward the way FORMAT.md describes (zone, level, instance, group, loot rule) and writes rows.
Decoding a session first deletes that session's rows, so it can run any number of times. Every fact row carries
`at, character_id, session_start, ruleset_id, level, zone_id`. The decode does not look at all the tables: the session
row keeps `fact_spans`, a jsonb object with `tables` (for each table the decode wrote rows to, the first and last `at`
of those rows in epoch seconds, widened by one second on each side, since `at` is rounded to the second) and `written`
(the second the session row was written, the same value as its `updated_at`). The next decode deletes only from the
tables listed and bounds each delete by its span, so TimescaleDB reads the chunks that cover the span and no others;
the distance measure and the plausibility flip of `counted` do the same. The spans are unknown, and the decode deletes
from every table over all time, when `fact_spans` is null (a row written before the column existed) or when its
`written` is not the row's `updated_at`: code from before the column, which a rollback can bring back, writes a
session's fact rows and its `updated_at` again and leaves the spans as they were. An empty `tables` is a session with
no fact rows. A session with no row in `sessions` has no fact rows, so its first decode deletes nothing: the fact rows
of a session are inserted only in the transaction that writes its session row, and the row is deleted only after them
(the removal of a character and the link of two characters delete the fact rows first). Fact rows put there by hand
without a session row are outside this and stay until the session row is written, its `fact_spans` set to null and
the session decoded again.

| Table | From | Group | Row |
| --- | --- | --- | --- |
| `sessions` (plain) | `S`, `ES`, `L`, `GR`, `RU`, `PB`, `XD`, `GA`, `CD`, `TP` | core | one per session: start, end, played, class, race, faction, levels, ruleset |
| `play_spans` | `S`, `ES`, `L`, `Z`, `AFK` | core | a stretch at one level in one zone: seconds, AFK seconds, instance type |
| `level_ups` | `L` | core | level reached, played seconds spent in the level before it |
| `xp_gains` | `X` | xp | amount, source (`k` kill, `d` dungeon kill, `q` quest, `e` exploring, `o` other), source id |
| `kills` | `K`, `LM`, `GP` | combat | npc, by, and the loot rule and group size in force (decoder version 10; null without a `loot` part), and `group_at`, the span of `group_spans` in force (decoder version 11; null while solo and without a `social` part), and `corpse_key` (decoder version 12; null on a line from before the key and for a player) |
| `kill_places` | `KP` | combat | where a creature died in an instance: creature, instance and the world position in tenths of yards, the creature's own place from the game's combat log or, on a client that gives it, the place the player stood (Maps, Kill places). Came with decoder version 23 |
| `deaths` | `D`, `DL`, `DR` | combat | map position, killer kind, killer creature and its id, killer level, spell, the killing blow's event and environmental type |
| `death_hits` | `D`, `DR` | combat | one hit of a death's recap, joined to its death on character, session and time: position, spell, amount, source, event, environmental type, school, health, seconds before, absorbed, resisted, blocked, flags. Came with decoder version 8 |
| `spell_casts` | `C`, `CH`, `CI`, `F` | combat | one row per spell and level the session cast: casts, cast time, casts inside fights, channel time, interrupted casts and the longest run of the spell with no other cast between. Came with decoder version 13; one row per level and the last four columns came with 14 |
| `meter_totals` | `DM`, `DP`, `Z` | combat | one row per damage meter, level and place (world, dungeon, raid, battleground): its fights' totals summed, the best single fight, the fights and their seconds, and the group's total over the fights that had `DP` lines. Came with decoder version 13; the place and the group columns came with 14; the avoidable damage meter `v` with 31 |
| `meter_spells` | `DS` | combat | the top spells the client's damage meter listed after fights, summed per meter, spell and level. Came with decoder version 14 |
| `state_times` | `A`, `AR`, `F`, `MO`, `MP`, `PD`, `PT`, `TW`, `G` | combat, movement, build | time spent in a state, by level, and the part of it inside fights: your auras, others' buffs on you, debuffs, auto repeat, totems, fights (combat), mounts and tracking (movement), pets, pet happiness and the weapons held (build). A removed group deletes its own kinds. Came with decoder version 14 |
| `item_flows` | `I`, `DI`, `C`, `CH`, `AR` | loot | units that went into or out of the bags, by item, direction, where, and for items with no place the spell cast at the time. Came with decoder version 14 |
| `class_tallies` | `K`, `D`, `F`, `C`, `A`, `TW`, `SR`, `U`, `R`, `SH` | combat | counts of sequences the class pages read: the spell of a kill, what opened a fight, what a seal or a totem came to, shape-shifts, deaths and the spells before them. Came with decoder version 14 |
| `dungeon_runs` | `Z`, `E`, `B`, `D`, `RJ`, `IX` | combat | instance, seconds, bosses, deaths, group size (the run rule of OVERVIEW.md). `bosses` counts the distinct bosses of the run's `boss_kills` rows (decoder version 15; before it only `B` lines). `run_token` is the addon's run token from its `RJ` lines, text or null (decoder version 30; null for a session decoded before it, a run with no `RJ` and a token that is not 10 characters of `a-z2-7`). `wing`, `wipes` and `subzones` (the subzones walked, in order) came with decoder version 31, which also splits back-to-back runs: an `IX` line (the instance was reset), a repeated boss kill or a kill in another wing starts a new run, where before any re-entry under 30 minutes joined the run. A session that starts inside the 30 minutes of the session before it still joins that run (the job does not read `IX`) |
| `boss_kills` | `E`, `B`, `Z` | combat | one boss kill: encounter id, name, the dungeon run it fell in, and whether it came as a `B` line or a won `E` end. One list per session from both lines, each kill once (decoder version 15). The name is filled from the `E` start line or the generated catalog when the `B` line has none, and `duration_ms` is the fight length from the `E` end (decoder version 31) |
| `boss_wipes` | `E`, `Z` | combat | one lost boss fight: encounter id, name, the dungeon run it fell in, the fight length and the lowest boss health percent left, from the units the `E` end lists. Came with decoder version 31 |
| `quest_events` | `Q` | quests | quest, accepted, turned in or abandoned, xp, copper |
| `money_changes` | `M`, `S` | economy | earned, spent, balance (transfers between own characters count as neither) |
| `loot_opens` | `LO`, `LM`, `C`, `CH`, `P` | loot | source kind and id, first read or not, loot rule, threshold, group size, what the window was read for (loot, skin, herb, ore, fish, bag or other), the item entries, the map position (decoder version 10), the span of `group_spans` in force as `group_at` (decoder version 11), the corpse key (decoder version 12) |
| `loot_drops` | `LO`, `O`, `C`, `CH` | loot | source, item, quantity, loot rule, group size, what the window was read for, the corpse key (decoder version 12). A window has one row per item, its stacks added (decoder version 10) |
| `peer_opens`, `peer_drops` | `LW` | loot | the loot windows that group members who run Scarlet read and sent: the same keys as `loot_opens` and `loot_drops` without a position, and who (a name; a pseudonym in a part built before names were sent as written), how late the message was, and the corpse key. Their own tables, so nothing that counts `loot_opens` counts them (decoder version 12) |
| `group_loot` | `LT`, `LW` | loot | what another member of the group received: kind (looted or pushed), who (a name or, in an older part, a pseudonym), their class, item, quantity, loot rule, threshold, group size, and the source of the window that member sent for the item (decoder versions 11 and 12) |
| `loot_rolls` | `LD`, `RW`, `RL` | loot | one row per player per roll: the roll's number in the session, item, who (a name or, in an older part, a pseudonym), class, roll type, number, outcome, the uploader's time to decide, loot rule (decoder version 11) |
| `group_spans` | `GP`, `GM`, `GL`, `SL` | social | a stretch in which the group did not change, with no names: size, raid, members known, their classes, roles, levels, guild mates and friends, and whether the uploader has Skinning. `kills` and `loot_opens` carry the `at` of the span in force as `group_at` (decoder version 11) |
| `group_mates` | `GP`, `GM`, `GL` | social | one row per session and other player grouped with for a second or more (decoder version 25): the name as the upload carries it, the class file, friend, guild mate and the seconds grouped. Shown to the account's owner only, in the `With` row of the Sessions page |
| `boss_loot` | `EL`, `LO` | loot | an item someone in the uploader's group received from a boss encounter: encounter id, item, quantity, receiver (a name or, in an older part, a pseudonym) and class. The notice reaches every member of the group, so each uploader has a row and a page counts a drop once: by encounter, item and a 10 minute bucket, taking the largest count any one uploader has. Corpse loot, which the client writes no notice for, adds rows with no receiver from a `LO c <npcID>` window of a boss killed in the run (decoder version 31); a page takes the larger of an uploader's notice rows and corpse rows, not their sum |
| `skill_ups` | `SK`, `SL` | professions | skill, rank |
| `skill_listings` | `KN`, `SV` | professions | the category of each skill line and the header rows of the skills list, with whether each was collapsed (decoder version 20). The character page replays them with the `SL` baselines of each session, oldest first, to tell a skill the character unlearned from one under a collapsed header (`App\Support\SkillHoldings`), naming each skill by the last name the character's own `KN` lines gave its id, else the site's most voted one; lifetime feats read `skill_ups` and still count skills reached |
| `crafts` | `CR`, `CB`, `RD`, `TS`, `SL`, `CS`, `G` | professions | item, quantity, recipe, profession, the recipe's difficulty, the skill before and whether it went up, the gap since the last craft of the profession. A lure or weapon enchant (a `CR` with no `CB` for the main hand item) is not a craft (decoder version 9) |
| `gathers` | `C`, `CH`, `LO`, `SL`, `F`, `G`, `P` | professions | one gathering attempt (fishing, herbalism, mining, skinning): seconds, whether the loot window came and its source, the skill before and whether it went up, the gap since the last attempt of the kind, the lure and pole of a fishing cast, whether the character was in combat, the map position (decoder version 9). A fishing cast cancelled under 2 s writes no row |
| `gather_items` | `LO`, `O`, `C`, `CH`, `SL`, `P` | professions | one item a gather gave, and the items of a caught container opened later (decoder version 9) |
| `path_points` | `P`, `W` | movement | map, x, y, and the mode of the `W` stretch whose time covers the point (null when none does: a stretch under a yard, a point written while standing). The mode came with decoder version 16 |
| `movement_stretches` | `W` | movement | mode (`f` running, `w` walking, `m` mounted, `s` swimming, `a` flying), yards, seconds, jumps; `jumpAt` is not kept |
| `flights` | `T` | movement | a flight path taken, from its `T 1` to its `T 0`: where it began and where it landed (map, x, y and the world `u, v` of each end) and how long it took. A flight still in the air when the session ends has no row. Came with decoder version 16 |
| `creature_sightings` | `NS` | world | npc, level, classification, type, map, cell |
| `emotes` | `EM` | social | token, one row per use |
| `auction_prices` | `AQ` | economy | a price the auction house showed: kind (`c` commodity search, `i` item search, `b` browse row), item, copper price, quantity, listings, item level, suffix, and the realm of the session. The item page reads the lowest search price per UTC day for each ruleset and realm, and a browse row only on a day with no search; no sellers or bidders are stored |
| `camp_stays` | `A`, `C`, `D`, `AFK`, `CR`, `P` | combat | one stay by a campfire (the aura Campfire Nearby): seconds, AFK, sat and tent seconds, whether Camp Benefits came, the campfire, tent and chair the character placed, crafts, a death within 300 s after, the map position. `CP` is not read: it counts the hour-long Camp Benefits buff too and overstates the time at camp (Medalink/scarlet#2) |
| `camp_benefits` | `A`, `D`, `X` | combat | one Camp Benefits aura or benefit buff held: spell, seconds, whether it was already on at the session start, whether a death took it; on a Camp Benefits row also the experience and deaths while it was held (decoder version 7; `xp` is null without an `xp` part) |
| `quest_baselines` | `QB` | quests | one read of the quests the client says the character completed: the total and the ids. The latest read's total is `characters.quests_completed`, which the lifetime quests board ranks |
| `title_baselines` | `KT` | collections | one read of the titles the character knows: total and ids. The latest total is `characters.titles_known` |
| `explored_baselines` | `EB` | world | one read of the explored overlays of each zone map. The latest count of maps with something uncovered is `characters.zones_explored` |
| `reputation_standings` | `RF` | collections | a faction's standing when it changed (decoder version 19). The latest row of each faction is the standing the character page's Reputation section draws, with the faction's name from `names` |
| `legacy_ranks` | `LN` | collections | a Legacy tree node's committed rank when it changed, and a baseline of every ranked node at login (decoder version 29): tree, node, rank before and after, spell and name. The latest row of a node is the character's rank; the Legacy tree ROI page (`/talents/legacy`) reads it |
| `instance_locks` | `IS` | combat | one instance or world boss lock line: reset time, bosses done, locked, extended. The character page lists the latest line of each lock whose reset is still ahead |
| `talent_changes` | `TA` | build | a point picked, refunded or swapped: node, ranks, the ordinal of the point in the build, the respec it belongs to |
| `talent_snapshots` | `TG`, `TA` | build | the build as ranks, tab points, build hash and loadout, one row per change of it |
| `talent_respecs` | `TA`, `TQ` | build | refunds that came together: points moved, cost, hash before and after |
| `talent_group_spans` | `TG` | build | the talent group that was active: one row when a session's first build is read (why `s`) and when the active group changes (why `w`); a span ends at the next row of its session or the session's end, which is where the play time per spec group comes from |
| `character_gear` | `G`, `EN`, `GT` | build | what a character wears, one row per character and slot (unique on both), 19 slots. Columns: `item_id` (null when the slot was emptied), `suffix_id`, `enchant_id`, `gems` (the gem ids, comma joined), `tooltip` (the game's tooltip text of the worn item as `GT` carries it, left and right text joined by ` | `, at most 1200 characters) and `at`, the time of the last line that set the row. The decoder replays a session's lines per slot and emits each touched slot's state at the session's end (row type `gear`); the store writes it only for a session that still counts after the plausibility pass, with `at` no later than the newest `parts.created_at` of the session's parts (the server's own receive time, so a client clock in the future cannot pin a row and a second decode writes the same value). A row whose `at` is newer than the stored one replaces it whole, an older row changes nothing, and on the same `at` the row whose fields sort higher (item, suffix, enchant, gems, tooltip, as a JSON array compared as text, a null before any value) wins, so sessions decoded in any order, or twice, converge; nothing is carried from one session to another. A value the session never read is null and is *unknown*: an enchant of 0 and empty gems are *known none* and are stored as read. Inside one session an old `G` line that stops after the upgrade field reads no enchant, so it cannot erase one an earlier line of the session set. A new item clears the tooltip; the tooltip is kept only while enchant and gems still match the line it was read with, or when it was read at most 2 seconds before the `EN` that changed them, since the addon writes a changed link's `GT` first and its `EN` up to half a second later |
| `character_stats` | `SC` | build | a character's latest stats, one row per character and key (unique on both). Columns: `key` (one of the `SC` keys of FORMAT.md; the decoder drops any other), `value` (double precision) and `at`, the time of the line the value was read from. The decoder keeps the last value of each key in a session, whatever the line's reason, since every `SC` value is the full current value with buffs in it, and emits one `stats` row per key at the session's end; the store writes rows only for a session that still counts after the plausibility pass, each dated no later than the newest `parts.created_at` of the session's parts (the server's receive time, which a client clock cannot move), and a row replaces the stored one when its `at` is newer, or on the same `at` when its value is higher, so sessions decoded in any order, or twice, converge |
| `hardcore_deaths` | `HD` | social | the server's notice that a hardcore character died: who, the level of the dead character, the notice text. The notice reaches every uploader online, so each uploader has a row and a page counts a death once, by who (the notice text when it names nobody), the level and the minute |
| `who_results` | `WH` | social | one row of a /who result: name, level, class file, race, zone name, guild. Stored for later pages |
| `inspected_gear` | `IG` | social | the gear of a player the uploader inspected: name and the `slot:itemID:enchantID:suffixID` list. Stored for later pages |
| `battleground_matches` | `BM` | pvp | a match that ended: instance, zone name, rated, arena, the uploader's team, the winning side, duration, result, whether it affects rating |
| `battleground_scores` | `BO` | social | another player's scoreboard row, read after the match: name, faction, class file, killing blows, honorable kills, deaths, honor, damage, healing, the objective stats. `match_at` is the end of the match (the last `BM 0` before the row), so one uploader's rows of one match share it |
| `fight_uploads` | `FT` | combatlog | one fight as one uploader's combat log saw it: its number in the upload (`fight_no`), kind (`e` encounter, `t` other), encounter ids, difficulty, group size, success, seconds, instance key, event count, name. Came with decoder version 33. Combat log fights, below |
| `fight_players` | `FP` | combatlog | a player in an upload's fight: `p`, player GUID, `Name-Surname` as the log gives it, class file, spec, level, active seconds, and whether this uploader's client wrote the log |
| `fight_loadouts` | `FZ` | combatlog | the `COMBATANT_INFO` of a player at the start of an encounter fight: 22 stats, talent picks, gear and the auras on the player at the pull, as jsonb |
| `fight_spells` | `FS` | combatlog | one player's total of one spell in one fight: kind (damage, healing, absorb, damage taken, cast), pet, amount, overkill or overheal, hits, crits, misses, absorbed |
| `fight_creatures` | `FE` | combatlog | a creature kind the group fought in the fight: creatures seen, died, damage taken from players |
| `fight_actions` | `FI` | combatlog | a player's interrupts, dispels, steals and resurrections in the fight, by spell |
| `fight_deaths` | `FD` | combatlog | a player's death in the fight: seconds in, last position, and the last up to 5 hits taken, as jsonb |
| `fight_auras` | `FA` | combatlog | a player's aura uptime in the fight: type, spell, seconds, applies, highest stack |
| `fights`, `fight_sources`, `fight_combatants`, `combatants`, `combatant_votes` (plain) | none: made from the `fight_*` rows above | combatlog | the canonical layer: one row per real fight however many uploaders saw it, the map from each upload's fight to it, the upload each player's figures are taken from, and each player of the log by GUID. Rebuilt by `ReconcileFights`, never by the decoder (Combat log fights) |

Game reference tables, the same for every uploader: `items`, `zones`, `recipes` and `recipe_reagents` (`RQ`: what a
recipe makes and needs) and `spells` (`SI`, `SD`: icon id, cast time, ranges, costs, passive, description). Every
field of a row is a vote (`shared_votes`, written by `VoteSharedRows`). A row is first written as the session that
reached it read it. After that its served value of a field changes only when another value holds strictly more
voters than the served one; a tie keeps the served value. A voter is an account, or an install that no account is
linked to, so one person's installs count once; the voters of a decode are the installs behind its character, each
with its latest value of a field (the value of the newest session that cast its vote, `shared_votes.session_start`, so
a redecode of an older session leaves it alone), and an install may change or add `scarlet.ingest.shared_votes_per_install_day`
(50000) vote rows a day. A row that had no votes when the first one reached it is backed by one voter that is none of
the installs, so a single install that disagrees ties it. After a game patch changes a value, the installs that read the new one move their votes to it, and it
replaces the served one once it holds more voters. Their `seen_at` is the server time of the decode that last changed the
row, never the line's `at`, and an `items` or `zones` row keeps the row a change displaced in `previous`. A row
no install has voted on yet is still set by the first session that reaches it, as names are, and a handful of installs
that no account links agree as easily as a handful of honest ones: the rule keeps one install from deciding what the
public API serves, not a group of them.

Dictionaries, plain tables: `names(kind, id, name)` from the name lines, `items` from `II`, `zones`, `rulesets`,
`talent_trees` and `talent_nodes` (the class tree layouts of `TV` and `TD`, one per tree, client build and layout hash,
the SHA-256 of the lines a layout was learned from; `uploads` counts the sessions that sent a layout and
`talent_layout_votes` the installs that sent it). The layout drawn is the one the most senders sent, a sender being an
account or an install that no account is linked to, then the one with the most uploads. A layout stored before senders
were recorded counts as one sender.
A name becomes the shown one for an id when most uploads agree on it.

Derived per character, plain tables rebuilt from the whole history and not from a session: `character_sales`,
`character_holdings` and `character_sale_summaries` ("Sales and holdings"). `vendor_prices` is a reference table of the
lowest vendor asking price seen for each item, written by the same rebuild. The rebuild stages its rows in
`character_sales_staging` and `character_holdings_staging` first.

The talent tables are the build group's. Removing the group deletes their rows and clears `characters.spec_tab_id`,
`talent_points` and `build_hash`, which copy the character's latest snapshot. `php artisan talents:backfill` queues a
fresh decode of every session that has a build part; it fills the talent tables from parts uploaded before the decoder
knew them, and is safe to run twice. The camp tables need no command: they came with decoder version 3, and version 7 added `duration`, `xp` and `deaths` to
`camp_benefits`, so the scheduled re-decode fills them from the stored parts. `gathers` and `gather_items`, and the
profession columns of `crafts`, came with version 9 the same way, with no command to run. Their group is `professions`,
but a gather is read from combat and loot lines too: removing `combat` or `loot` nulls the columns it fills (`in_combat`;
`looted`, `source_id`, `again`) and leaves the rows.

How the tables are built (decisions the first implementation made):

- **Keys.** `session_start` is the session key in epoch seconds (`bigint`), `at` is `timestamptz`. A character is found
  by `name_key`, its lower-case name, so two spellings are one character. A ruleset is found by `rulesets.key`, its five
  signals joined as text (`-` for a missing one). Fact tables have no foreign keys: their rows are deleted by character
  and session, and a check per inserted row would cost more than it protects.
- **`counted`.** Every fact row carries `counted`, false when its session has a plausibility flag. The ruleset rollups
  read `counted` rows only; the character rollups read all rows, so an owner sees their own flagged data, except
  `kills_daily_character`, which reads `counted` rows only so a character page's most-killed list agrees with the page's
  other figures, and `camp_stays_daily_character`, which feeds a public board. This replaces
  "a character that fails stays out of the rollups": the unit is the session, and a replaced session that no longer
  fails counts again on its next decode. The character keeps `plausibility` (`ok` or `flagged`, flagged while any of its
  sessions is). Leaderboards, a feat's top and latest earners, its holder counts and shares, a character's place by feat
  score, the class standings and an account's crests list plausible characters only (`Character::PLAUSIBLE`), and a
  flagged character's feats, tiers and score are shown to its owner alone (`ShowCharacterFeats`, `BuildCharacterFeats`;
  the public character answer and page, and the class page, leave them out). The flags
  are the decoder's (`part/src/plausibility.rs`) and four of `CheckSessionPlausibility`, which judges a character's
  sessions against their dates and against each other after each decode and flips `counted` on the session and its fact rows (docs/ROWS.md,
  "Plausibility flags"). A character's level, time played, first level and the span it was seen read counted sessions
  only, its class, race, faction and realm prefer them, and a flagged session never produces a counted
  `character_levels` row.
- **Names.** `names` holds one row per candidate name of an id with `votes`, the number of installs behind the
  sessions that reported it (`name_votes` holds one row per name and install, and an install casts at most a daily
  budget of votes); the shown name is the one with most votes. A session adds its votes once
  (`sessions.names_counted`), so a second decode changes nothing. A flagged session adds none and writes no shared
  name, item, zone, recipe, spell or talent layout, and leaves `names_counted` false so a clean decode can still vote.
  A session creates at most as many new shared rows as its installs have votes left in the day.
- **Time per level.** A level's time spans sessions, so it cannot come from a daily rollup of `play_spans`. Ingest
  rebuilds `character_levels` (a hypertable on the time the character first stood at the level) for the character after
  each session: one row per level whose start Scarlet saw, with `seconds` at that level, `before_seconds` (the game's
  /played at the ding into it, the time to reach it), `completed` (the ding out was seen and no unrecorded play lies
  between the two dings) and the `ruleset_id` and `counted` of its first span. The level a character was first seen at
  has no row unless it is level 1 from creation. `level_time_ruleset` is a continuous aggregate over it.

### Combat log fights

The `combatlog` group holds every fight the game's combat log has, read by the app (FORMAT.md, "Combat log fights"):
for each fight every player in it, with gear, talents and stats, damage, healing and damage taken by spell,
creatures fought, interrupts and dispels, deaths and aura uptime. The owner's call of 2026-12-02 is that all of it is
parsed and uploaded, other players' names are stored as the log gives them, and chat stays out.

**Two layers.** The eight `fight_*` tables are fact hypertables like any other: they hold what one uploader's log said,
carry the standard columns, and are replaced as a whole when the session is decoded again, deleted with the session's
parts, with the `combatlog` group and with "delete everything" by the machinery every fact table has
(`FactTable`, `DeleteSessionFacts`, `DeleteFactRows`). They are never read by a page directly: five group mates who
upload the same boss each have a row for every player, and a page that read them would count the fight five times. A
page reads the plain canonical layer:

| Table | Row |
| --- | --- |
| `fights` | one real fight: kind, instance key, encounter ids, difficulty, group size, success, name, seconds, events, the first and last start any upload gave, the end of the longest upload, the number of uploads, and the upload its own figures come from |
| `fight_sources` | one row per counted upload of a fight, keyed by `(character_id, session_start, fight_no)`, with the fight it belongs to, the upload's start and end and its event count |
| `fight_combatants` | one row per player of a fight: the combatant and the upload and `p` whose rows are the player's figures in that fight |
| `combatants` | one row per player GUID: the `Name-Surname` and class file its uploaders elect (Names), when first and last seen. A player who never uploaded has a row |
| `combatant_votes` | one row per counted session and GUID: the name and class file that session's log gave and whether the line was the uploader's own. What the election reads; a page does not |

`fight_no` is the fight's number inside one upload. It joins an upload's `fight_*` rows to each other and to
`fight_sources`, and is never compared between uploads or used as a fight's identity. The same holds for `p`: it names
a player inside one fight of one upload, and the player's identity is the GUID.

**One fight, counted once.** FORMAT.md's identity rule decides which uploads are one fight. Two uploads are the same
fight when their instance keys are equal and not empty (an empty key, a fight with no creature, never joins anything),
and:

- both are encounter fights, they carry the same encounter ids, and their starts are within 30 seconds, or
- both are `t` fights, the gap between their spans (start to start plus seconds) is at most 30 seconds, and they have a
  player GUID in common.

The fights of one session are different fights, so a canonical fight never holds two uploads of one session. The
candidate pairs are taken nearest start first, and a pair is skipped when it would put two uploads of one session in
the same fight: a fight of one uploader joins the fight of another that began closest to it, not the packs fought
before and after it. One exception is FORMAT.md's merge of differently cut trash: a `t` upload that truly overlaps
(no 30 seconds of slack) fights of two or more others, with a player in common, joins them into one fight. Only counted
uploads take part: an upload whose session carries a plausibility flag (`counted` false) has its `fight_*` rows and no
canonical row, and counts again when its flag clears. Matching reads one instance key at a time, over the counted
uploads of the stretch of time a change touched (Keeping the canonical layer in step), never over every upload of the
key.

**Whose figures a fight keeps.** Each client logs only what is in its range, so no upload is complete, but a count an
uploader writes about itself (`events` of the `FT` line, the counts of `FS` lines) is the uploader's to forge, so it
never picks the winner. The uploads of a fight are ranked by how many of the others agree with each, and the best one
is kept:

1. An upload agrees with another when both carry the same kind, encounter ids, difficulty, group size and success, and
   at least half of the smaller player set (by GUID) is in both. An upload agrees with itself, so a fight of one upload
   keeps that upload.
2. More agreeing uploads first; then the event count nearest the median of the fight's uploads (a count far above or
   below what the others saw never wins on its size); then the earliest stored session (`sessions.id`); then the lowest
   character id, session start and fight number. Never the largest count.

The fight's own figures (kind, ids, success, name, seconds, events, difficulty, group size) come from the first upload
in that order. Each player's figures come from the first upload in that order that has the player, with the loadout
and every other row from the same upload; a player with no loadout there (an upload cut in the middle of an encounter)
has none. FORMAT.md's rule for the player's upload is the summed `FS` count; this design does not read it, because a
count the uploader writes about itself is what a forger inflates. Rows of the other uploads for the same player are
kept in the `fight_*` tables and are not read, so nothing stacks.

**Keeping the canonical layer in step.** `ReconcileFights` makes it agree with the `fight_*` rows of some characters,
inside the transaction that changes them, and is safe to run twice. It runs after `StoreDecodedSession` replaced a
session (and after the plausibility judgement, which can flip `counted` on any session of the character), and from
`DeleteFactRows` for the `combatlog` group and for "delete everything". `StoreDecodedSession` calls it last, so the
advisory lock it takes (one global lock, only when a character has or had fight rows, so two uploaders of one fight
stored at the same moment cannot each make a fight of their own) is held for the reconcile and not for the rest of the
decode. The steps:

1. Remove the `fight_sources` rows whose upload is gone or no longer counted, and every row of the session just
   stored (its fight numbers mean other fights now), after noting which fight each of that session's sources was in.
2. Rewrite the name votes of the sessions that changed (Names).
3. Per instance key, make a window of time from each counted upload that has no source and from each fight that lost
   a source: its start to its end, 30 seconds either side; windows of one key that come within 30 seconds of each
   other become one. The fights of that key that overlap a window, and the counted uploads that are their sources,
   are read again and grouped as the rule above groups them, so a fight an upload bridged falls apart when that
   upload goes. Reads and writes take 100 windows at a time, in chunks of 1,000 ids, so the work depends on the
   time the change touched and not on how many uploads the key has: an open-world key with thousands of uploads costs
   a reconcile what a key with a few does. An upload with no instance key matches nothing, and is a fight of its own.
4. A group keeps the lowest id among the old fights its uploads were sources of. An upload of the session just
   stored takes the id of the fight its old source was in that overlaps it and began nearest to it, so a session
   decoded again, or a fight only that uploader saw, keeps its fight id while the fight exists by the rule. A fight
   gets a new id only when none of its uploads had one; an old fight no group took over is deleted, with the
   combatants no fight names any longer. Two groups never take one id.
5. Write each group's `fights` row, `fight_sources` and `fight_combatants` (Whose figures a fight keeps), and apply the
   names of the GUIDs it touched.

A fight with no counted upload left is deleted set-based, in chunks of 1,000, so deleting an account of any size runs
statements of at most 1,000 bound values (PostgreSQL allows 65,535).

Deleting what one uploader sent therefore takes that uploader's rows out of the canonical layer and leaves the fight
with its other uploaders: when the removed upload was the one whose figures were read, the next ranked upload's are
read instead (re-homing). Removing the `combatlog` group, deleting a character's data or "delete everything" runs
the same path. A player's own GUID stays as a combatant of fights that other uploaders sent: deleting what you
uploaded removes your upload, not the appearances of your character in a group mate's log, which belong to that
upload (the uploader's own record of who stood next to them).

**Names.** `Name-Surname` is stored as the log gives it, in `fight_players` and `combatants`, with no pseudonym: the
log names the player and the player's GUID, and the owner decided that fight pages show them for real. No other line
in the group names a player, and the names of this group are not read by the pseudonym rules (`player-fields.tsv` has
no row for `FP`). The log of any client can call a GUID anything, so the name and class a `combatants` row shows are
elected, not taken from the latest line. `combatant_votes` holds one row per counted session and GUID with what that
session's `FP` line gave (name, class file, and `logger`, which says the line is the uploader's own), so an election
reads a plain table and not the compressed `fight_players` chunks. The election per GUID and column:

1. The value the player's own client gave: a vote with `logger` 1 whose uploader's own GUID (`characters.guid`) is the
   GUID of the row. The newest such session wins. Only a client can say its own character's name, and a line that
   claims `logger` for another GUID is not trusted.
2. Else the value most distinct uploaders gave.
3. Ties go to the earliest stored session, then to the value itself.

A GUID with no vote keeps the name it has. Deleting a session or an upload removes its votes, and a GUID no counted
upload names any longer keeps its last elected name until no fight names it.

**Decoder version.** Version 33 adds the eight tables. It changes nothing for a session with no `combatlog` part, so
the scheduled outdated pass (Re-decode) skips a session or an addon day whose `decoder_version` is 32 unless the
session has a `combatlog` part: `App\Support\DecoderVersions::GROUP_ONLY` names the groups a version added rows
for. A session whose app sends combat log fights later gets the part as a new part and is decoded then.

**Fight and player pages.** `/fights/{id}` and `/players/{Name-Surname}` are public (Privacy). They read the four
canonical tables, and for figures the rows of the upload a player's `fight_combatants` row names: the join is
`(character_id, session_start, fight_no, p)` and `at` equal to the row's `at`, with `counted`, so a player's figures are
read from exactly one upload and never add up across uploaders. A page never reads another upload's rows of the player.
`p<n>` in a death's hits means that player of the same upload, so it is looked up in that upload's `fight_players`,
never through `fight_combatants.p`. The words of a column are literal:

| Column | Meaning |
| --- | --- |
| Damage, DPS | the sum of the player's `d` rows, and that over the fight's seconds (`–` when the fight has none) |
| Healing, HPS | the sum of `h` rows (already net of overheal) plus the `a` rows (damage a shield the player cast soaked), over the fight's seconds |
| Taken | the sum of the player's `t` rows |
| Deaths | the player's `fight_deaths` rows |
| Interrupts, dispels | the sum of `count` of the player's `i` and `x` rows of `fight_actions` |

A fight is `Encounter name` for an `e` fight and `Trash` for a `t` fight with no name; "Kill" or "Wipe" for an encounter
by `success` and neither for trash. The head carries the instance (a link to `/dungeons/{instanceID}` when the instance
key's id is not 0 and the dungeon catalog knows it, else the id in words), the fight's first start, its length and the
number of uploads that saw it. The fight's own figures come from `fights.source_*` (the source's start is its
`fight_sources.started_at`); the creatures fought are that upload's `fight_creatures`.

`/fights/{id}`: the head, then **Players**, a table of every combatant by damage, descending, with the class in its
colour, a link to `/players/{name}`, damage, DPS, healing, HPS, taken, deaths, interrupts and dispels, then **Creatures
fought** (name, seen, died, damage) and, for each player, a collapsed section that holds damage by spell and healing by
spell (the 12 largest, pets counted into their owner's spell, spell 0 is "Melee"), the deaths with their last hits (the
spell or environment type, amount and overkill, and who hit: the creature's name, the group player's name, or nothing)
and the 20 auras with the longest uptime, as seconds and as a share of the fight. Names come from the name
dictionaries; an id with no name reads `Spell 123`.

`/players/{Name-Surname}`: the route takes the name as the log gave it; when two GUIDs carry one name, the one seen last
wins (`last_seen_at`, then the higher id). An unknown name is a 404. The page lists the player's fights newest first
by `(fights.first_start_at, fights.id)`, 25 to a page, with the fight, its instance, kill or wipe, length and the
player's damage, healing and deaths there, keyset-paged as the storage history is: `?before=` and `?after=` carry
`<epoch milliseconds>-<fight id>` of the last or first fight shown, `Older` and `Newer` link them, and the public edge
cache keeps both parameters. Under it, the **latest loadout**: the newest fight whose elected upload holds a loadout
(only encounter fights carry one). Gear lists each slot with the item's name in its quality colour linking
`/items/{id}`, its enchant id, gems (item names) and bonus ids; talents list the spells the layouts name for the
`(node, entry)` pairs, with their ranks, and say how many pairs no stored layout names; stats are the values of
the log's 22 numbers other than 0, and armor is the last. The log names no stat, so the others read `Stat <n>`. The page
links `/c/{name}` when a character of that name exists and is public (`characters.is_public`), and the character page
links `/players/{name}` when a combatant of its name exists.

**Blizzard's profile on `/players/{Name-Surname}`** (`docs/comps/player.html`, `player-roster.html`; read by
`ReadPlayerArmory` from the same stores as the character record, Battle.net game data). A name whose claim is hidden
answers 404 before anything is read, so no Blizzard fact of it is shown. A name with a stored Blizzard profile (the
profile's id is the one the site expects under the name, as `ResolveCharacters` checks it) gets the profile head: the
avatar image (`bnet_characters.avatar_file`, shown only when there is one), level, race, class, faction, the ruleset,
the guild with the member's rank (`rank 4`), and "Last seen" from the profile's last login. The guild name links the
guild page (`BnetGuild::pathOf`). The avatar sits left of the name (`page-head`'s opt-in `lead` slot,
`resources/css/player.css`). Under the head
come the totals from logs (fights logged, dungeons, first and last logged), then **Gear** (width 8, "Blizzard, read
<ago>"): each equipped slot with the item's name in its quality colour linking `/items/{id}` and the item level, and
the average item level over the items that have one; and **Talents** (width 4, "Blizzard"): every tree of the
character's class with the points spent in it, most first, and "Spent X of Y points", where Y is the character's level
less 9 (the first point comes at level 10) and never less than X. Fights and Latest loadout follow as they are, tagged
"From logs". Blizzard's equipment has no item level, so levels come from the item dictionary uploads fill
(`items.item_level`); an item without one shows "–" and is left out of the average, and when no item has one the Item
level column and the average are left out.
Names come from `bnet_catalog` kind `item`, else `names`, else `Item <id>`. A name with no Blizzard facts and a combatant shows the
page as it was, with none of this.

A name with no combatant is not a 404 when the site knows it from Blizzard: a stored profile gives the head, gear and
talents above and "No fights logged with this player" in place of the fights; a name that only sits in a guild roster
(`bnet_guild_members`) gives the roster page: level, race, class, guild, rank and "Guild roster read <ago>" from the
guild's `roster_at`, and the same note. A name no combatant, profile or roster holds is still a 404. The names of races
and talent trees are not in the stored rows (only ids); `battlenet:names` (hourly) reads them from Blizzard's
static game data into `bnet_catalog`, and a page leaves out a word whose name it has not read yet.

**Blizzard's modules on `/c/{name}`** (`docs/comps/character.html`; read by `ReadCharacterArmory` from the same stores,
formatted by `App\View\Character\Armory`, `resources/views/character/armory.blade.php`, `resources/css/armory.css`, which
the page loads when the character has a stored Blizzard profile or a History). A name with no stored profile, or whose claim is
hidden, renders exactly as before (`ResolveCharacters` serves nothing of a hidden name, and the action checks
`HiddenPlayers` first); a hidden name's page still answers 200, with none of this. Every module shows only when its data
exists. **Head:** the stored full-body render as `img.render` page art beside the head (only when `main_file` holds a
file), the guild linked with the member's rank, and "Last seen <ago>" from the profile's last login, both after the
ruleset in the line. **Achievements:** the count (the stored points instead once a character holds any: Forever gives
every achievement 0 points) as one line; no list of achievements and no "All N" link, as no page lists them (the dated
ones are in History). **Skills and Reputation** are not Blizzard modules: `Goals` (the app's Character Overview
sections) shows each once, merged by name, and Blizzard's current skill (the highest tier of a profession the catalog
names, `bnet_catalog` kind `profession`) and reputation win over the app's, which fills in what Blizzard lacks, with no
column for the source. Blizzard's tier is Scarlet's reaction less one (`Goals::TIERS[tier + 1]`), and the stored `value`
and `max` are the progress inside that tier (the stored `raw` is not used); Exalted shows the tier alone. Strongest first
(higher tier, then further inside it). The Loot chapter's Professions panel is gone for the same reason. **Lifetime,
Statistics and History** are described under History. **Collections:** the mounts, pets and toys held, and the titles held with the active one
(Blizzard's `{name}` placeholder removed); no titles line while none is held. **Durability:** each gear tooltip the page
draws gets "Durability N" where the game puts it, before the first "Classes:", "Requires ", "Equip:", "Use:", "Chance on
hit:" or "Sell Price" line (last when it has none), when Blizzard's equipped item in that slot is the tile's item and
states a durability. N is the item's full durability: Blizzard states it as "N / N" and not the wear; a stored tooltip that already has the line gets no second one.

**Logged fights on `/encounters/{id}`.** A module under Drops, newest first, 20 fights whose `encounter_ids` hold the id
as one element of the comma list, each with when, instance, kill or wipe, length, players and the fight's top damage
player (name and amount, from the same elected figures). The page is a page when there is a drop or a fight; the
`/public/encounters/{id}` API still answers from drops only. A run page lists the fights whose `fight_sources` row is
one of the run's character's uploads and whose start is inside the run's span, each linking `/fights/{id}`.

### Mid-life characters

A character can start uploading at any level. Every number is either lifetime (what the game reports for the whole
life: /played, level, money, statistic totals) or observed (what Scarlet counted since it first saw the character:
kills, deaths, gold earned and spent, quests, XP by source, time in a level, talent pick order). A label never mixes the
two, and an observed number says "since <first seen date>" wherever a lifetime total could be assumed.

- **Continuity.** `MarkSessionJoins` sets `sessions.joins` (`first`, `continuous`, `gap`, `unknown`) from the client's
  /played at each session's start and end (`counter_start_ms`, `counter_end_ms`) against the end of the session before,
  with `scarlet.continuity_seconds` of slack. `gap` carries `unrecorded_ms`. A session without counters is `unknown`
  unless the wall clock between the two sessions is within the slack.
- **Complete levels.** A level counts for durations, medians and the time-to-level boards only when its ding in and its
  ding out were seen and no `gap` or `unknown` join lies between them. Decoder `L` repeats of the same level are not
  dings: `level_ups.ding` is false for them. Time to reach level X is the lifetime /played at the ding into X.
  Money rows carry `level_complete`, set by ingest from the character's rebuilt level rows: a level the character was
  first seen at, the level it is still in, and any level with unrecorded play in it are not complete, and their money
  stays out of the public gold-by-level means (`money_daily_ruleset`). The character's own gold rollup reads every
  row, like `counted`.
- **Characters.** `played_known`, `recorded_seconds`, `first_level` and `whole_life` (first session from level 1, no
  broken join) are set by `SummarizeCharacter`. `highest-without-dying` lists whole-life characters only; the other
  boards say "since" on the date a character was first recorded.
- **Reaching a level.** A character's level is the game's own number, so a character at level N has reached every
  level from 1 to N whether or not Scarlet saw the dings. "Characters that reached each level", the ruleset table's
  "Reached 60", the hardcore survival chart, the characters at the level cap and the highest level read
  `max(sessions.level_end)` per character (`ReachedLevels`), never `character_levels`. Only durations and rates need
  complete observed intervals. The "At the level cap" block (`AtLevelCap`) counts what Scarlet recorded at the cap since
  it first saw each character: play time, deaths, dungeon runs and the money rows of the character's own purse, which are
  read from `money_changes` because `money_daily_ruleset` leaves out a level that is not complete and the level a
  character is first seen at is never complete. Every figure carries the number of characters it rests on.
- **Talents.** Order and unspent-point facts use picks seen live between two seen dings. Talents held at the first
  snapshot have no order and no level.
- **Re-decode.** Each session row keeps the `decoder_version` that wrote its rows. `decoded_at` on `sessions` and
  `parts` is when the rows were first decoded, and a redecode leaves it alone, so the ingest charts keep showing when
  an upload was decoded; `sessions.updated_at` is the last decode. Every ten minutes the scheduler
  runs `ingest:redecode --outdated`, which queues the next 1000 sessions with an older or no version once the
  backfill queue is empty, so production rebuilds its stored rows by itself after a decoder change. A cursor in the
  durable cache walks the sessions in key order, so a session that keeps failing cannot hold the rest back. A version
  that only adds rows for one sharing group (`DecoderVersions::GROUP_ONLY`: version 33 and `combatlog`, version 34 and
  `build`, which added the `gear` and `stats` rows behind `character_gear` and `character_stats`) leaves the
  sessions of the version before it alone when they lack a part of that group, and leaves the addon days alone, which
  never hold such lines; the rows of a session without the group are the same under both versions.
  `php artisan ingest:redecode` without the option queues every session regardless, then
  `php artisan levels:rebuild` recomputes joins, summaries, levels and the money rows' `level_complete` flags and
  refreshes the aggregates.
- **Dungeon runs across sessions.** The decoder's rows are stored as written. A run that carries on the last run of the
  session before (ROWS.md, joining sessions) has `continues_previous` set; ingest sets it for the first run of the
  session it decodes and again for the first run of the next session, so the upload order does not matter. Counts of
  runs skip those rows, sums of time and bosses include them.
- **Nulls.** A counter the decoder could not know (its group was not sent, ROWS.md "Missing groups") is null in
  `sessions` and `play_spans.afk_ms`, and is never summed as zero.

Codes with no table yet stay in their parts. Adding a table later is a new decoder version and a re-decode from the
stored parts, with nothing re-uploaded.

**3. Rollups, continuous aggregates.** Each exists twice where both are needed: by character for character pages, by
ruleset for the public dashboards. Global numbers are the ruleset rows summed. Ruleset rollups also keep a
hyperloglog of characters, so a page can refuse to show a bucket that fewer than `SCARLET_MIN_CHARACTERS` characters
contributed to (5 on a public deploy, 1 in development). A ruleset view reads `counted` rows only;
`money_daily_ruleset` additionally reads `level_complete` rows only, so a character's partial level never enters the
public gold-by-level means, while `money_daily_character` reads every row. `kills_daily_character` also reads
`counted` rows only, like its ruleset twin, because the character page leaves flagged sessions out everywhere else, and
`camp_stays_daily_character` reads `counted` rows only because the board of time by the fire is public.

| Aggregate | Bucket | Keys | Values |
| --- | --- | --- | --- |
| `xp_daily_character`, `xp_daily_ruleset` | 1 day | level, source | xp, gains |
| `play_hourly_character`, `play_hourly_ruleset` | 1 hour | level, zone | seconds |
| `level_time_ruleset` | 1 day | level | characters, seconds as a percentile sketch (median, quartiles) |
| `kills_daily_character`, `kills_daily_ruleset` | 1 day | npc | kills |
| `deaths_daily_character`, `deaths_daily_ruleset` | 1 day | level, zone, killer | deaths |
| `dungeons_daily_ruleset` | 1 day | instance | runs, seconds sketch, deaths |
| `quests_daily_ruleset` | 1 day | quest | turn-ins, xp |
| `money_daily_character`, `money_daily_ruleset` | 1 day | level | earned, spent |
| `loot_items_daily` | 1 day | source, read, loot rule, group size, zone, item | windows that list the item, quantity, characters; one character's own first reads, read by What the looter kept |
| `loot_windows_character_daily` | 1 day | source, read, loot rule, group size, character | windows, item rows and their squares; one character's own first reads, read by What the looter kept; the arms of the rule and size charts read `loot_windows_character_counted` |
| `loot_receipts_daily` | 1 day | source, read, loot rule, group size | receipts that came from a corpse (`loot_drops` via `receipt` with a source window), quantity, characters; read by What the looter kept |
| `loot_windows_unkeyed_daily`, `loot_items_unkeyed_daily`, `loot_windows_character_unkeyed_daily`, `loot_freeforall_items_unkeyed_daily`, `kills_solo_attributed_daily` | 1 day | source, read, loot rule, group size, zone (items add the item; the character table the character; the free-for-all table the character and item, no zone or rule; solo kills the npc) | the counts of `loot_items_daily` and `loot_windows_character_daily` over rows with no `corpse_key`, for the windows, items, free-for-all items and solo kills the pages read: the first-read rule for windows from before the key. They replace `loot_windows_daily`, `loot_freeforall_items_daily` and `kills_solo_daily`, dropped by 2026_12_23. `kills_solo_attributed_daily` (npc; kills, characters) counts the solo kills with no key whose `credit` is 1 or 2; it replaced `kills_solo_unkeyed_daily`, which counted `credit` 1 only, dropped by 2026_12_27 |
| `loot_windows_keyed_daily`, `loot_items_keyed_daily`, `loot_windows_character_keyed_daily`, `loot_kills_keyed_daily`, `loot_kill_items_keyed_daily` | 1 day | as above; kills by npc, rule and size | plain tables, not aggregates: a corpse with a key counts once however many characters read it (docs/LOOT.md, Units of counting, rule 7), which no sum of daily buckets gives. `RebuildKeyedLoot` rebuilds the days of every refresh and a day on each side at its end, under its lock, and `loot:rebuild-keyed` rebuilds every day daily at 04:20 UTC. The views `loot_windows_counted`, `loot_items_counted` and `loot_windows_character_counted` read a keyed table with its unkeyed twin and a `keyed` column |
| `group_share_receipts` | 1 day | loot rule, group size, character | a plain table like the keyed ones: the receipts of "Your share of group loot" (a counted receipt in a group of 2 or more under a rule that owes an equal share, from a creature or object source or won by an own roll from 90 s before the receipt to 5 s after it), `receipts` by day, rule, size and character, so the page sums the days and counts the characters against `scarlet.min_characters`. `GroupShareReceipts` fills it inside `RebuildKeyedLoot`, for the same days and under the same lock, and `2026_12_21_000100` fills it from the rows stored then; the roll is looked up on any day, so the edge of a range cannot cut it from its receipt |
| `skills_daily_ruleset` | 1 day | skill | skill-ups, highest rank |
| `movement_daily_character`, `movement_daily_ruleset` | 1 day | mode | stretches, yards, seconds, jumps |
| `emotes_daily_character`, `emotes_daily_ruleset` | 1 day | token | uses |
| `heat_daily_ruleset`, `heat_daily_character` | 1 day | map, 100 x 100 cell | points |
| `world_heat_daily_ruleset`, `world_heat_daily_character` | 1 day | world cell (768 x 512) | points |
| `world_heat_fine_daily_ruleset`, `world_heat_fine_daily_character` | 1 day | world cell (1536 x 1024), paths only | points |
| `world_death_heat_daily_ruleset`, `world_death_heat_daily_character` | 1 day | world cell | deaths |
| `world_sighting_heat_daily_ruleset` | 1 day | npc, world cell | sightings |
| `camp_stays_hourly_ruleset` | 1 hour | level, zone, length step (seconds / 30, at most 40), campfire placed | stays, visits (stays that began in the session), seconds, the counts of the contract of `/public/camps` (earned, sat, tented, tent rests, logged out, died after, AFK, crafts, placed tent and chair), seconds as a percentile sketch of the visits |
| `camp_heat_daily_ruleset` | 1 day | map, 100 x 100 cell | visits |
| `camp_benefits_daily_ruleset` | 1 day | spell, level | gains, seconds held, lost to death, experience and the seconds it was known for, deaths |
| `camp_stays_daily_character` | 1 day | character | seconds, visits; read by the board of time by the fire |
| `gathers_hourly_ruleset` | 1 hour | kind, level, zone | attempts, looted, seconds, gap seconds, trips (rows with no gap), in combat, skill-ups, first strikes, looted seconds as a percentile sketch |
| `gathers_daily_shape_ruleset` | 1 day | kind, wait step (seconds / 2, at most 15, looted only), rank band (25) | looted, skill-ups |
| `gathers_daily_source_ruleset` | 1 day | kind, source (the loot window's object or creature) | attempts, looted |
| `gathers_daily_gear_ruleset` | 1 day | kind, lure spell, lure age in whole minutes (rounded up, at most 30), pole item | casts |
| `gathers_heat_daily_ruleset` | 1 day | kind, map, 100 x 100 cell | attempts |
| `gathers_daily_character` | 1 day | kind, character, level | attempts, looted, skill-ups, highest rank; read by the four gathering boards and the rank medians |
| `gather_items_daily_ruleset` | 1 day | kind, item, container item, zone | item rows, quantity, rank as a percentile sketch |
| `gather_items_daily_source` | 1 day | kind, source (the skinned creature, the herb or vein object, the bobber or school; null for what a container held), container item, item | item rows, quantity, rank as a percentile sketch |
| `crafts_hourly_ruleset` | 1 hour | profession, level, zone | crafts, quantity made, skill-ups, trivial crafts, sittings (rows with no gap), the gap as a percentile sketch |
| `crafts_daily_shape_ruleset` | 1 day | profession, difficulty, rank band (25) | crafts, skill-ups |
| `crafts_daily_recipe_ruleset` | 1 day | profession, recipe, item | crafts, quantity made, skill-ups, rank as a percentile sketch |
| `crafts_daily_character` | 1 day | profession, character, level | crafts, skill-ups, highest rank; read by the eight crafting boards and the rank medians |

Every gathering aggregate except the by-character one carries the characters that contributed, as a hyperloglog.

Reads go through one Action per question in `app/Actions/Rollups/` (`LevellingCurve`, `TimePerLevel`, `XpSourcesByLevel`,
`DeathsByLevel`, `TopKillers`, `DeathZones`, `DungeonRuns`, `Professions`, `GoldByLevel`, `PlayTimeByWeekday`,
`PathHeatCells`, `DeathHeatCells`, `CreatureKills`, `DropRates`, `ItemSources`, `QuestTurnIns`, `TopEmotes`, `Totals`, and for the camps
`CampTotals`, `CampFires`, `CampLengths`, `CampByLevel`, `CampHours`, `CampZones`, `CampHeat`, `CampBenefitsBySpell` and
`CampBuffed`, and for the gatherings the `Gather*` reads from `GatherTotals` to `GatherSchools`). Each takes an
optional ruleset (none sums every ruleset) and leaves out any group that fewer than `config('scarlet.min_characters')`
characters contributed to; `Totals` returns null for such a total. Pages and the public API call these and never query a
fact table. The drop aggregates carry no ruleset, so `DropRates` and `ItemSources` take none. A loot table that counts
windows or drops over every rule takes its free-for-all part from the one-reader arm of each source, as the creature
page does (docs/LOOT.md, Units of counting, rule 6): `SourceRates`, `ItemSources`, `ItemZones`, `LootSources`,
`LootZones`, `LootFigures`, `LootItems`, `LootRuleSizes` and `GroupFigures` read the arms of all their sources at once
through `CountedLoot`. Heat cells are zone-map
cells keyed by uiMap id; the world map of "Maps" reads the `world_*` rollups.

**Camps.** `CampsDashboard` is the one read of `/public/camps` and the camps page, built from the four camp aggregates
and the existing ones; only the board reads the by-character aggregate through `BoardQuery`. A *visit* is a stay that
began in the session (`carried` false): counts are of visits, `seconds` and the AFK seconds are of every stay, and the
median is a percentile sketch over the visits. Camp Benefits `gains` count the auras gained in the session. `buffed`
sets the seconds of Camp Benefits held at each level against the scope's rate there, experience or deaths over played
seconds from `xp_daily_ruleset`, `deaths_daily_ruleset` and `play_hourly_ruleset`; the rates are read whole, since they only
enter the sum, a level nobody played is left out and the sum is scaled up to all the seconds held. A figure that counts visits or gains is
shown by the characters who had one, not by those who only carried a stay or a buff in. A scope under
the character threshold answers zero totals and no rows; a campfire tier or benefit under it counts zero.

**Gathering.** `GatheringDashboard` is the one read of `/public/professions/{slug}` for the four gathering professions
(`Profession::gatherKind()` is the one owner of slug, skill line and kind for all twelve professions with a page; a
crafting slug is answered by `CraftingDashboard`, below). It is built from the seven gathering aggregates through `Gather*` reads under
`app/Actions/Rollups/`, `Leaderboard` for the four boards (`most-fish-caught`, `most-herbs-gathered`, `most-ore-mined`,
`most-creatures-skinned`, looted attempts of public characters, from `gathers_daily_character`), and `play_hourly_ruleset`
for the time played. One figure reads the rows of the last 90 days, since no aggregate carries a median over runs: `GatherTrips` (a trip
is a run of attempts of one session chained by `gap`, from its first cast to the end of its last; a run the session
starts with after a cancelled cast counts as a trip too, so the median can run over more trips than `trips`, which counts
the rows with no gap). The medians of rank are over characters, from `gathers_daily_character`. `seconds` of fishing adds
the gaps between casts, which is the time at the water. A lure counts while its age is at most `GatherKind::LURE_SECONDS`,
which is read when the answer is built, so the aggregate keeps whole minutes. `container_catches` counts the item rows
that were later opened as a container in the scope, so a cast that gave two of them counts twice. `heat` counts attempts
as `visits`, like the camps' heat. A scope under the character threshold answers zero totals and no rows.

**Crafting.** `CraftingDashboard` answers `/public/professions/{slug}` for the eight crafting professions, over the
counted `crafts` rows whose `profession_id` is the trade's skill line (rows with no profession belong to no page). It is
built from the four crafting aggregates through `Craft*` reads under `app/Actions/Rollups/`, `RecipeFacts` for each
recipe's reagents, `Leaderboard` for the profession's board of crafts (`most-alchemy-crafts` to `most-first-aid-crafts`,
from `crafts_daily_character`) and `play_hourly_ruleset` for the characters in the scope. The medians of rank, the
characters at the cap and the `by_level` table are the gathering ones: `RankSummary` and `RankByLevel` read either
profession's by-character aggregate, and `ScopePlay` reads the characters with play. A highest rank is `skill` plus
the rise that followed the craft. One figure reads the rows of the last 90 days, `CraftSittings`: a sitting is a run of
crafts of one profession in one session in which each follows the one before within 120 seconds (`sitting_gap`, null on
the first), from its first craft to its last. `recipes` lists the twelve with the most crafts and the item their crafts
made most often, `reagents` is each uploaded recipe's reagents times its crafts. A trade nobody has recorded, or one under
the character threshold, answers zero totals, `characters` null and empty lists.

**A player's own numbers.** The camps page and the twelve profession pages have a twin over only the characters of the
signed-in account (`/account/camps`, `/account/professions/{slug}`, Pages). It is the same dashboards, reads, views and
scenes with a different scope, so no read, view model or view exists twice. A scope is a ruleset id, a list of them or
none (`PageScope::$ids`, as above), or a `CharacterScope`: character ids within those rulesets. The ids come only from the
signed-in account (`$account->characters()`), never from the request, and a dashboard's `handle()` takes them as its last
argument, where `null` is the public answer and an empty list is an account with no characters, which answers the empty
state and never the public numbers.

`RollupRead` is the one place that turns a scope into a source and a threshold. For a ruleset scope it reads the
aggregate. For a `CharacterScope` it reads the aggregate's own definition, kept by TimescaleDB
(`timescaledb_information.continuous_aggregates.view_definition`), with the fact table it names narrowed to
`character_id = any(...)`, as a subquery under the aggregate's name. The definition is kept for 5 minutes (the catalog read
was 5 ms for each of the 7 aggregates of a gathering page, 28 ms of 94) and `RollupRead` is bound per request. The columns, the sketches and the numbers are the
aggregate's own, over only those characters' rows, and the plan uses the `(character_id, at)` index of the fact table. A
definition that does not name its fact table exactly once after `FROM` is refused with an exception. The reads that go to a
fact table (`GatherTrips`, `CraftSittings`) narrow it through `RollupRead::table()` the same way. No aggregate, migration or
copy of an aggregate's SQL is added for this.

A character scope has no public threshold: a player's own rows are shown from one character, whatever
`SCARLET_MIN_CHARACTERS` says, and every read takes its threshold from `RollupRead::threshold()`. The own board ranks the
account's own characters, private ones included, from the same by-character aggregates. Played time and the scope's
character count follow the scope, so "a played hour" is the player's own hour; `ScopePlay` reads both in one statement,
for a player's own from the counted `play_spans` rows, since a sum and a count do not need the hourly grouping and its
sketches. A player's own pages read `counted` rows only, like the public ones, so their numbers sit beside everyone's; the
character rollups read flagged rows too.

A player's own numbers read the rows as they are now, while everyone's are refreshed aggregates up to an hour behind, so the
two can differ for the current hour or day. `/account/professions` picks its profession from the refreshed by-character
aggregates, so a character that gathered this hour does not move it yet. A character scope skips the threshold's
`having`, which keeps the sketch of characters out of every read that does not select it. Measured on one invented
character with 100,000 gathers and 1,000,000 play spans over a year, the own Fishing page takes 1.0 s with the read cache
cleared (1.6 s before the play reads were merged) and 0.12 s with it warm; with 1,000,000 gathers and 2,000,000 spans it
takes 5.1 s cold and 0.16 s warm. A page reads each answer for a minute, then stale for five.

Aggregates refresh on a policy and once more, for the affected time range, after a decode or a removal. Several
refreshes over one aggregate cannot run at the same time: TimescaleDB holds the aggregate for a whole refresh window,
so the callers wait for the refresh running instead of failing (`SQLSTATE 55P03`). Removing a
group or everything deletes the fact rows; TimescaleDB records the change and the refresh takes the contribution out
of the rollups.

### Rulesets

WoW Forever has five rulesets. A ruleset is a permanent choice for each character; play is realmless, in regional
populations with layers, and names are First-Last.

| Ruleset | What it is |
| --- | --- |
| Normal | Quests, dungeons and monsters. Open-world PvP only if you opt in. Both factions. |
| PvP | Open-world combat outside sanctuaries. One faction per player. |
| Roleplay | Stricter naming and behaviour rules, a PvE focus and outdoor zones separate from non-RP players. Both factions. |
| Roleplay PvP | Roleplay rules plus open-world faction PvP. |
| Hardcore | One life; fallen characters can transfer out. Planned, not out yet: the site shows it disabled. |

The game has no call that returns the ruleset, and war mode alone cannot tell Normal with PvP opted in from PvP. The
ruleset of a character is found outside the recording, in this order (`ResolveCharacterKind`):

1. **The player's declaration.** `characters.declared_kind`, set by `rulesets:declare` for the owner's own call on
   characters recorded before anything could name theirs. A declaration is never overwritten by the sources below.
2. **Blizzard's profile of the name.** The profile read of Battle.net game data (below) carries
   `"ruleset":{"id":2}`, kept as `bnet_characters.ruleset_id`. The site reads it by region (`scarlet.battlenet.region`)
   and `name_key`, so it names the kind of a character with no `characters` row too. `RulesetKind::fromBattlenet()`
   maps Blizzard's id to a kind: 1 PvP, 2 Normal, 3 Roleplay, 15 Roleplay PvP. Hardcore's id is not known and Hardcore is
   not out. An id it does not know leaves the character "Not identified" and is logged once a day. When a player claims
   the character with Battle.net, the claim's stored profile (`character_claims.profile`) is read the same way, after
   the profile read and before the realm, and only if its entry holds a `ruleset.id`; claims are never changed by it.
3. **The home realm.** A ruleset is a kind of realm. The realm id inside a character's GUID (`RU` server, kept as
   `characters.home_realm_id` from its latest session that has one) names the realm, and `realms(id, kind, name,
   source)` says which ruleset it is. Two realms are seeded as Normal, the ones the first uploaders were seen on, and
   a seed keeps its kind. A realm learns its kind (`source` `battlenet`) once the Blizzard kinds of characters of
   distinct voters (`scarlet.rulesets.realm_quorum`, 2) agree on it, a voter being an account signed in with
   Battle.net. An install that no account is linked to does not vote, since anyone can register installs, so a realm
   whose uploaders are all unlinked stays unlearned until accounts upload from it; and one install, one claimed name, or
   the installs of one account, cannot decide the fact for every character on the realm. A learned kind that a quorum of
   voters outruns later is re-decided, and the realm's sessions are filed under the new kind. A disagreement below the
   quorum is logged. Rows learned from the old scrape keep `source` `armory` and are read as they are.

When a profile read stores a ruleset that is new or changed for a character with an uploaded row (`ApplyRuleset`, after
the profile is stored and outside its transaction), its home realm learns the kind, and `RefileSessions` files the
character's sessions under it (all sessions when the realm's kind changed). A 304 or an unchanged ruleset does nothing.
The daily `rulesets:refile` first puts every realm to its characters' vote again (`LearnRealms`), so a realm follows
rulesets that were stored before any of them changed, such as those read before this order existed.

The Armory scrape that once named rulesets is gone, with its job, the `rulesets:detect` command, its queue and the
`characters.armory_*` columns it wrote.

A character with no answer is "Not identified". A ruleset is its kind and nothing else: `rulesets` has one row
for each kind (key and slug `normal`, `pvp`, `roleplay`, `roleplay-pvp`, `hardcore`) and one for characters whose kind
is not known yet (`unidentified`). Every session of a character is filed under the row of its kind, since the kind is
permanent; a session with the hardcore flag is filed under Hardcore, which is the only signal of a session that names a
ruleset by itself (`RulesetKind::of()`). When a character's kind becomes known, `RefileSessions` decodes each of its
sessions again (the ingest files it under the right row and refreshes the rollups); `rulesets:refile` does the same for every
session, by hand and daily at 04:30, after re-deciding the realms.

The other signals a session reports are data of the session, not of its ruleset. They stay in the session's `extra`
(`gr_preset`, `gr_hardcore`, `war_mode`, `game_mode`, `mode_record`), and `sessions.xp_off` carries experience gain:

| Signal | Line | Values |
| --- | --- | --- |
| Experience preset | `GR` preset | the client's preset number (0 Classic, 1 Enhanced) |
| Hardcore | `GR` hardcore | on, off |
| War mode | `PB` warModeActive | on, off, unknown |
| Experience gain | `XD` | on, off (`sessions.xp_off`) |
| Game mode | `GA` | the client's mode number |
| Game mode record | `RU` record | the record id the realm picker switches by |

Class, race and faction are filters on a page, not part of the ruleset. The `S` line's server fields are empty on
Forever and are not used; `RU` carries the server number from the character's GUID, which becomes
`characters.home_realm_id`. The loot rule (`LM`) is a property of a drop, not of a character. A row's `war_mode` is
its kind's (`RulesetKind::warMode()`: Normal and Roleplay `off`, PvP and Roleplay PvP `on`, Hardcore `unknown`), and
the PvE and PvP server filters of the pages read it, so "PvE" shows Normal and Roleplay and "PvP" shows PvP and
Roleplay PvP; Not identified shows only under "PvE and PvP".

**Rows from before kinds.** Until 2026-11-22 a ruleset was a combination of every signal a session reported, so each
addon version that reported more made a new row and one Normal character ended up under five. Those rows stay in
`rulesets` with `merged_into` naming the row that took their sessions, and each session keeps the row it had in
`sessions.original_ruleset_id`. `rulesets:merge` moves the sessions and every fact row of them to the kind's row, then
refreshes every rollup and checks that row counts and each character's hours, deaths and experience, and the rollup
sums, did not move. It is safe to run twice. `rulesets:merge --undo` puts the sessions back; that is only sound
together with the code from before, since a session decoded again is filed under its kind. An old address (a slug of
signals with or without the kind token, or a row id) opens the page of the row its ruleset was merged into, and
`/rulesets/{slug}` redirects there.

**Experience off.** A character that played with experience off (`sessions.xp_off`) gains nothing in that time, so its
played time would stretch every level after it. `character_levels.xp_off_reach` is true when such a session began at or
before a level's start, and `xp_off_spent` when one began before the level's end. The level-time rollup (levelling
curve, time per level, median to 60), the fastest-to boards and the talent outcomes leave those rows out of the figure
they would skew. Everything else counts the character's play as usual.

## Battle.net game data

The site reads Blizzard's public WoW Forever character profiles once and keeps them for every character an install
uploaded and for every player seen in a combat log lately. The pages and the app read the stored copy; no request of a
visitor reaches Blizzard. Without `BATTLENET_CLIENT_ID` every command here that asks Blizzard does nothing;
`battlenet:snapshots` asks nothing and runs without it.

### The client

`App\Support\Battlenet\Client` asks `https://{region}.api.blizzard.com` (`scarlet.battlenet.api_url`, region `us`) with
the app token of the site's own client (client credentials from `https://oauth.battle.net/token`, kept in the cache
until `token_margin_seconds` before it expires). Profile calls carry `Battlenet-Namespace: profile-forever-{region}`,
`locale=en_US` and a User-Agent that names scarletweb.io. A call ends in one `Outcome`:

| Outcome | Meaning | Next read |
| --- | --- | --- |
| `Ok` | 200 with a body | by the due rules below |
| `NotModified` | 304 to `If-Modified-Since` (Blizzard answers it for profiles; confirmed on 2026-12-02) | by the due rules below |
| `Missing` | 404: no profile (below level 10, deleted, never played) | daily, weekly after 7 misses |
| `Transient` | 429, 5xx, a timeout | an hour, or the `Retry-After` when longer |
| `Refused` | 401 (token refused), any other status the code does not expect, a body that is not JSON or not the shape the code reads | 24 hours |

The pace is `requests_per_second` (10) across every worker, a Redis throttle owned by `Pacer`. A 429 or a refused
token sets a shared pause (`Retry-After`, else 60 seconds; 600 seconds for the token) that every worker honours, and the
picked row is held for `retry_minutes` so a job that never ran is picked again. Cache and lock keys come from `Pacer`
and `TokenStore`.

A body is parsed at the boundary: each section lists the keys a body must have, and a body lacking one is `Refused`
with one logged warning for the section each day. Nothing half-parsed is stored; the other sections of the character
are kept and the failed one is asked again after 24 hours.

### Who is read

| Tier | Who | Sections | Renders |
| --- | --- | --- | --- |
| Uploader (3) | each name in `characters` | all 14 | full body and avatar |
| Logged (2) | each `combatants.name` seen in the last 60 days (`subject_stale_days`) that is not an Uploader | all 14 | avatar |

Every tier keeps all 14 sections, so every character builds a history of snapshots (Snapshots below) whether or not its
player uses the addon. Of what is read, the tier decides only the renders (Renders); it also sets the debounce below,
the queue, the pick order and the misses before a row is deleted. A read is 1 request for the profile and, when the
character logged in since its sections were read, 6 login sections: 7 requests. Up to 8 weekly sections come on top
about once a week (Sections by cadence), so a read job is up to 15 requests, may run 150 seconds (`job_timeout`) and the
Battle.net supervisors stop a job at 180.

`battlenet:enroll` (hourly) upserts one `bnet_characters` row for each, keyed by region and `characters.name_key` (the
lowercase `first-last` the API takes), keeps `seen_at` current and deletes a Logged row not seen for 60 days, with its sections and snapshots. A name in
both is an Uploader. `seen_at` is when the name was last seen playing: an Uploader's `characters.last_seen_at`, a Logged
player's newest combat log sighting; a name in both keeps the later of the two, so an Uploader's row never moves its `seen_at` back. `expect_id` holds the hex tail of the GUID the name was seen with; a profile whose `id` differs is
a name that changed hands, and the row is treated as `Missing`. A stored `battlenet_id` that differs from the profile's
means the name changed hands since the last read: the stored sections and the previous holder's profile fields are cleared and read again.

**A read follows play.** A row is read when it is due, and the 30 days after a read are the fallback, not the plan. After
it updates `seen_at`, `battlenet:enroll` runs `BringForwardPlayedCharacters`, in id ranges of `bring_forward_chunk`
(5,000), each one statement with bindings: a row whose `seen_at` is newer than its `checked_at` has been played since
its last read, so its `next_at` becomes `max(seen_at + settle, checked_at + debounce)`, and never later than the
`next_at` it has. The settle (`settle_minutes`, 1 hour) gives Blizzard's profile time to show the logout. The debounce
(`uploader_debounce_hours` 6, `logged_debounce_hours` 24) keeps a character that plays all day to a few reads: an
Uploader is read at most four times a day, a Logged player once. Only a row whose last outcome was a good read moves: a
good read leaves `next_at` at `checked_at` + `fallback_days` or later, and a refused, missing or slowed down read leaves
a shorter hold (24 hours, a day or a week, an hour), which play does not shorten. The statement tests the row as it is
when it takes the row's lock, so a job that finishes meanwhile keeps the time it set. A read that finds no new login
costs the one 304.

### Tables

| Table | Holds |
| --- | --- |
| `bnet_characters` | One row per region and name: tier, `battlenet_id`, `expect_id`, level, class, race, gender, faction, `ruleset_id`, achievement points, `last_login_at`, `last_modified`, `sections_login_at`, `main_file`, `avatar_file`, `seen_at`, `checked_at`, `next_at`, `misses`. Unique on `(region, name_key)`; index on `next_at` |
| `bnet_character_sections` | One trimmed `jsonb` body per character and section, with `fetched_at`. Primary key `(character_id, section)`, deleted with the character |
| `bnet_character_snapshots` | One row per character and login: `login_at` (Blizzard's `last_login_at`, the moment the figures describe), `level` (nullable), `figures` (`jsonb`, Snapshots), `created_at`, `updated_at`. Primary key `(character_id, login_at)`, deleted with the character |
| `bnet_achievements` | What each achievement means, read from Blizzard's static data by `battlenet:achievements` (History): `id` (primary key), `name`, `category_id`, `category`, `account_wide`, `kind` (`AchievementKind`: `level`, `skill`, `zone`, `dungeons`, `raid`, `pvp`, `reputation`, `other`), `subject` (the `PlayerClass` value of a `level`, the profession id of a `skill`, the zone name of a `zone`, else null), `amount` (the level or skill points it asks for, else null), `read_at` |
| `bnet_catalog` | The names bodies leave out, by `(kind, id)`: `stat`, `achievement`, `title`, `reputation`, `item` (from an equipped item's body), and `race`, `profession` and `specialization` (from Blizzard's static data, Names of races, professions and talent trees). `parent_id` is the class of a `specialization` |
| `bnet_guilds` | One row per region and guild: `id`, `region`, Blizzard's `battlenet_id` (unique on `(region, battlenet_id)`, since Blizzard's ids repeat across regions), `slug`, `name`, faction, `ruleset_id`, `member_count`, `created_ts`, the roster's `last_modified`, `roster_at`, `checked_at`, `next_at`, `misses` |
| `bnet_guild_members` | One row per guild and character: `(guild_id, name_key)` is the key, with `name`, `battlenet_id`, level, class, race and rank. Deleted with the guild; index on `name_key` |
| `bnet_item_icons` | One row per item id Blizzard's item media was asked for: `item_id` (primary key), `file_id` (the icon's file id, null for a miss), `url` (the copy's source address, null when the art store holds the file), `checked_at`, `next_at` (a miss's next ask). Index on `next_at` |

A character's guild is the `bnet_guild_members` row for its `name_key` in a guild of its region; `bnet_characters` holds
no guild.

`ruleset_id` is the API's ruleset id. It is the one place a character's ruleset from Blizzard lives (Rulesets): the profile
read writes it, and the kind resolver, the realm vote and the session refile read it.

A section is trimmed before it is stored: `_links`, display strings and transmog are dropped, and the names that
`bnet_catalog` keeps once (an achievement, statistic, title or reputation name is stored by id, not in every
character's body) are moved there. Quests are kept as a sorted list of ids. The registry is `Section` (id, API
path, cadence, required keys, trim).

| Section | Id | Path after `profile/wow/character/{name}/` | Cadence |
| --- | --- | --- | --- |
| Equipment | 1 | `equipment` | login |
| Media | 2 | `character-media` | weekly |
| Achievements | 3 | `achievements` | weekly |
| Achievement statistics | 4 | `achievements/statistics` | login |
| Statistics | 5 | `statistics` | login |
| Professions | 6 | `professions` | login |
| Specializations | 7 | `specializations` | login |
| Reputations | 8 | `reputations` | login |
| Titles | 9 | `titles` | weekly |
| PvP summary | 10 | `pvp-summary` | weekly |
| Quests | 11 | `quests/completed` | weekly |
| Mounts | 12 | `collections/mounts` | weekly |
| Pets | 13 | `collections/pets` | weekly |
| Toys | 14 | `collections/toys` | weekly |

**Sections by cadence.** The six login sections (equipment, achievement statistics, statistics, professions,
specializations, reputations) change with play and are read on every read that finds a new login. The eight weekly
sections (media, achievements, quests, mounts, pets, toys, titles, PvP summary) change slowly: a new-login read asks for
one only when the stored copy's `fetched_at` is over `weekly_section_days` (7) old, or when the section is not stored
at all (the first read of a character reads all 14). A new-login read costs 1 + 6 = 7 requests, plus up to 8 more once a
week. A read that finds no new login asks only for a section that is missing.

### Names of races, professions and talent trees

A profile, a roster member and a specialization hold ids, and no stored row holds the name of a race or a talent tree.
Forever has races of its own (ids 95 and 96 are Skyborne), so no list of race names is written in code: `battlenet:names`
(hourly, `ReadPlayableNames`: 14 requests, so a new deploy names races and trees within the hour) reads the static namespace's `data/wow/playable-race/index`, `playable-class/index`,
`playable-specialization/index`, `profession/index` and the nine `playable-class/{id}` bodies (each lists its class's
specializations) and upserts the names into `bnet_catalog`: kinds `race`, `profession` and `specialization`, the last
with `parent_id` set to its class. A stored professions body holds ids only, so the names reach every stored profile at
the next run, not at each character's next read.
Classes are the nine of `PlayerClass`, by `PlayerClass::fromBattlenet`. The `Equipment` section sends each equipped item's name to the catalog as kind `item` (the body has no item level:
its `level` is the level the item requires). Pages read the names through `ListCatalogNames` and leave out a word whose
name is missing. `battlenet:achievements` (daily, after `battlenet:names` has named the professions) reads what each achievement
means into `bnet_achievements` (History).

### When a profile is read again

A character is read when it has been played since its last read. `battlenet:enroll` brings a played row's `next_at`
forward (Who is read); a read that follows sets `next_at` 30 days out for every tier (`fallback_days`), so a name nobody
plays is asked about once a month, with one request that Blizzard answers 304.

| After | Next read |
| --- | --- |
| Profile read or 304, any tier | 30 days (`fallback_days`), or sooner when `battlenet:enroll` finds the name played since |
| 304 on a name seen playing since its last read (`seen_at` after `checked_at` and within the debounce) | the debounce from now: 6 hours for an Uploader, 24 for a Logged name, once; the 304 after that is 30 days out |
| `seen_at` newer than `checked_at` | `max(seen_at + 1 hour, checked_at + debounce)`, never later than the row's `next_at`; debounce 6 hours for an Uploader, 24 for a Logged name |
| 404 | 1 day; weekly after 7 misses in a row, and for a level known to be under 10 |
| 404 on a Logged row for the 15th time in a row | the row is deleted; an Uploader row is kept |
| Refused | 24 hours |
| 429, 5xx, timeout | 1 hour, or the `Retry-After` when longer |

Sections are read again when the profile's `last_login_at` is newer than `sections_login_at`, or when a section is
missing (Sections by cadence); a refused section leaves `sections_login_at` as it was. `battlenet:refresh {name?}` reads
one character, or the next due rows, by hand; `battlenet:status` prints the counts by tier, what is due and the requests
used this hour.

**The hourly request budget.** `Client` counts every request it sends to Blizzard (profiles, guilds, auctions, item
icons, names) per UTC hour in Redis, under the key `Pacer::budgetKey()`, which lives two hours. `requests_per_hour_budget`
is 21,600, 6 a second on average and 60% of the 10 a second `Pacer` allows, so a burst can still use the whole pace; it is
the share the enqueue plans against. `requests_per_hour_ceiling` (32,400, 90% of Blizzard's 36,000 an hour) is the hard
limit: when the hour's count reaches it, `Pacer::admit()` starts the shared pause until the next UTC hour, so no worker
sends another request, whatever the queues hold. `battlenet:enqueue` (every five minutes) plans against
`budget - used - reserved`, where `used` is the hour's count and `reserved` the requests the character reads already queued
will send: when it queues a read it adds the read's cost to a Redis hash (`Pacer::reservedKey()`, by character id), the job
removes it when it finishes, and an entry whose job never ran lapses after `retry_minutes`. Guild jobs and other queued work
are not in it. A read costs 15 requests when the row is missing a section or has a weekly section over `weekly_section_days`
old (a first read, or the weekly pass) and 7 otherwise (`DueRules::readCost`, which owns both numbers). The pick adds the cost
of each row as it takes it and stops at the first row that does not fit the room, so a costly row at the head is not passed
over for cheaper ones behind it; it is also capped by `enqueue_limit` (3,000). It queues Uploaders on the `battlenet` queue and
Logged players on `battlenet-bulk`, each its own Horizon supervisor with one process on the scheduler host. A row the budget
does not fit stays due and waits for a later run, the next hour at the latest. The pick order is:

1. a name claimed by a player and not hidden;
2. an Uploader;
3. a name in a guild that has an Uploader member;
4. any other name.

Within each the row that has waited longest (the oldest `next_at`) goes first. The pick queries the four classes in that
order, each in `next_at` order from the `next_at` index with its own limit, until the limit or the room is filled, instead of
ordering one query over every due row. A name whose player hid it is never picked.
A picked row is held for `retry_minutes`; its job sets the real time. `FetchCharacter` reads the profile with
`If-Modified-Since`; on 304 only a missing section, or one the cadence wants after a new login, is asked for. The budget
only limits what is queued; the per-second pace stays as it is, and the ceiling is the only limit on requests sent. A
cost is a plan: a read that finds fewer sections to ask for sends fewer requests, and the next run plans with the hour's
real count.

**Capacity, as an estimate.** Requests a day for the character reads, by names known. Assumptions: 20% of known names
play on a given day and 40% in a given week; a playing name is read 1.3 times that day (an Uploader up to four, a Logged
name once); each read costs 7 requests; each name that played in a week costs 8 more for its weekly sections; every name
costs one 304 request each 30 days. That is 0.2 x 1.3 x 7 + 0.4 x 8 / 7 + 1 / 30 = about 2.3 requests per known name a
day. Guilds, auctions, item icons and names share the same budget and are not counted. The daily budget is 21,600 x 24 =
518,400 requests, enough for about 224,000 names at 2.3 each.

| Known names | Requests a day | Average per hour | Share of the daily budget |
| --- | --- | --- | --- |
| 1,900 | 4,400 | 180 | 1% |
| 20,000 | 46,000 | 1,900 | 9% |
| 100,000 | 231,000 | 9,600 | 45% |
| 300,000 | 693,000 | 28,900 | 134% |

At 100,000 names the evening hour, taken as twice the average (an assumption), is about 19,000 requests, close to the
budget. At 300,000 the budget binds: about three reads in four go out, and the claimed names, the Uploaders and the
guilds with an Uploader go first, so the rest of the names are read days late rather than the budget being passed. A first
read of a name is 15 requests, so 300,000 names take about 4.5 million requests, 8.7 days of the budget, before any
character is current.

### Snapshots

A snapshot is the character's Blizzard figures as of one login, kept in `bnet_character_snapshots` so each character
builds a progression history from the profile reads alone, with or without the addon. `login_at` is the character's
`last_login_at`: the moment Blizzard says the figures describe, not the time of the read. A character that logs in
again gets a new row; reads of the same login share one.

A weekly section is read once a week, so a weekly figure in a snapshot can be up to 7 days old.

`RecordSnapshot` writes it from the stored sections, never from the API, and writes nothing when that login's row
already holds the same level and figures, so a read that found nothing new costs no write. `RefreshCharacter` calls it once the sections
read `Ok`, beside `sections_login_at`, so a refused or transient section writes none. It upserts on
`(character_id, login_at)` and replaces the figures of a row that exists, because a later read of the same login can hold
more sections. A character with no `last_login_at` or no figures gets no row. A name that changed hands
deletes the previous holder's snapshots with its sections; the hidden-name purge and the Logged drop delete them by
cascade with the row.

`SnapshotFigures::fromSections` builds `figures` from the trimmed sections. It keeps no name (`bnet_catalog` holds them)
and leaves out a key whose section is not stored. A map keyed by id is a JSON object, empty or not.

A snapshot is built from the stored sections, and a weekly section is read again only when its copy is over 7 days old
(Sections by cadence), so a weekly key (`quests`, `achievements`, `mounts`, `pets`, `toys`, `titles`, `honor`) can lag
the login by up to 7 days; the login keys (`stats`, `reps`, `skills`, `gear`, `talents`) are those of the login. Renders
can lag up to a week too, because they follow Media.

| Key | From | Value |
| --- | --- | --- |
| `stats` | Achievement statistics | statistic id to its quantity |
| `reps` | Reputations | faction id to `[standing tier, value within the tier]`; the value is null when the profile gives none |
| `skills` | Professions | profession id to the skill points of its highest tier |
| `quests` | Quests | count of completed quest ids |
| `achievements` | Achievements | count of completed achievements (each keeps its own date in the stored section) |
| `mounts`, `pets`, `toys`, `titles` | Mounts, Pets, Toys, Titles | counts |
| `honor` | PvP summary | honorable kills |
| `gear` | Equipment | slot type to item id |
| `talents` | Specializations | talent tree id to points spent, from the active loadout; left out when no loadout is active |

`battlenet:snapshots` writes the snapshot of every character that has a `last_login_at`, a stored section and a name
that is not hidden, from the stored sections, with no request to Blizzard and no client id needed. It reports the rows
it wrote. It is idempotent: a second run writes nothing and adds no row. It has no schedule; it seeds the first
snapshot of rows read before snapshots existed, and a character read later gets its own at the read.

### History

`ReadCharacterHistory::handle(string $name)` gives one dated history of a character that merges what Scarlet recorded
with what Blizzard knows, including the years before the addon. The sources stay apart in the database; this read is the
one place they meet; `/c/{name}` and `/players/{name}` read it once for each render (Pages). It returns null for a hidden name and for a name with no Scarlet character
and no Blizzard profile. The result is `events`, `lifetime`, `statistics` and `progress`.

**Sources.** Scarlet: `character_levels` (the time of each level), `characters.first_seen_at` and `first_level`, and
the counted `kills`, `quest_events` (completed) and `deaths`. Blizzard: the stored Achievements section (each completed
achievement with its time, `done`), `bnet_achievements` for what each means, and the snapshots (Snapshots) for the
figures at each login.

**`battlenet:achievements`** (daily, `withoutOverlapping`, `onOneServer`; `ReadAchievementMeanings`) reads the static
namespace's `data/wow/achievement/index` and each achievement's body (about 177 requests through the pacer) and upserts
`bnet_achievements`. It needs a client id. A typed parser (`AchievementMeaning`) is the one boundary: no achievement name
is written in code. A category named for a class (`PlayerClass`) with an amount in the description is a `level` of that
class; a category named for a profession in `bnet_catalog` (`battlenet:names` runs first) with an amount is a `skill` of
that profession; an "Explore Zone." achievement that is not account wide is a `zone`; the rest take their kind from the
category's words. The amount comes from the description only ("level 25", "225 skill"), so an achievement in a class
or profession category whose description states no level or skill is not a `level` or `skill`. A body Blizzard does not have (404) or
cannot be parsed is skipped; a refused or failed request stops the run and fails the command, and the rows already read
stay stored, so a partial run keeps its progress. An empty index counts as unreadable. It runs at 00:20, apart from the
hourly `battlenet:names` at the top of the hour.

**Events** are oldest first, each `{at, from, kind, label, value, source, scope}`. `source` is `scarlet`, `blizzard`
or `snapshot`; `scope` is `character` or `account`; `from` is set only for a snapshot window.

- Scarlet: one event for each level in `character_levels` at its exact time, and a first-seen event.
- Blizzard, exact for the character: a `zone` achievement and any achievement that is not account wide.
- Blizzard, account wide: a Blizzard timestamp of an account-wide achievement is the account's first, not the
  character's. `AttributeAchievement` is the one place that decides whether it is also this character's. A `level`
  achievement is the character's when its class equals `subject`, the character's level is at least `amount`, and
  either Scarlet's own time for level `amount` lies within 10 minutes of it, or the name is claimed and no other
  character of that class (or of an unknown class) on the claiming account is at or above that level. A `skill` achievement follows the same
  rule with the profession and the skill points. Any other account-wide achievement is `account` scope: it says when the
  account first did it.
- Where Scarlet has an exact time for a level, one event stays (Scarlet's) and it notes the Blizzard achievement that
  agrees.
- Snapshot windows: a level with no exact time from either source and a snapshot level above the last known one gives
  "reached level N between login A and login B": `from` is login A, `at` is login B. Each missing level gets one event.
  A reputation whose standing tier rose between two snapshots and a skill that crossed 75, 150, 225 or 300 each give an
  event the same way.

**Lifetime.** `lifetime` has a row `{key, total, blizzard, blizzard_at, scarlet_after, scarlet_total, uncounted,
before_scarlet}` for each of `kills` (statistic 107), `quests` (98) and `deaths` (60).

- With a snapshot and a Scarlet character: `total` is Blizzard's value at the latest snapshot plus Scarlet's counted
  events after that snapshot's `login_at`, and never less than Scarlet's own count: Blizzard's statistic can count fewer
  than Scarlet saw (on prod the owner's main had 565 quests turned in against Blizzard's 548 and none after its login),
  and a total below its own "recorded by Scarlet" part would contradict itself. Without a snapshot it is Scarlet
  alone; without a Scarlet character it is Blizzard alone.
- The gap is Blizzard's value at the snapshot minus Scarlet's events up to `login_at`, never below 0. It is
  `before_scarlet` when the character's `first_level` is above 1 or Scarlet first saw it after Blizzard's earliest
  achievement of that character: the addon began mid-life, so the gap is play it never saw. Otherwise it is `uncounted`:
  play Scarlet should have seen and did not (a session not uploaded, an install that was off).
- `statistics` is every statistic of the latest snapshot as `{id, name, value}`; one with no `bnet_catalog` name is left
  out. `progress` is `{at, level, kills, quests, deaths}` for each snapshot, oldest first, `at` being its `login_at`.

**Precision.**

- Blizzard stamps an account-wide achievement to the minute, and the 10 minutes of agreement are wider than that.
- A deleted sibling is invisible, so a deleted character of the same class on the account cannot block attribution.
- A claim stores its level as of the claim, so a sibling's level is the highest known: the claim's, the Blizzard
  profile's, and Scarlet's own.
- A sibling below level 10 with no snapshot is assumed not to block a `skill` attribution; a sibling with a snapshot
  skill at or above the amount blocks it.
- Blizzard's `last_login_timestamp` is when the character's figures were last saved, at logout, not when the session
  began: on prod the owner's main's last kills of a session were at 03:58 and the stamp is 04:18 (2026-12-02), and the
  profile's Last-Modified equals it. So Blizzard's value at `login_at` already holds that session, and Scarlet's events
  after it are new play.
- The siblings are the claim's characters, which Battle.net listed when the account claimed. A character made after
  the claim is unknown until the account claims again.
- When any other character of the account is hidden, no sibling proves or blocks anything: only Scarlet's own time can
  make an account-wide achievement the character's, as for a name nobody claimed, so no answer depends on a hidden
  character.
- A snapshot gives one level event for each missing level, all with the same window.

**Pages.** `App\View\Character\History` formats the answer; both pages call `ReadCharacterHistory` once for a render and
a hidden name still gets nothing (the action returns null before anything is read, and no sibling's name is drawn).

- `/c/{name}` has a History chapter after Overview, with three modules that show only when they have data.
  **Lifetime:** one total each for Kills, Quests and Deaths (`lifetime.total`), and a split line when a part is above 0:
  "N recorded by Scarlet", "N before Scarlet", "N not recorded by Scarlet", joined by " · ". The head's Kills, Quests and
  Deaths tiles show the same total when Blizzard counts the figure, so the page has one number for each (the rate under
  Kills and Quests stays Scarlet's recorded count over recorded time); a row Blizzard does not count is left out of
  Lifetime and the head keeps Scarlet's figure. Gold and items statistics show only where visitors see the character's
  economy. Scarlet's record joins the answer only for a viewer who may see the character (`visibleTo`), so
  `/players/{name}`, which has no viewer, never shows a private character's level-ups. The player page reads the history
  on its first page of fights only. **Statistics:** `statistics` grouped by the words of the name
  (`StatisticGroup`: Deaths, Quests, Honor and PvP, Travel, Gathering and crafting, Gold and items, Social, Combat, Other),
  one collapsible group each with the first open and no ids. **History:** `events` newest first, grouped by month; an
  exact event shows its date, a snapshot window reads "between {from} and {at}", an account-scope event ends with
  "account-wide", and one Blizzard confirmed ends with "confirmed by Blizzard". The newest 50 show; a native `<details>`
  ("Show N older events") holds the rest.
- `/players/{name}` has a Progression module per player page: sparklines of level and kills and a table of the latest
  12 snapshots (login, level, kills, quests, deaths; newest first), then Milestones: the latest 5 character-scope level
  and Blizzard events. It shows only when the character has a snapshot or a milestone. The work is bounded by the
  snapshots read (one row per login) and the 5 and 12 shown.

### Guilds

A character belongs to at most one guild per region, and `bnet_guild_members` is the only place that says which. A
profile read upserts the guild it names and the character's member row, and removes the character's rows in every other
guild of the region, or all of them when the profile names no guild. The profile's guild needs an id, a slug and a name
or it counts as none.

`battlenet:guilds` (every five minutes) queues up to `guild_enqueue_limit` (500) due guilds on `battlenet-bulk`; it is
its own command because guilds are another table with their own limit and one queue, while `battlenet:enqueue` picks
characters by tier. `FetchGuild` (unique per guild) asks for `data/wow/guild/{slug}/roster` with the stored
`Last-Modified`; a 304 changes only `next_at`. On a changed roster it reads the guild's own body, checks both (the guild
id must match, every member needs a name, id, level, class, race and rank) and replaces the roster whole in one short
transaction, removing each member from any other guild of the region. A body that fails the check stores nothing, is
warned about once a day and is read again in 24 hours. The roster keeps every member, below level 10 too.

| After | Next read |
| --- | --- |
| Roster read or 304, guild with an Uploader member | 1 day |
| Roster read or 304, any other guild | 7 days |
| 404 | like a Logged character: 1 day, weekly after 7 misses; the guild is deleted at the 15th miss unless an Uploader is a member |
| Refused | 24 hours |
| 429, 5xx, timeout | 1 hour, or the `Retry-After` when longer |

**The guild page** (`/guilds/{slug}`, built from `docs/comps/guild.html`) shows a stored guild of the configured region.
Its address is `{Blizzard's slug}-{battlenet_id}`: the slug alone is not unique, since two guilds of one name can differ
by faction, and the id is, so `BnetGuild::path()` is the one place that makes it. The page reads the guild by the
trailing id; a bare id and a slug that differs from the stored one answer a 301 to the stored address, and an id no
stored guild of the region has is a 404. The head names the guild, its faction, its ruleset (`RulesetKind::label()`),
the members stored and when the roster was read (`roster_at`; a guild whose roster has not been read says so and lists
nobody). The figures are Members, Level 60s, Public on Scarlet (members with a character page that is public, by the
character's own `is_public`) and Classes. **Members by class** is a bar and a list of the class counts. The **roster**
lists the visible members 50 a page, sortable by name, level, class, race and rank (`?sort=` and `?dir=`, rank
ascending by default, then level, then name) and filtered by class (`?class=`); rank 0 reads "Guild Master", a member
below level 10 is listed and dimmed, a member with a public Scarlet character links `/c/{name}` with a "Scarlet" tag,
and every other member links `/players/{name}`. A member whose player hid the name is neither listed nor counted
(Claims with Battle.net; the comp's "a player" rows are not drawn). Class and race come from Blizzard's ids
(`PlayerClass::fromBattlenet`, and the race names `battlenet:names` keeps in `bnet_catalog`); a member whose id neither
knows is listed with no class and no race. The
page is cached like the other public pages and the sitemap does not list guilds: it lists the pages the search covers,
and a guild is not a search kind.

Budget, as estimates: a guild costs 2 requests on a changed roster and 1 on a 304. About 1,500 guilds is under 3,000
requests for a first read and 1,500 a day while rosters are unchanged, about 5 minutes of the pace. A live guild of 70
members stored 176 bytes for the guild and 5.6 kB for its members (about 80 bytes a member), so 1,500 guilds of that size
are about 8.5 MB and some 20,000 member rows.

The Blizzard stand-in of the e2e lane (`e2e/bnet-stub.mjs`) is checked against the real API by `e2e/bnet-drift.mjs`,
which compares every key path and JSON type of each fixture with a live body; DEV.md, Checks before a ship, says how to run it.

### Measured size and requests

Measured on 2026-12-02 against the live API with 3 Uploaders (levels 44 to 60) and 1 Logged player (level 52).
Bytes are the average body per character, as JSON text and as stored (`pg_column_size`).

| Section | Uploader text / stored | Logged text / stored |
| --- | --- | --- |
| Equipment | 3,125 / 1,632 | 3,396 / 1,736 |
| Media | 385 / 393 | 384 / 392 |
| Achievements | 565 / 965 | |
| Achievement statistics | 876 / 1,513 | |
| Statistics | 2,538 / 1,276 | |
| Professions | 963 / 954 | |
| Specializations | 355 / 855 | 621 / 1,476 |
| Reputations | 1,264 / 1,052 | |
| Titles | 27 / 37 | |
| PvP summary | 24 / 48 | |
| Quests | 5,041 / 3,570 | |
| Mounts | 22 / 53 | |
| Pets | 397 / 578 | |
| Toys | 8 / 21 | |
| **Sections together** | **15,590 / 12,947** | **4,401 / 3,604** |

A `bnet_characters` row is about 240 to 270 bytes. `bnet_catalog` held 176 names after four characters (106 statistics,
46 achievements, 24 reputations, 3.9 kB); it grows with the names seen, not with the characters. For each 1,000
characters the sections take about 13 MB for Uploaders and 3.6 MB for Logged players, before indexes. Sizes came from
three Uploaders, so they say the order, not a distribution; the high-level quest list is the one body that grows with
play.

A first read costs 15 requests for any character (the profile and 14 sections). After that an unchanged character costs
one request, a 304 (confirmed: a second read of a live Uploader asked for the profile and no section). The four live
characters took 49 requests for the first read, when a Logged player cost 4. At 10 requests a second, 36,000 a
hour, the first read of 1,000 characters takes 25 minutes and every later day takes 2 minutes of the pace.

Logged players keep all 14 sections since snapshots (Snapshots), so the Logged column above is the Uploader column
for them, estimated at 13 MB for each 1,000 characters rather than 3.6 MB. A Logged row stored with 3 sections asks
for the other 11 at its next read. Estimates, not measured: for 1,000 stored Logged rows that is 11,000 requests once
(about 18 minutes of the pace); after that a read costs 7 requests for a new login, plus 8 once a week (When a profile is
read again has the budget and the capacity by names known).

### Auctions

The site reads Blizzard's own auction houses with the same app token and prices a market cell from them when a
house is mapped to it and fresh (Imported market prices). `GET /data/wow/ruleset/{id}/auctions/` (dynamic namespace
`dynamic-forever-{region}`; the path needs its trailing slash and the ruleset in it is ignored) lists the houses, and
`.../auctions/{house}` and `.../auctions/{house}/commodities` give a house's item listings and that house's commodity
listings (stackable goods are listed per house, not for the region). Blizzard answers 304 to `If-Modified-Since` on a
house body; the commodities are always read without it.

- **Houses.** `auctions:map-houses` (every 6 hours) and `auctions:pull` file the index in `bnet_auction_houses`: the house
  id, region, name, a faction taken from the name (`Alliance`, `Horde`, and `neutral` for Blackwater's houses) and a
  nullable ruleset, null until the house is mapped. The index does not say which ruleset a house belongs to, so
  `MapAuctionHouses` fingerprints each unmapped house against the AHledger cells of its faction that are free and were
  scanned within `auction_match_hours` (48): the share of the items both list whose units for sale agree within
  `auction_tolerance` (10%, at least one unit) of the cell's, over at least `auction_min_items` (50) items, must be at
  least `auction_min_share` (0.6) and lead the next cell by `auction_margin` (0.2). One cell takes up to
  `auction_max_siblings` (3) houses of one faction; a house that matches no cell stays unmapped and writes no prices.
  A neutral house is mapped the same way when AHledger has a neutral cell, and is not read while it has none. A house
  the run read that is still unmapped at its end (no match, an empty book, a refused body) records `match_failed_at` and
  is not read again for `auction_retry_hours` (24); the index entry carries no listing count, so an empty house is
  skipped by the same rule, not before its first read. `mapped_by` records `fingerprint` or `manual`, and a manual
  mapping is never changed.
- **Reading.** `auctions:pull` (hourly, at :07) dispatches one `PullBattlenetAuctions` job for each
  mapped cell (bounded: 300 s, 2 tries, 512 MB) to the `battlenet-auctions` queue, where the map job (900 s) also runs; its Horizon supervisor has one process, a 900 s timeout, 2 tries and 768 MB. The reads of a cell end within `auction_cell_seconds` (240): every request waits at most `stream_timeout` and never past that deadline, and a cell that runs out of time stores nothing (a partial cell is never stored) and answers `retry`. A house body is parsed in chunks by `HouseRead`,
  never with one `json_decode` (a large house body takes about 240 MB decoded; the chunk reader peaked at about 52 MB
  over a 44 MB baseline), up to `auction_max_bytes` (96 MB). `AuctionBook` prices a listing per unit: an item listing at
  `intdiv(buyout + intdiv(quantity, 2), quantity)`, a commodity at its `unit_price`; the median is weighted by units and
  a listing with no price counts units only. A cell of one house asks with `If-Modified-Since` and a 304 ends the read
  before the commodities; a cell of several houses always reads them.
- **Settling.** A cell's job only reads and stores. `auctions:pull` queues one `SettleBattlenetAuctions` job after the
  cells (unique, 180 s, on the same one-process queue, so it runs after them): it runs `ChooseActiveMarkets` once and
  builds the install market table once, when an enabled market flipped or stored a scan since the last build
  (`SettleMarkets`), however many cells stored. AHledger's import ends in the same step.
- **Storing.** `StoreAuctionPrices` writes each item's day row in the cell's `bnet.{ruleset}.{faction}.{region}` market:
  `low` (lowest unit price), `min_buyout`, `median`, `quantity` and a null `sold_x10`. The scan time is the newest
  house's `Last-Modified`, and a scan not newer than the market's stored one is skipped (`same scan`). A scan's `median_7d`
  and `median_30d` are copied from the item's previous row (else the row's own median) and `auctions:roll` (daily at
  00:25) sets them for each Blizzard market's yesterday and today from the market's own daily medians (`percentile_cont`
  over 7 and 30 days).
- **Failures.** A body that is not the shape the code reads is `Refused` at the boundary with one logged warning a day
  (`Refusals::warn`) and nothing stored; 429 and 5xx are `Transient` and share the client's pause.
- **Checks.** `e2e/checks/auctions.mjs` runs the whole path against `e2e/bnet-stub.mjs`; `e2e/bnet-drift.mjs` compares the
  index, a house body and its commodities with the live API.

### Renders

The site keeps its own copy of each character's render and serves it, so a page and the app never load an image from
Blizzard. The Media section holds the addresses; `FetchRenders` runs at the end of `RefreshCharacter`, after the
sections are stored, so it is part of the `FetchCharacter` job and each download passes the `Pacer`. A render follows
the Media section, which is a weekly section (Sections by cadence), so a render can lag a changed look by up to a week.
A download goes to the render origin, not the API, and is not counted in the hourly request budget.

| Render | Media key | Column | Tiers |
| --- | --- | --- | --- |
| Full body | `main-raw` | `bnet_characters.main_file` | Uploader |
| Avatar | `avatar` | `bnet_characters.avatar_file` | Uploader, Logged |

- **Files.** The `renders` disk (`RENDERS_ROOT`, `storage/app/renders` in development, the `renders` compose volume in
  production) holds `<first two hex of the name>/<name>`. The name is the sha1 of the address plus `.png` or `.jpg`, so
  the column holds only the name: the stem says which address it came from and the extension says what the bytes are.
  An address that is already stored is not asked for again, and a new address stores a new file.
- **Download.** `Client::download` asks only addresses under `render_origin` (`https://render.worldofwarcraft.com`) and
  streams the body to a temporary file with no token. It accepts only `image/png` and
  `image/jpeg` whose first bytes agree with the type, and at most `render_max_bytes` (4 MiB). A 429 or 5xx is
  `Transient` (the row is read again later), a 404 is `Missing`, anything else `Refused`; the row's other data is kept.
- **Route.** `GET /game-art/renders/{file}`, where `file` is 40 lowercase hex digits and `.png` or `.jpg`; any other
  name is a 404. It streams from the disk with `Cache-Control: public, max-age=31536000, immutable`, with no session
  or cookie, because the same name is always the same bytes.
- **Prune.** `renders:prune` runs daily and deletes a file no row names once its modification time is older than
  `render_grace_days` (7). A replaced file is touched when its row stops naming it, so its grace starts
  then. A deleted row's files, and the files of a row a name change reset, are unnamed from that moment and go at the
  next run once they are older than that. A file any row still names is never deleted.
- **Backups.** Renders are re-fetchable from Blizzard, so they are not backed up.

### Item icons

The game-art map (`items/items.json`, Art and game layer) lacks items that only Forever has, so a gear slot or loot row
for one drew no icon. The site learns each such item's icon from Blizzard's item media, `GET /data/wow/media/item/{id}`
in the static namespace, and keeps its own copy, as it does for renders.

- **Learn.** `battlenet:item-icons` runs every five minutes (without overlapping, on one server) and queues
  `FetchItemIcons` on the bulk queue: unique, one at a time, bounded by `item_icon_limit` (30 items a run, so a run stays
  inside the job timeout) and stopped at the first slow-down. It asks only for the item ids in stored Equipment sections
  (`bnet_character_sections`, section 1) that neither the art map nor `bnet_item_icons` holds, then for a miss whose
  `next_at` is due. Every call passes the `Pacer`. It does nothing without a client id.
- **Body.** The asset named `icon` (else the first) gives `file_data_id` and an address under `render_origin`; the icon
  file id is the address's basename. A body without one is `Refused` (a logged warning a day) and marked.
- **Misses.** A 404 stores a row with no `file_id` and `next_at` after `item_icon_retry_days` (7), so the item is not
  asked again meanwhile. A refused body, or a download that fails, is marked until `DueRules::afterRefused()`. A 429 or
  5xx stores nothing and ends the run.
- **Copy.** When the art store already holds `items/icons/<file>.png`, the row keeps only `file_id`. Otherwise the file is
  downloaded once with `Client::download` (the checks under Renders: only `render_origin`, `image/png` or `image/jpeg`,
  at most `render_max_bytes`) to `icons/<file>.<png|jpg>` on the `renders` disk, and the row keeps the address. A row
  whose copy is gone from both stores is deleted at the start of a run, so its item is asked for again. `renders:prune`
  never deletes these files: it takes only the 40-digit hex names.
- **Serve.** `ItemIcons::icons` answers from the art map first, then from `bnet_item_icons` for the items the map left:
  `/item-icons/<file>.png` when the art store holds the file, else `/game-art/icons/<file>.<png|jpg>`, streamed from the
  `renders` disk with the renders' immutable year cache (the name is the file id, which always holds the same bytes). A
  page still reads the cache once: `LearnedItemIcons` puts the answers in one `Cache::many`, five minutes, `''` for none.
  `/item-icons/item/<item id>.png`, which the app uses, stays on the art map alone.
- **Without a client id** nothing is learned and the pages show what the art map has, as before.
- **Checks.** `e2e/checks/item-icons.mjs` runs the path against `e2e/bnet-stub.mjs`: a learned item gets an icon address,
  a 404 item is marked and not asked again, and without a client id nothing is asked. `e2e/bnet-drift.mjs` compares the
  media body's shape with the live API.

### Hidden names

A name whose claim is hidden (Claims with Battle.net, Hidden) is not read, kept or shown. `PickDueCharacters` never
picks it, `EnrollSubjects` gives it no row, `RefreshCharacter` returns without a call when it was picked before the
hide, and `RefreshGuild` leaves it out of a stored roster. `battlenet:purge-hidden` runs daily at 03:30, before
`renders:prune`, and deletes the name's `bnet_characters` row (its sections and snapshots go by cascade, and its render files are
named by no row after that, so the prune deletes them once older than the grace days) and its `bnet_guild_members`
rows. No row is kept to skip the name: the skip is the claim itself. A name unhidden, or whose claim is deleted, is
enrolled by the next hourly `battlenet:enroll` and read again from scratch. Readers (`ResolveCharacters`,
`ListGuildRosters`) leave a hidden name out whether or not the purge has run.

### The app's armory answer

`GET /api/v1/installs/me/armory` gives the app everything above that the site holds of the characters of its install
and account, so the app keeps the same facts the pages show. One Action resolves each name from its sources by a
precedence table kept as data (`Fact::order()`), and the answer carries the source of each fact. The tag is worked out
from a few aggregates, so a repeated read costs no body build. Fields, tag and size are in [API.md](API.md).

Each character carries a `history` (`ReadArmoryHistory`): the Lifetime rows Blizzard counts and the latest 5
character-scope milestones of `ReadCharacterHistory`, each milestone with `from` when it is a snapshot window, read for
the install's account so the owner sees their private characters. The website's pages and the answer pick the milestones
and split a Lifetime total in one place (`HistoryDigest`), so they cannot drift apart. The key is additive; a client that
predates it ignores it, and the app shows its own figures when it is missing. The snapshot points are not in the answer,
since no client reads them.

The history is kept for each name under a fingerprint of what it is read from (`ArmoryHistoryPrint`: the character's
update time and whether the viewer sees it, its claim, Blizzard's profile, snapshots, section count and latest section
read, the claim's other characters, and the achievement meanings), under a key of the viewer, so a rebuild after a
session upload reads again only the names that changed. The fingerprints are taken before the characters' facts are
resolved, so a source that moves during a build leaves an older fingerprint and the next build reads that name again. A
read that fails on the database fails the build. The body is kept under the revision (`ArmoryRevision`), which moves with the same sources from aggregates only: the
characters' `updated_at` (set by every store of a session), `sessions_decoded`, last seen time, visibility and first
level, the snapshots' count and latest login, the content of the achievement meanings (their daily `read_at` is not
part of it), and the install's account. A poll that holds the tag costs no history read.

### Privacy

Every body read is public on Blizzard's own pages. The site holds no token of a player: the app token is the site's
and never leaves the server. The rows are keyed by character name and carry nothing of an account. A Logged row exists
only for a name that a combat log named, and goes after 60 days without a sighting. What a page shows of a character
who has not uploaded is the Privacy table's call, not this section's; this section only stores. A name its player hid
is not stored at all: the daily purge deletes its rows and the scheduler skips it (Hidden names).

## Security

**Install keys.** On first use the app makes an Ed25519 key pair and keeps it in the Windows
credential store. `POST /api/v1/installs` registers the public key. Every upload request carries

```
Scarlet-Install: <install id>
Scarlet-Time: <epoch seconds>
Scarlet-Signature: base64(Ed25519(method \n path \n time \n SHA-256(body) hex))
Scarlet-Site: <host>
```

The signature names the host the app dialled (the `Scarlet-Site` line of the message, docs/API.md, Signing), and the
server refuses a signature whose site differs from the host the request reached or from the host the install
registered on, so a relay or redirect cannot reuse a signed request against another host. A signature without the
site line, from a client predating it, carries no host and keeps working until its install sends a request with one;
after that the server refuses the install's signatures without it (`site_required`).

The server refuses a time more than 300 seconds off and remembers signatures per host for 600 seconds (a time up to
300 s ahead is valid for up to 600 s), so a request cannot be replayed. Ed25519 is deterministic: the same request signed in
the same second repeats its signature and counts as a replay, so a retry signs again with the new time. Bearer tokens were the alternative; a signature never puts a secret on the wire and a database leak yields
nothing that can upload.

**Who owns a character.** No check can prove it: the recording is a file on the player's PC, and anything shown or
typed in game ends up in that same file, so a claim code in game proves nothing more than the upload itself. The
design says so plainly instead of pretending:

- The first install to upload a name holds it. A second install can upload the same name only when both belong to one
  account.
- A claim with Battle.net (Claims with Battle.net) does prove it, and beats the rule above: a claimed name is uploaded
  only by installs of the claimant's account.
- A character page is public from its first upload; its owner can make it private. Gold and trades stay hidden
  unless the owner switches "show economy" on.
- Each decode runs plausibility checks (time order, session length against the clock, experience against the level
  table, level gains against played time, kill, cast, movement, damage, money and activity rates, the played counter
  and, across sessions, dates outside 2019-08-25 to one day past decode time, overlap and a counter that runs ahead of
  the clock). A part's session outside the transport window (2000-01-01 to one year ahead) is refused with 422 at the
  manifest and the parts request, while one clock-skewed session inside that window still lets the character's honest
  sessions upload and is flagged on ingest. A character that fails is kept but left out of leaderboards, feats,
  standings and shared tables until the data stops failing.
- A report link on public pages; a held name can be released by the account that holds it or by the operator.

**Limits.** Registration: 5 installs per address per hour. Upload: 4 MiB per request, 64 MiB decompressed, 200 MiB per
install per day, 50 characters per install, and the zstd window is capped so a small body cannot expand without
bound. Requests are rate limited per install and per address with Laravel's limiter; an IPv6 address counts by its
/64. The public read API needs an API key: it allows 600 requests a minute per account, answers a request with no key
`401 missing_key`, caps bad keys at 10 a minute per address, keeps each answer 30 seconds at the origin and cancels a
query after 10 seconds (docs/API.md). Revoking an install on the account page stops its key at once.

**Public pages.** The pages run the same reads as the public API, so a client looping over them would reach the
database through php-fpm's few workers. They carry their own protection: 240 requests a minute per address bucket
(`App\Support\ClientAddress::bucket` — an IPv4 address as it is, an IPv6 address by its /64), counted by Laravel's
limiter on every route of `routes/pages.php`; `statement_timeout` 10 s on every statement a page request runs; and
the answer to an anonymous visitor kept in the cache for the edge TTL under a key that keeps only the query
parameters the pages read and served up to four minutes more while one request builds it again, so a junk parameter
such as `?x=1` cannot bypass the edge cache and reach the origin and a burst of visitors on a stale answer costs
one build instead of one per visitor.

**Accounts.** Sign-in is Laravel Socialite with Battle.net, authorization code with a `state` check. Battle.net is the
only way in: a claim (Claims with Battle.net) needs it, and the owner removed Google sign-in on 2026-12-02 so players
are not asked to choose. `/login` shows Battle.net alone and `/auth/google/redirect` and `/auth/google/callback` answer
404. Identities with provider `google` stay in `identities` (the admin list and realm votes read them) and no new one
is made; the account page lists Battle.net only. Battle.net cannot be unlinked, since it would leave the account with
no way in; deleting the account is how a player leaves.

An account whose only sign-in is Google cannot sign in any more. Its player signs in with Battle.net, which makes a new
account, and claims their characters, which moves them (Claims with Battle.net, A claimed character). The app's
install still belongs to the old account, so `LinkJudge` lets a link code of an install whose account holds no
Battle.net identity be redeemed by another account (`Ready` instead of `OtherAccount`), and `LinkInstall` moves the
install, and the characters it sent that the old account held, to the new account. Only the install's own key signs a
link code (Linking the app), so only the player's PC can ask for the move; `IssueLinkCode` issues a code for an install
of such an account too, and answers `409 already_linked` only when the owner holds Battle.net. `GET /installs/me`
answers `relink` true for an install whose account holds no Battle.net, and the app offers "Link to my account" while
`linked` is false or `relink` is true. `linked` keeps its meaning (an account owns the install), so an older app reads
it as before and does not offer the move.

Stored per identity: provider and the provider's subject id, and for Battle.net the BattleTag
(`identities.battletag`, from `/oauth/userinfo`, written at every Battle.net sign-in and claim; the subject is the
Battle.net account id). Not stored: email, name, picture. No feature needs an email address, so the scopes ask for
none: sign-in asks for `openid` and `wow.profile`, the second so every sign-in claims the account's characters (Claims
with Battle.net).
The BattleTag shows only to its account, beside the linked Battle.net on `/account`.
Sessions are Laravel's own, cookie based. A sign-in is remembered: the `remember_web_` cookie keeps the browser
signed in for 30 days (`AUTH_REMEMBER_MINUTES`) after the session itself lapses, and signing out clears it and
changes the account's `remember_token`, so a copied cookie stops working. Client ids and secrets come from the
environment.

**The privacy modal.** Each character of `/account` and `/account/privacy` has a native `<dialog>` with its three switches: public page, show gold and trades, show session pages (`CharacterSwitch`). A switch saves when it changes (`SetCharacterSwitch`), the economy and session switches are disabled while the page is private, and the dialog closes with Escape or its Close button and returns focus to the button that opened it (`resources/js/site/dialog.js`). Each character is a `CharacterCard` Livewire component of its own holding the three switch values, so a switch sends and re-renders that character alone and reads no row of `parts`. A click closes the dialog only when it and the press before it are outside the dialog's rectangle, so its side margins and a drag that ends outside leave it open. The sharing groups are account-wide, not per character, and stay on `/account/privacy`. The old anchors of the single account page (`#sharing`, `#keys`, `#uploads`, `#delete`) are redirected in the browser from `/account` to the page that holds the section (`resources/js/site/account-anchors.js`).

**API keys.** The public read API (`/api/v1/public`) answers only a request that carries a key. A key is a Sanctum
personal access token with the one ability `public:read` (`Account::API_ABILITY`), made on `/account/api-keys` and
sent as `Authorization: Bearer <key>`; a key in the query string is never read. Only an account with a Battle.net
sign-in can make one (`CreateApiKey` refuses otherwise, and `/account/api-keys` shows one line that links Battle.net instead of
the form); deleting the account deletes its keys. An account holds at most 10 keys. A key expires after 30
days unless its maker picks 60 or 90 (`personal_access_tokens.expires_at`, at most `Account::API_KEY_MAX_DAYS`);
`/account/api-keys` lists each key's expiry, shows an expired one as expired and lets the account delete it, and `PublicApi`
refuses an expired key, and a key whose account has no Battle.net sign-in (one indexed lookup on `identities`), like an unknown one. The migration that added expiry deleted the keys of accounts without Battle.net and gave the other keys that predate it 30 days from the migration. The local development sign-in can make a Battle.net identity (`POST /auth/development` with `as=battlenet`) and
expire the account's keys of one name (`POST /auth/development/expire-keys`), drop its Battle.net identity and keep its keys (`POST /auth/development/drop-battlenet`) or make the parts of one of its characters older (`POST /auth/development/age-uploads`, for the checks of the 24 hour upload list), under the same gate as the sign-in itself (a local
environment with `SCARLET_DEV_LOGIN` on), so the end-to-end lane can make keys, and check that a key of an account without Battle.net is refused. The site's own
pages never use a key: the world map reads its heat from `GET /map/density`, a route of `routes/pages.php` that runs
the same `WorldDensity` Action under the page limit and the page cache, says `X-Robots-Tag: noindex`, and keeps its answer
gzipped and only up to 1 MB packed (`PackedAnswer`, which `PublicApi` uses for its own answers too).

**Linking the app.** In Settings the player presses "Link to my account". The app asks the API for a link code
(a signed request), shows it and opens `/link?redeem=<signature>` in the browser. The player signs in and types the
code the app shows; the install now belongs to the account only when the typed code matches the signature. A link
someone else sends fills in no code, so it cannot link an app whose code the player has not read. The app polls `GET /api/v1/installs/me` until it sees the link. The code lives 10
minutes and works once. The app holds no account token: its key stays the only credential.

The app can also undo this. `DELETE /api/v1/installs/me/link` detaches the install from its account and leaves
the account's characters and their data on the account. The install keeps the groups the account refused, loses
its access to the account's characters, and no character of the account can be claimed through it later. `DELETE
/api/v1/upload/characters/{character}` removes one character the install's owner uploaded, with its parts and rows,
and frees its name.

Uploading works without an account. An account adds the private views, the public switch per character and control
from the browser.

### Claims with Battle.net

A player claims their characters by signing in to Battle.net: Blizzard's profile API lists the WoW Forever characters
of the Battle.net account that signed in, so a claim proves what an upload cannot. A claimed name beats the
first-uploader rule, and its claimant can hide it from other players' pages, which a player who never uploads could not
do before.

**What Battle.net answers.** Proven on 2026-12-02 with a real sign-in on region `us`: the authorization code flow with
the scopes `openid wow.profile` returns a token whose `scope` is `wow.profile openid`, and
`GET https://us.api.blizzard.com/profile/user/wow` with the header `Battlenet-Namespace: profile-forever-us` answers
200 with

```json
{
  "id": 0,
  "wow_accounts": [
    {
      "id": 0,
      "characters": [
        {
          "character": {"href": ".../profile/wow/character/<name>-<surname>?namespace=profile-forever-us"},
          "protected_character": {"href": "..."},
          "name": "Name", "surname": "Surname", "id": 167772164, "level": 52,
          "playable_class": {"id": 9}, "playable_race": {"id": 8}, "gender": {}, "faction": {},
          "ruleset": {"id": 2, "name": "Normal"}
        }
      ]
    }
  ]
}
```

with no `realm`. Every character of every WoW license of the account is listed, level 1 ones too; the character profile
behind `character.href` answers 404 under level 10, so a claim reads the list only. The `id` is the 8 hex digits of
the character's GUID: `Player-4725-0A000004` is `id` 167772164 (`0x0A000004`), checked against two characters whose
GUIDs the addon recorded. The `<server>` part of the GUID is not in the answer, and the `id` alone is not unique: in
the owner's local Forever combat logs (63,695 player GUIDs on 10 servers), 37 tails belong to two different players on
two servers. A claim is therefore the pair (`id`, `Name-Surname`); names are unique on Forever at a time, so the pair is one
character. Pages and uploads still go by the name alone (A claimed character, Hidden), since a GUID in an upload is the
uploader's word. Community reports say the list trails a
logout by 20 to 40 minutes, so a character made today may need a later claim. `profile-forever-{region}` follows
`BATTLENET_REGION`; only `us` is proven. The same answer under `profile-us` lists the retail characters, and
`profile-classic-us` and `profile-classic1x-us` answer 404 for this account.

**The round trip.** Every Battle.net sign-in claims: registering, signing in again and linking Battle.net to a
signed-in account all send the browser to Battle.net with `openid wow.profile` (`SignInDriver::BATTLENET_SCOPE`, one
space-separated value, since the driver joins a list with `+` and the query string would send `%2B`) and a `state`, so
Battle.net's consent screen names WoW profile access to everyone who signs in. Since 2026-12-02 the claim needs no
button; before that, sign-in asked for `openid` only and only the button claimed. `/account/privacy` keeps a "Claim
characters with Battle.net" button for a character made since the player signed in: it goes to
`GET /auth/battlenet/claim`, which puts the claim in the session and starts the same sign-in, so the callback ends on
`/account/privacy` with the count. Battle.net accepts only registered redirect URLs, so both come back through
`/auth/battlenet/callback`:

1. The answer's subject goes through `SignIn`. Only `SignedIn` (the identity's account, made now if it is new) and
   `Linked` (the signed-in account has this Battle.net identity, or had none and now has it) claim, for that identity,
   so a token claims only for the Battle.net account it belongs to. `Taken` and `OtherSubject` end with their usual
   notice and claim nothing. The development sign-in has no token and claims nothing (Development).
2. `ClaimWithBattlenet` hands the token from the code exchange to `ReadBattlenetCharacters`, which reads `/profile/user/wow` in `profile-forever-{region}` once, at
   `https://{region}.api.blizzard.com` (`https://gateway.battlenet.com.cn` for `cn`). The token is used for that
   request and dropped: nothing reads Battle.net again later, so nothing needs a refresh token and no token is stored.
3. `ClaimBattlenetCharacters` replaces the identity's claims with the characters of the answer, in one transaction.
   A 200 with no Forever character removes them all; any other answer (a 404 for an account with no Forever license,
   an error, a timeout) changes nothing. A sign-in goes on either way and ends where a sign-in ends, with its usual
   notice. The button's round trip says "Battle.net did not list any WoW Forever characters." for no list or an empty
   one, and otherwise counts the characters claimed.

Stored per claim (`character_claims`): `identity_id` (the Battle.net identity, cascade on delete), `battlenet_id` (the
`id`, a bigint), `name` and `name_key` (`Name-Surname` from `name` and `surname`, keyed by `Character::keyFor`),
`hidden` (default false), `claimed_at`, `wow_account_id` (the `wow_accounts[].id` that lists it) and `profile`
(jsonb, the character's entry exactly as Battle.net gave it: level, class, race, gender, faction, ruleset and the links),
rewritten at every claim. `name_key` is unique: one player holds a name. The BattleTag of the answer's `/oauth/userinfo`
goes to the identity (Accounts). Not stored: the token, which is a credential and not information about the player,
and which nothing needs after the one read. `protected_character` (gold and position) is never read.

Replacing a claim set, in one transaction: the identity's rows are deleted and written again from the answer, and
each keeps the `hidden` of this identity's earlier row with the same `battlenet_id` (a rename in game keeps the
switch with the character, not with the name); a row of another identity with the same `name_key` is deleted, since
Blizzard's newer answer says who has the name now, and the name starts shown. A claim id therefore changes at each
claim. Two identities that claim one new name at the same moment meet the unique `name_key`; the loser runs once
more and moves it. Deleting the account deletes the identity and
with it its claims, so the names show again.

**A claimed character.** A claim takes the `characters` row of its `name_key`, in the same transaction:
`characters.account_id` becomes the claimant's account, whatever GUID the row has, because an upload's GUID is the
uploader's word and anyone can send one, and a squatter who sent a made-up GUID would otherwise keep the name from its
player. A GUID whose tail is not the claim's `battlenet_id` is cleared, and the claimant's next upload sets it. The
installs of other accounts and of none lose the character (their `install_character` rows, and `first_install_id` when
it is one of them), so none can upload to it, rename it through its GUID, read it through the install API or delete it.
An older character that held the name before its player deleted it is taken with the name too, and its pages show
its history under the claimant until the claimant makes it private.
`ClaimCharacter` checks claims first: an install may upload a claimed name only when it belongs to the claimant's
account. An install that already held the name, of another account or of none, gets `409 name_held` at its next
manifest, sync or batch that names it. What it uploaded before stays with the character, whose switches (public page,
economy, sessions) and data are now the claimant's on `/account`, as any owner's are; linking that install to the
claimant's account lets it upload again. A claim with no `characters` row changes no row, and the first upload of
the name from the claimant's account makes one as usual. Since sign-in claims, a new player's own app usually meets
this: it uploads before its player has an account, the sign-in that "Link to my account" leads to claims the name from
that unlinked install, and its uploads get `409 name_held` until the link is confirmed a moment later. The app keeps its
files and sends them again, and the linked install's next manifest holds the character again (e2e
`anUnlinkedInstallGetsItsClaimedNameBackOnceLinked`).

**Hidden.** Each claim on `/account/privacy` has a switch "Show Name-Surname on other players' pages", on by default,
with the state ("Shown" or "Hidden") and the line "Off: other players' pages show “a player” in place of Name-Surname,
and its Battle.net data is deleted." beside it; its `setShown` calls `SetClaimHidden` with the opposite. The switch reads on for a
shown name, like the Public page switch, because a switch that read on for hidden was taken for "claim this character"
and hid every name of the account that claimed (owner, 2026-12-03).
A hidden name:

- `/players/{Name-Surname}` answers 404, and no page links it: the fight table, death hits, the top player of a fight
  listing and `/c/{name}` (`FightRows::playerHref` gets no hidden name).
- Reads "a player", unlinked, wherever another player's name is printed on a public page or a public API answer:
  `/fights/{id}` (players, the per-player detail, the player who landed a death's last hits), the top damage player
  of logged fights on `/encounters/{id}` and run pages, a run's deaths, roll winners and other Scarlet players, a
  character's death log, "What killed" and session recap (moments, top killers), the battleground scoreboards of
  `/c/{name}/battlegrounds`, the hardcore replay, fallen and odds pages, and the killer tables of dungeons, zones and
  stats. The player's figures still count: a fight keeps the row, its class colour and its numbers.
- `/c/{name}` follows its own switches as before; hiding changes neither them nor the character's own pages.

One check decides it, `App\Support\HiddenPlayers`: the `name_key` of the hidden claims, read once per request. A name
is hidden when its key matches, whatever GUID a log gives it (a `combatants` or `fight_players` row) or none (a
`deaths.killer`, a `loot_rolls.who`, a `battleground_scores` row, a pseudonym resolved by `ResolvePlayerName`). A
log's GUID is its uploader's word, so matching the tail too would let anyone show a hidden name by uploading a log
that gives it another GUID; an older character that held the name is hidden with it. Strings pass
through `PlayerNameShape::display` and the combat log reads (`ShowFight`, `ShowPlayer`, `FightTotals::top`,
`FightDetails`); the readers that print a name without either (`Timeline`, `Recap\Top`, `CharacterBattlegrounds`,
`RunShared`) call it themselves. `RunShared` returns a hidden member of another account unnamed and not public, so
`RunSharedLoot` lists no loot and no roll of it and a roll it won reads "a player".

Hiding is everyone's view, the claimant's included, so an anonymous page and a signed-in page agree. A switch shows on
the next page built: pages are kept 60 seconds at the edge and served up to four minutes more while one request
rebuilds them, and the public API 30 seconds, so a change can take up to five minutes to reach every page. The
account's own private pages (`/account/sessions` and `/account/together`, which list
the players the uploader grouped with) keep the names, since only the uploader sees them.

**Limits.** A player renamed in game is hidden under the new name only after another claim; the old name stays
hidden until then. A name that changed hands is hidden for every holder while its claim is hidden. A Battle.net answer
of 200 without a `wow_accounts` list changes nothing, like an error. A character the list lacks (made in the last
40 minutes) cannot be claimed until it appears.

**Development.** `POST /auth/development/claim` (behind the development sign-in's gate) takes `characters`, a list of
`{id, name}` pairs (an empty list clears the claims), and runs `ClaimBattlenetCharacters` for the account's development
Battle.net identity (`SignIn::DEVELOPMENT_BATTLENET_SUBJECT`, or `SignIn::DEVELOPMENT_BATTLENET_SUBJECT_SECOND`), so the
end-to-end lane claims and hides a fixture player without Battle.net. The sign-in form's `as=battlenet-2` signs in or
links the second identity, so the lane can have two accounts claim one name. `e2e/checks/claims.mjs` drives both.

## Privacy

| Data | Public | Signed-in owner | Notes |
| --- | --- | --- | --- |
| Global and per-ruleset rollups | yes | yes | Every upload counts. Buckets under the character threshold are not shown |
| Creatures, items, zones, quests, drop rates | yes | yes | Game facts, with no character attached |
| A character's page | only when its owner switched it to public | yes | Off by default |
| Leaderboards | public characters that pass the plausibility checks | | |
| Gold, mail, trades, auctions of a character | no, even on a public page, unless the owner also switches "show economy" on | yes | |
| Other players' names | yes, as the game gave them | yes | Chat carries counts only. A pseudonym from an old part with no `pn` line reads "a player" |
| A combat log fight (`/fights/{id}`) | yes, whoever uploaded it | yes | Public even when the character that uploaded it is private: the uploader is one combatant among many and the page names no upload. The owner can reverse this pick. A player can still switch the `combatlog` sharing group off, which takes their upload out of the fight (Combat log fights) |
| A player seen in a log (`/players/{Name-Surname}`) | yes, any combatant, uploader or not, unless the player claimed the name with Battle.net and hid it | yes | The page lists the player's fights and latest loadout and links `/c/{name}` only when a character of that name exists and is public. A hidden name answers 404 and reads "a player" on other players' pages (Claims with Battle.net). A name with no logged fight is a page too when Blizzard's profile or a guild roster holds it: head, gear and talents, or the roster head, from the same public facts as `/c/{name}` and the guild page, never for a hidden name |
| Blizzard's modules on a character page (`/c/{name}`) | yes, on a public character page, for a stored profile of the name | yes | The render, guild, achievements count, merged skills and reputation, collections, titles and gear durability, and the Lifetime, Statistics and History blocks, from the same public facts as `/players/{name}`; never for a hidden name, and nothing shows for a name with no stored profile |
| Claimed characters | no | yes, on `/account/privacy` | Each claim's Battle.net character id, `Name-Surname` and entry as Battle.net gave it, and its hide switch; the BattleTag beside the linked Battle.net on `/account`. No token |
| Guild names of other players | yes | yes | |
| A guild (`/guilds/{slug}`) | yes, any stored guild of the region | yes | The roster of the guild Blizzard publishes, without the names their players hid (Claims with Battle.net). A member links `/c/{name}` only when that character is public |
| Raw parts | no | download of their own | |
| Scarlet errors (`errors` group) | no | no | The operator's `/admin/errors` page only (Scarlet errors). The owner sees the group's size on the storage page and can switch it off |
| Addresses that called the API | no | no | Kept 30 days for the operator's `/admin/api` page, then deleted (Admin) |
| The app build and system an install last sent | no | no | The install's User-Agent, for the operator's `/admin/clients` page (Admin) |
| A Discord webhook URL | no | masked, never the token | Stored encrypted; the owner opts in per webhook and per event (Discord webhooks) |

## Discord webhooks

A player can opt in to have milestones of their public characters posted to a Discord channel through a webhook URL
they paste on `/account`. Discord is the one outside service the site posts to; the owner allowed it as an exception
on 2026-11-30: opt-in only, events that are public by the site's own rules only. Nothing is posted until the player
adds a webhook, and a player who never does is not touched.

**The Discord section of `/account`** (`#discord`, the `account.discord-webhooks` Livewire component, under Sign-in
methods and Linked installs). Two slots, Personal and Guild, each holding one webhook. An empty slot shows a URL field
and the four event toggles with an Add button. A filled slot shows the URL masked (`discord.com/api/webhooks/{id}/`
and bullets, never a character of the token), the toggles, a Save button, Send test and Remove. A URL typed into a
filled slot replaces the stored one; left empty it keeps it. The toggles are **Level 40, 50 and 60**, **Legendary and
Scarlet feats**, **Dungeon personal bests** and **Hardcore deaths**, all off until the player turns them on. A webhook
that Discord answered with 401 or 404 is disabled, shown as "Disabled: Discord no longer accepts this webhook (404)",
posts nothing, and is enabled again by saving a new URL. Remove deletes the row and its ledger.

**The URL.** `https://discord.com/api/webhooks/{id}/{token}` or the same on `discordapp.com`: https, no port, no user
info, no query, an all-digit id and a token of letters, digits, `_` and `-`. An address on `ptb.discord.com` or
`canary.discord.com` is stored as the same address on `discord.com` and held to the same rules. Anything else is refused with "Paste a
Discord webhook URL." and nothing is stored. In the local environment only, `scarlet.discord.local_origin`
(`SCARLET_DISCORD_LOCAL_ORIGIN`) names one more http origin that a development capture server answers on; it is `null`
and ignored anywhere else. `discord_webhooks.url` uses Laravel's `encrypted` cast and is `$hidden`; the page, the
component state after a save, the logs and failed-job rows never hold it. A failed request is never rethrown: the
HTTP client's exception message names the URL, so `SendToDiscord` catches it and returns an outcome (`Unavailable` before
a connection was made, `Uncertain` after, the answer table below), and the exception and its message are dropped. Saving, testing and removing act on the signed-in account's own row.

**Tables.** `discord_webhooks(account_id, scope, url, events, disabled_at, disabled_status)`, unique on
`(account_id, scope)`; `scope` is `personal` or `guild` (`WebhookScope`), `events` a list of `DiscordEvent` values
(`level`, `feat`, `dungeon`, `hardcore-death`). `discord_posts(discord_webhook_id, fact_key, claimed_at, posted_at)`,
unique on `(discord_webhook_id, fact_key)`, cascading from the webhook: the ledger that makes a post once only.

**Facts and identity.** A fact is something a decode found, named by a stable `fact_key` that starts with its character, `c{character id}:`, since one webhook serves every character of an account:

| Event | Fact | `fact_key` | Detected |
| --- | --- | --- | --- |
| `level` | a counted `level_ups` row with `ding` into level 40, 50 or 60 | `c{id}:level:{n}` | `AnnounceSessionFacts`, after a session is stored |
| `feat` | a feat held at tier 4 (Legendary) or 5 (Scarlet), higher than the tier it held before | `c{id}:feat:{key}:{tier}` | `RecordFeatTiers`, which already writes `feat_events` |
| `dungeon` | a finished, counted run that killed as many bosses as the character's most and beat its own earlier best at the instance, merged across `continues_previous` pieces as `MergedRuns` joins them | `c{id}:dungeon:{instance}:{start epoch}` | `AnnounceSessionFacts` |
| `hardcore-death` | a counted `deaths` row of a session filed under the Hardcore ruleset | `c{id}:death:{at epoch}` | `AnnounceSessionFacts` |

The player sees the tier names the site shows (Uncommon to Scarlet); "Gold and Scarlet" in the request means the top
two. A run whose last piece ended with the session (`left_by_session_end`) is not final: its time grows when the next
session decodes, so it is judged once the run has ended. A first run at an instance has nothing to beat and is no
personal best. A fact older than `scarlet.discord.max_age_hours` (72), by its session start, is never announced, and
a backfill decode (`IngestSession::$backfill`) announces nothing, so a re-decode of old sessions posts no history. A
feat tier is judged by the oldest session decoded since the character's last feat count: a first count over old history
announces nothing, nor does a count that saw no new session (the daily refresh), and a fact with no session is never
announced. A feat's time is the start of that oldest session, since the tier may have been earned in it or later. A
fact whose time is before the webhook's `created_at` is never posted to it, whatever its age
(`PostFactToDiscord`): the cut-off is the moment the player opted in. Removing a webhook and adding it again makes a new
row with a new `created_at`, so it does not reopen old facts either; saving a new URL into an existing slot keeps the
row and its `created_at`. A
re-decode of a recent session finds the same facts and posts none of them again, since the ledger holds the keys.

**Events and jobs.** Past-tense events (`LevelMilestoneReached`, `FeatTierReached`, `DungeonBestSet`,
`HardcoreCharacterDied`, all implementing `App\Contracts\DiscordFact`) are dispatched after the store has committed.
Nothing is dispatched for an account with no enabled webhook, checked by one indexed read before any fact is looked
for. One queued listener, `QueueDiscordPosts`, reads the character's account's enabled webhooks that subscribe to the
event and dispatches one `PostToDiscord` job for each (webhook id, character id, event, fact key and the fact's
scalars). Both are bounded and run on the queue `scarlet.queues.discord` (`default`). Laravel builds a queued listener
without its constructor, so the listener holds its limits as literal property defaults (30 seconds, 3 tries, 128 MB) and
names its queue in `viaQueue()`; the job is built by its constructor, serialized and reads `scarlet.discord.*`.

**`PostToDiscord`.** It is unique by webhook and fact key. It re-reads the character at the moment of posting and
posts only when the character is public (`is_public`), plausible (`plausibility` ok), has a linked account and, for an
economy feat, shows its economy; otherwise it ends and posts nothing. It then inserts the ledger row if missing and
claims it: `claimed_at` is set by an update that matches only an unclaimed, unposted row, so a retry, a duplicate
delivery and a re-decode find the claim taken and stop. The post answers:

| Answer | What happens |
| --- | --- |
| 2xx | `posted_at` is set; the job ends |
| 429 | the claim is released and the job is released for the `retry-after` seconds (at most 600); each release spends one try (below) |
| 401, 404 | the webhook is disabled with the status and its other pending jobs end; the claim stays |
| other 4xx | the claim stays and the job ends; the payload, not the webhook, is wrong |
| 5xx, or no connection made | the claim is released and the job retries with a backoff |
| a timeout after the connection was made, or a `RequestException` | the claim stays: Discord may have posted, so the fact is not sent again. A rare post is lost, never doubled |
| the worker dies during the request | the claim stays, and the queue's retry finds it taken and ends at once without a request: lost, never doubled |

A job is retried until `retryUntil()` (`scarlet.discord.retry_hours`, 6 hours from the dispatch) or until `tries`
(`scarlet.discord.tries`, 100) releases are spent, whichever comes first. The tries are a ceiling for short waits: a
429 that asks for one second spends one. After an exception the job backs off 30, 120 and then 600 seconds. When
the window or the tries run out, the job deletes itself with one warning (webhook id and fact key, never the URL) and
writes no `failed_jobs` row; its claim was already released, so a later decode of the same recent session may offer
the fact again, within the 72 hour limit. Requests send the
User-Agent `scarlet.discord.user_agent` and follow no redirect. The request timeout is 5 seconds and the connect
timeout 3. Discord blocks an address that keeps sending requests to
dead webhooks, so a disabled webhook is never called again, and Send test is limited to one every 10 seconds for an
account.

**The post.** One embed in Scarlet's accent colour (`#ff2d55`), with `allowed_mentions` empty: a title of the
character's name as stored and the fact ("Name-Surname reached level 50"), its public page as the link
(`/c/Name-Surname`), the facts the page shows as fields (level; feat and tier; dungeon, time, the time it beat, bosses
and deaths; level and zone of a death) and the fact's time as the embed timestamp. No class, guild, gold, killer or
other player is named. Send test posts a titled test embed with the same colour and no fact, through the same send
Action.

**Proof.** `node e2e/discord.mjs --url <base> --tools <tools container>` runs a capture server
(`e2e/discord-capture.mjs`) in the development tools container, points the webhook at it through
`SCARLET_DISCORD_LOCAL_ORIGIN`, backdates the webhook's `created_at` by an hour, uploads six characters (one private,
one that played before the webhook was created, one whose first sync holds a Legendary tier earned five days ago), and
checks the five embeds that arrive and that the last three characters post nothing, that a second decode posts nothing,
the ledger, and that a 404 disables a webhook on `/account`. A token holding `gone`
answers 404, `denied` 401 and `limited` 429 once.

## Admin

`/admin` is the operator's view of the whole site: totals and trends, every character, who calls the API, which app
builds run, who reaches the limits, the database and the ingest pipeline. Pages: `/admin` (overview),
`/admin/characters`, `/admin/api`, `/admin/clients`, `/admin/limits`, `/admin/database`, `/admin/ingest` and `/admin/errors`.

**Clients.** A signed request saves its User-Agent on the install (`installs.client`, printable ASCII, 96 characters
at most) with `last_seen_at`, at most once in five minutes, so a client that changes its agent on every request adds no
writes. The app sends `scarlet-app/<version> (<os>)` and the command line `scarlet (<os>)`, whose crate version is not
the release; older builds send `scarlet-upload` with no version. `/admin/clients` counts the installs
seen within 30 days by build and by system against the newest release (`ShowAppDownload`), the 12 largest and the rest as Other, the addon versions of the
sessions decoded within 30 days by characters and sessions, and lists the 25 installs seen most recently.

**Limits.** `/admin/limits` shows the limits in force (`scarlet.rate`, `scarlet.page`, `scarlet.upload` and
`PublicApi::BAD_TOKENS_PER_MINUTE`), requests and refusals per day with the `429` answers apart (`api_calls.limited`),
the busiest addresses today with their average requests a minute from their first request to their last, the addresses
answered `429` most within 30 days, today's upload bytes per install against the daily cap and the installs with the
most characters against theirs. It keeps its answer 30 seconds. `limited` counts from 23 Nov 2026; a 429 before that
day counts only as refused.

**Characters.** `/admin/characters` lists every character, public and private, the most recently seen first, 50 to a
page (`App\Actions\Admin\ListCharacters`). `?q=` matches part of the name (`name_key`, which the trigram index serves)
or of a former name (`character_names`, Renames), or `#12` the characters of account 12; `?show=public` or `private` keeps one visibility. A row shows the former names
of a renamed character beside its name ("was A, B", newest first), the level, race and class, realm, account, installs, decoded sessions, played time, first and last seen and a plausibility flag; a
public character links to its page. The list is read on each request, not cached.

**Errors.** `/admin/errors` lists the errors Scarlet's own code hit (Scarlet errors), the newest last seen first, 100 at
most (`ListAddonErrors`, `ErrorsPage`). It has the page head and nav of the other admin pages, a figure strip (errors,
times raised, sessions, characters) and one table with a row per signature: the place with the message beside it, the
kind (Lua error, Blocked call, Forbidden call), the times raised (the sum over sessions of the highest count each wrote),
the sessions and characters it came from, the addon versions of those sessions, the version that fixed it ("Fixed
in"), when it was first and last seen, and the stack of the last line under a "Latest stack" disclosure. The fixes are
rows of `config/addon_errors.json` (`fixes`: `kind`, `place`, `message`, `version`, `commit`), committed with the code
because the data cannot be written from outside; `version` is the first published addon release that holds the fix and
`commit` is its short SHA in Medalink/scarlet. A fix written before any release holds it names the next release
after the latest stable one; when that release turns out not to hold the commit (its notes' `Addon commit:` line), the
error shows as seen again there and the row's version moves on. A row matches an error when its kind, place and message equal the
signature exactly, and a row missing one of the five as a non-empty string fails the page. The Scarlet app reads the
same file from GitHub (`raw.githubusercontent.com/Medalink/scarlet-web/main/config/addon_errors.json`) to show a
player which of their own errors a release fixed (scarlet-app, Settings > Addon), so it stays JSON at that path and holds
only Scarlet's code and versions, never a player's data. "Fixed in" is empty for an
error with no row, and otherwise shows the version with the commit beside it; when any addon version reported for the
error is that version or newer (`version_compare`; `0.0.0-dev` is lower), the note reads "Seen again in" those
versions instead. It is read on each request and never cached, and prints every text escaped.

**Who sees it.** An account opens it when one of its sign-ins is listed in `scarlet.admins`, which `SCARLET_ADMINS`
sets as `provider:subject` pairs separated by commas (`battlenet:1234`; a `google:` pair still matches an account that
holds that old identity). Email cannot be the key: no email is stored
(Security, Accounts). The check runs on every request against the account's identities, so editing the variable
grants or revokes at once, with no migration. Everyone else gets `404` with no cookie, the answer of a path that
does not exist (`AdminHiddenFromVisitors`): a visitor with no session gets it before the session starts, and any other
refusal loses the session and XSRF cookies. The account page shows each linked sign-in's
`provider:subject`, so the operator can copy theirs. The pages are private (`Cache-Control: private, no-store`,
`noindex`), stay out of the edge cache and cap each statement like every page.

**API calls.** `App\Http\Middleware\RecordApiCall` counts every request to `/api/v1` that matched a route, after the
answer is sent, into `api_calls`: one row per UTC day, surface (`public` or `upload`), endpoint (method and route path),
address bucket (`ClientAddress::bucket`), account (from the API key, or the install's account) and install. A row holds
the requests, the refused ones (status 400 and above, except 404), the limited ones (status 429, counted as refused
too), `busiest_minute` (the most requests the caller's key had counted in one rate-limit window when one of the day's
requests was answered, kept with `greatest()`; 0 for an upload row) and the first and last time. A `200` or `304` answer
that names a character also counts on that character's row of the day, which has no address, account or install, so
walking many characters adds one row per character, not one per caller and character. Both writes run in one
transaction capped at two seconds, and a failed write is reported without touching the answer, which has already gone.
Every public API answer is `private`, so none is served from a shared cache and the counts are every request made.
`api-calls:prune` keeps today and the 30 full days before it, daily.

**Accounts with API keys.** `/admin/api` lists every account that holds a key or made calls with one in the days
`api_calls` keeps (`ApiUsage`, `ApiPage`), by requests over 7 days: the account, the keys it holds, its newest key's
creation and its soonest expiry, when a key was last used, requests today, over 7 days and over the kept days, the
busiest minute against the per-minute limit ("84 of 600") and the 429 answers. A request with no key is counted on
its address's row with account 0 and shows in the addresses list.

**Numbers.** Each page reads one Action under `app/Actions/Admin` and keeps its answer 60 seconds. Row counts of big
tables come from the planner's estimate (`approximate_row_count` for hypertables, `reltuples` for the rest), never
`count(*)`; sizes, compression, jobs, cache hits, connections, vacuum and index use from the PostgreSQL and
TimescaleDB catalogs.

## API

Versioned by path: `/api/v1`. A breaking change is `/api/v2`; fields are only ever added inside a version.

- **Upload**, signed by an install: `POST /installs`, `GET /installs/me`, `POST /installs/link-code`,
  `POST /upload/sync`, `POST /upload/manifest`, `POST /upload/parts`, `GET /upload/status`,
  `PUT|DELETE /upload/groups/{key}`, `DELETE /upload`, and the reads of the app: `GET /installs/me/feats`,
  `GET /installs/me/class-page/{character?}`, `GET /installs/me/levelling/{character}` (Levelling comparisons),
  `GET /installs/me/item-values`,
  `GET /installs/me/item-values/{item}/days` and `GET /installs/me/item-values/days` (Your professions),
  `GET /installs/me/market` (The market table) and `GET /installs/me/world` (World lethality).
- **Public**, read-only JSON, an API key on every request (Accounts, API keys): `GET /public/stats`, `/public/rulesets`, `/public/rulesets/{id}` and its
  series (`/levels`, `/xp`, `/deaths`, `/dungeons`, `/professions`, `/gold`, `/activity`), `/public/leaderboards/{board}`,
  `/public/camps`, `/public/professions/{slug}`, `/public/search?q=`, `/public/characters/{name}` and its series and sessions, `/public/feats` and `/public/feats/{key}`, `/public/creatures/{id}`, `/public/items/{id}`,
  `/public/spells/{id}`, `/public/encounters/{id}`, `/public/zones/{id}`, `/public/dungeons`, `/public/dungeons/{instance}`, `/public/quests/{id}`, `/public/map/heat`. `Access-Control-Allow-Origin: *`,
  `Cache-Control: private, max-age=300` with an `ETag`, cursor pagination (`?cursor=`, `next_cursor` in the answer),
  600 requests a minute per account, `Authorization` allowed in a cross-origin request and its preflight answered.
  The reference is the `/developers` page, written from the same route table.

The signed-in pages read the same Actions as the public API, with the owner's private data added.

## Pages

Every page keeps the look of the Scarlet site: the dark survey sheet, scarlet, Sofia Sans Extra Condensed for
headings, Sofia Sans for text, Martian Mono for numbers, hairlines, large figures and the map style. Comps are in
`docs/comps/`; a page is built from its comp and reviewed against it. The art and game layer below came after the
comps and is specified here, not in them.

**Type.** Body text is Sofia Sans 17 px on a 1.5 line, the size of the site before the rebuild. Every other size is
in px too: reading text is 17/15 of the rebuild's 15 px scale and display text (36 px and up) 1.1 of it. The sizes are
set in `resources/css/scarlet.css`, `hubs.css`, `class.css`, `class-section.css`, `sessions.css` and `talent-frame.css`, and repeated
where a Blade view sizes its own text (`text-[Npx]`, `style="font-size:Npx"`). Label 14, sub 14.5, mono 13 (Martian
Mono, 85% width), buttons, tabs and nav 16 to 17, chart text 13 and the chip 12.5. Section heading 27 (31.5, 34 or 36.5
where a page asks for more), page title 48, or 66 on the account, feats and session
pages, tile number 38.5, large 57, hero 92, a character's name 57 to 101. `/design/system` shows each one. A fixed
box that holds text (the feat toast 372 by 78, the nudge 268 by 38, a wall cell 92 wide) is sized to its text.

| Path | Page |
| --- | --- |
| `/` | The feature-showcase landing page (`resources/css/landing.css`, `resources/js/landing.js`, `resources/js/landing-world.js`, data in `App\View\Hub\Landing`, loaded by this page only). H1 "Record everything you do in WoW Forever", a lead on the free addon, Windows app and community database, the `<x-get-app>` button with "See all features", a four-item fact line, and a session replay drawn on the real Stranglethorn Vale Survey sheet (`routeArt`, map 1434) with a route canvas, play and pause, a scrubber, a Summit Epic feat toast at level 40 and a three-line event tape. Names in the showcase are invented `Name Surname`s. A signed-in account sees its latest session card under the hero. Section "Inside the Windows desktop app" (`#app-features`): a two-column bento of upgrade impact, the next-hour planner, five feats with their real crests, the levelling race across alts, ledger query presets, and experience by level, then a strip of further app views. Section "What Scarlet Web unlocks across WoW Forever" (`#web-features`): the search, the live totals, "Azeroth today", a world map with trails, death heatmap and traffic layers on the Survey sheet (`routeArt`, frame `[0.04, 0.06, 0.96, 0.94]`), farming, hardcore death replays, the live levelling and death charts (illustrative ones while the database is empty), the live podiums and week heatmap, and a directory of the site's pages. Section "Addon, desktop app, and optional web sync": the three-step loop and the privacy bar. A closing download band with the `<x-get-app>` button, the version, size, signature and the addon zip and releases links. Map sheets that are absent draw nothing. The page keeps the "Azeroth today" block of six facts (`WorldPulse`, read inside `ShowHub` and kept under the hub's cache rule) under the totals. A button switches the block between the last 24 hours and the last 7 days with no reload; both windows are computed. Each fact is a link where a page exists and has its own literal empty state. Busiest zone: most seconds played, from `play_hourly_ruleset`, shown as hours, linking `/zones/{id}`. Deadliest zone: most deaths, from the `deaths` table because the daily buckets of `deaths_daily_ruleset` cannot be cut at 24 hours, counted rows only, linking `/zones/{id}`. Most-run dungeon: most runs, from counted `dungeon_runs` rows that start a run (`continues_previous` false) because `dungeons_daily_ruleset` is daily too, linking `/dungeons/{instance}`. Those three keep only a zone or dungeon that `min_characters` distinct characters contributed to. Biggest price mover: the newest row of each enabled market and item scanned in the window whose median is furthest, in percent, from its own 7 day median (24 hours) or its 30 day median (7 days), over `median_7d` or `median_30d` of at least 5 silver and a quantity of at least 10 so one listing cannot win; it shows the item (linking `/items/{id}`), the market, old to new and the change, the scan time and the credit of its source, the AHledger link the terms ask for on an AHledger row (Imported market prices); the market data has no character count, so no threshold applies. Newest custom item: the item above 270000 (WoW Forever's own) whose first day in `loot_items_daily` is newest, shown only when that day falls in the window; `items` keeps no first-seen column (`updated_at` moves on every update), so the first day it was looted is the earliest sign of it; an item counts once `min_characters` characters have looted it. It links `/items/{id}`. Latest hardcore death: the newest death of `hardcore_deaths` in the window, counted and deduplicated by who, level and minute exactly as `/hardcore-deaths` does, shown as counts only ("A level 23 character died 14 minutes ago", and how many died in the window), never a name since the notice names players who did not upload, linking `/hardcore-deaths`. Copy is literal: the heading is "Azeroth today" and the labels "Busiest zone", "Deadliest zone", "Most-run dungeon", "Biggest price mover", "Newest custom item" and "Latest hardcore death" |
| `/demo` | The demo character, carried over |
| `/stats` | Global dashboard: characters and hours, levelling curve, time per level, XP sources by level, deaths by level and top killers, dungeons, professions, gold by level, play-time heatmap by hour and weekday |
| `/camps` | Public. How players use the campsite (the campfire, tent and chair that WoW Forever players place and sit by): visits, characters, hours by the fire, the median visit and visits a played hour; the Camp Benefits players leave with and how many a death took; what gets set up; how long a visit lasts in six ranges around the 60 seconds Camp Benefits need; visits and tent rests a played hour by level; when players camp (weekday by hour, in the viewer's time zone); play with Camp Benefits (experience and deaths an hour against the same levels across all play); where players camp (the busiest zone map); zones with the most camps; what players do by the fire; how a visit ends; and the characters with the most time by the fire. `ruleset` and `server` as on `/stats`. The head draws the game's campfire, tent and chair (below) |
| `/professions` | Public: the professions side by side. With `?scope=mine` and a signed-in account it is the account's earnings page (Your professions): private, `noindex`, state in query parameters, through `ProfessionEarningsController`. A visitor's `?scope=mine` is the public page |
| `/professions/{slug}` | Public. One of the twelve professions that have a page: the gathering ones, `fishing`, `herbalism`, `mining` and `skinning`, and the crafting ones, `alchemy`, `blacksmithing`, `enchanting`, `engineering`, `leatherworking`, `tailoring`, `cooking` and `first-aid`; any other slug, `lockpicking` and `poisons` included, is 404. `Profession::withPages()` lists the twelve in nav order and `Profession::scene()` names each one's scene. **Gathering.** The head is the profession's scene (Art and game layer) with three callouts on its props, the twelve professions (the nav lists all of them, gathering first, and wraps at 390 wide), the credit line and a strip of six figures: attempts that give something, the median time of an attempt, looted attempts a played hour, characters who gather, median skill and characters at 300. Modules, each left out when its list is empty: what comes up (item, share of looted attempts, median skill, the zone it came up most in); how an attempt ends (gave, did not, in combat, and for Mining first against later strikes on a vein) with, for Fishing, what is on the pole; how long a bite takes (left out when every attempt is in one step); attempts for a skill point by skill; median skill by character level; when players gather (weekday by hour, in the viewer's time zone); a trip (median length and attempts over the last 90 days, trips of all time); where players gather (the busiest zone map); zones with the most looted attempts; what the clams, crates and trunks hold (how many times each item was found) and the poles in hand (Fishing); what gets skinned (Skinning); and the characters with the most looted attempts. The words change with the kind (cast, pick, strike, skin) and live in `GatheringWords`. A callout whose name or number the answer lacks is left out, a callout that lacks only its share is kept without it, and a scope under the character threshold shows the head, dashes and a note. A chart that is the only one in its row is drawn across the sheet, and a table of items (what comes up, the clams, crates and trunks, the poles) shows the item's own icon, with an empty square for a row that has none only while another row has one (Item icons). `ruleset` and `server` as on `/stats`. Reads the same `GatheringDashboard` as `/public/professions/{slug}`. **Crafting.** The same head, nav, scope filters and empty state, with three callouts keyed `station`, `work` and `stock` on every crafting scene: the most made recipe with its share of crafts; a sitting, with the median crafts in a row and the median seconds apart; and the most used material with its share of materials (shown only while the list is shorter than ten, since a full list may leave materials out), or, while no recipe's reagents are uploaded, a skill point with the crafts one takes and the share of crafts that are trivial. A callout without a name or text is left out, and one without a share is kept without it. The strip of six figures: crafts that give a skill point, recipes crafted, items made, characters who craft (of the characters with play in the scope), median skill and the characters at 300 (a count, since the characters with a rank on record are not the characters who crafted). Modules, each left out when its list is empty and none for a map, since a craft has no position: what gets made (recipe with its reagents under it, what it makes with its icon, crafts, items made, characters, median skill); how hard the recipe was when it was made (the game's Optimal, Medium, Easy and Trivial, with crafts and the share of each that gave a skill point); crafts for a skill point by skill; median skill by character level; when players craft; a sitting (median length and median crafts of the last 90 days, sittings and median seconds between crafts of all time); what the crafts used (with icons); zones with the most crafts; and the characters with the most crafts. The words live in `CraftingPage`, the callouts in `CraftingCallouts`, and everything the two page classes share (the rows of the sheet, the lone-chart width, the week, the zones and the board) in `ProfessionPage` and `ProfessionCharts`. Reads `CraftingDashboard` |
| `/market/farming` | Public (Market Atlas; comp `market-farming.html`). Where to farm: sources ranked by the gold an hour of players' own loot, over the last 30 days. Head, the two-page market nav (Farming, Crafting), the filters as one form with no script (`ruleset`, `server`, `level`, `faction`, `kind`, `sort`), the table (rank, source with its kind, gold an hour, windows, hours, sessions, characters; each source links its creature, object or zone page) and the AHledger credit line. A source is listed only from its minimum sample. Reads `FarmingBoard`, as `/public/market/farming` |
| `/market/crafting` | Public (Market Atlas; comp `market-crafting.html`). Every recipe the site knows: its output with icon, cost of the reagents, value of the output, profit, margin, units sold a day and a 7 day sparkline of the output's price, sortable by profit, margin and volume (`?sort=`); an uncosted recipe shows "–" and sorts last. A signed-in account adds the filter "Recipes my characters crafted" (`?scope=mine`; the recipes of its characters' counted crafts, since the list of learned recipes is not uploaded): private, `noindex`, no canonical, `Cache-Control: private, no-store`, through the same controller and view. The AHledger credit and scan time sit under the table. Reads `CraftingMatrix`, as `/public/market/crafting` |
| `/rulesets`, `/rulesets/{slug}` | The same dashboard per ruleset, and rulesets side by side |
| `/hardcore-deaths` | Public. The Hardcore memorial (Hardcore memorial, below), in this order: the Danger Cliff (the share of hardcore characters that reached each level and died at it, levels 1 to 59, the five worst levels marked, `?class=<slug>` for one class); Will I make 60? (a GET form with `class` and `level`, no script: the odds, the characters they rest on, and the five creatures that killed that class most in the five levels from `level`); the newest 12 Death Replay cards (public fallen hardcore characters, each linking `/hardcore-deaths/{name}`); then the server's death notices as counts only (`hardcore_deaths`) by the level the character died at and by day (the last 90 days). A notice counts once however many uploaders saw it, by name (the notice text when it names none), level and minute; rows of flagged sessions are left out. A notice names the dead character, never a page's owner, so that part shows counts only and no names. Every block has a literal empty state. `/stats/{hardcore ruleset}#deaths` keeps its Deaths block |
| `/hardcore-deaths/{name}` | Public. The Death Replay of one fallen hardcore character: the death pin on the map, the recap hit timeline, the final level, the talents as the character page shows them, and plain epitaph facts. 404 unless the character is public (a private character's replay is a 404 for everyone, its owner too) and has a counted death in a session filed under a hardcore ruleset. Reads the character's own rows only, so it names no other player (a killer that is a player follows the rule of Privacy) |
| `/leaderboards` | Fastest to a level, fewest deaths, most quests, most quests completed, hardcore survivors, per ruleset |
| `/compare` | Public. Two characters side by side (`?a=Name-Surname&b=Name-Surname`) or two classes (`?class_a=mage&class_b=warrior`, with `ruleset` and `server` as `/stats` takes them). The page never depends on the viewer: a character counts only when it is public, whoever asks, and a name that is private or unknown shows "not public or not found" on its side with a 200 and no figures. Character mode (`CompareCharacters`): *Played time to reach each level* (`character_levels.before_seconds`, counted rows, both lines on one axis), *Where experience came from* (`xp_gains.amount` by source as shares), *Gold held at each level* (the last `money_changes.balance` of each level; only when both owners switched "show economy" on), *Feats* (the tier each holds of each feat either has earned, from `ShowCharacterFeats` as a stranger sees it, so a flagged character has none and a gold feat counts only when both show economy) and *Dungeon clears* (best and median time inside per instance both ran, from `App\Support\MergedRuns`). A section with no data on either side is left out. Class mode (`CompareClasses`): *Played time to reach each level* as the median over the plausible characters of each class, read from `character_levels` joined to `characters`, leaving out levels reached with experience off (`xp_off_reach`) as the fastest boards do, with a level shown only when at least `min_characters` characters reached it, and *Where experience came from* as shares of `xp_daily_character` over those characters (all of them, or the ones with a level row in the ruleset asked for). No rollup is split by class, and a class median of gold held would need a new one, so gold, feats and dungeons are not compared by class. The figures are the cases of `App\Support\Compare\Figure` (label, unit, which direction is better, how each side reads); the view iterates them. The page does not read `group_mates` and links `/account/together` with a plain link that carries both characters' current names |
| `/atlas` | Public. What WoW Forever adds and what players recorded most recently, from tables that exist; the same for every viewer. `?view=` picks the table: `items` (default), `creatures` or `quests` (`AtlasView`, an enum the controller and page iterate: label, reader and columns), and `?cursor=` pages 25 rows. **Items** are the rows of `items` with `item_id` above `ForeverItems::AFTER` (270000, FORMAT.md `IT`), newest id first, cursor on the id. A row has the icon and quality colour, the name linking `/items/{id}`, the stored tooltip (the first two lines, the rest in a `<details>`), first recorded (the earliest counted `at` of the item in `loot_drops`, `item_flows` or `crafts`) and its top source: the creature or object whose loot windows held the item most (`ItemSources`, the rows `/items/{id}` lists), with its drops of its windows, shown only while the source has `min_characters` characters. **Creatures** (`creature_facts_daily`) and **Quests** (`quests_daily_ruleset`, accepts) have no id cutoff in the data, so they are the ones first recorded most recently: newest first by the first day a counted row exists, cursor on that day and the id, read by walking the aggregate's `(id, bucket)` index from the newest day down and keeping the ids with no earlier day. A row has the name (`names`, else `Creature 7286` or `Quest 1234`) linking `/creatures/{id}` or `/quests/{id}`, first recorded, sightings or accepts, and the zone of the earliest counted row. **First recorded by** is the character of the earliest counted row (`creature_sightings`, `quest_events` accepted, or the earliest of the three item tables), whoever it is; its name links `/c/{name}` only when that character is public and plausible, else "a player", so an earlier private character is never skipped for a later public one. Privacy: the existence, name, tooltip and first day of an item, creature or quest are game facts and are shown with no threshold; per-character figures (sightings, accepts, the top source's drops) are dashed while fewer than `min_characters` characters stand behind them. Not shown: vendors (`vendor_prices` keeps no vendor), observed best in slot (gear by slot is not decoded) and sighting heat (each creature page maps its own positions). Indexes `(item_id, at)` on `loot_drops`, `item_flows` and `crafts` and `(quest_id, at)` on `quest_events` serve the first-recorded probes (one ordered index scan with `limit 1` per id, per chunk); `creature_sightings` already has `(npc_id, at)`. Nav: `Atlas` after `Loot` |
| `/bounties` | Public. What the database still lacks, as a board of records to help with: tabs by `?view=` (`creatures`, the default, `objects`, `quests`, `dungeons`; `App\Support\Bounty` holds each tab's label and missing rule, and the controller and the view iterate its cases). **Creatures:** a creature with a name that was seen and never killed ("No kills recorded"), or killed and never looted ("No loot window recorded"; `loot_windows_counted`, read for loot). **Objects:** an object with a name and fewer than 10 loot windows ("3 loot windows of 10 needed"). **Quests:** a quest with a name that was accepted and never turned in. **Dungeons:** an instance of `DungeonMaps::catalog()` with fewer than 50 counted `kill_places` rows ("12 kill places of 50 needed"). A row says only what is missing and the record's own facts (level, zone); it never counts or names a character, and the numbers it gives are windows or places of the record, read through `RollupRead::shown()`, so a record fewer than `scarlet.min_characters` characters contributed to is not listed. Rows are ordered by how near the record is to complete (killed and not looted before seen and not killed; more windows before fewer; more places before fewer), then by name and id, 25 to a page by `?cursor=`. Reads are the aggregates (`kills_daily_ruleset`, `creature_facts_daily`, `quests_daily_ruleset`, `loot_windows_counted`, `kill_places` by `(instance_id, npc_id)`), kept for the rollup read window; the unkilled and quest sets scan their small daily rollups, the rest use the indexes on `npc_id`, `source_kind` and `source_id`. Public, edge-cached, the same for every viewer, in `routes/showcase.php` |
| `/account/together` | Private, signed in only, `noindex`, `cache.headers:private;no_store`, in the `auth` group with `/account/sessions`. `?a=` is one of the account's own characters (any other is a 404) and `?b=` a player's name. Shared time: the seconds, the sessions and the deaths of `a` in the sessions that have a `group_mates` row for `b` (`TimeTogether`; Other players' names). The deaths are those of the whole session, since `group_mates` holds no time spans |
| `/search` | Characters that are public, creatures, items, objects, zones, quests. An object is a hit when it has a name and a loot window of loot, herbs or ore counted under the character threshold (docs/LOOT.md, phase 3; comp `search.html`): the line is its name, `Object` and how many times it was opened. Its score is the windows. The bobber of a fishing line is not one |
| `/c/{name}` | A character: overview, levels, sessions, deaths, dungeons, map paths, talents (the latest build of each talent group drawn on its tree, or listed by tab while no layout is stored; the order the points were taken in; respecs; talent facts: characters with the same build at the same level, respec count and gold, the least picked talent among the class and spec, the level of the first build with 31 points in one tree, the longest and median wait to spend a point, and picks refunded within ten minutes, each with its n). **Gear** is the first section under the head, headed `Gear`, shown under the page's own visibility and absent when the character has no `character_gear` row. It is the game's character screen: 19 slots in two columns around a centre. The left column is head, neck, shoulder, back, chest, shirt, tabard and wrist; the right is hands, waist, legs, feet, finger, finger, trinket and trinket; main hand, off hand and ranged sit in a row under the centre. A tile has the item's icon (`App\Support\ItemIcons`, an empty square while the art is missing), a border and name in the item's quality colour (`items.quality`; 5 gets its own colour here, since `ItemQuality` stops at 4), the name linking `/items/{id}`, and one quiet line for the enchant and gems: "Enchanted" when an enchant is read, since the site stores no enchant names, then the gems by their item names (an unread enchant or gem is left out). An emptied or never-read slot is a dim tile with the slot's name. The tooltip opens on hover and keyboard focus and by touch on the icon, whose button is its own control so that a tap on the name still follows the link. With a stored `GT` tooltip it shows its lines in order, the first in the quality colour. Without one it is built from `items` (name, item level, binding, slot and type, required level, sell price) plus the enchant and gems, leaving out what is unknown, and `items.tooltip` (`IT`) stands in for items Forever made. The centre is the character's name and level line and its stats as the game groups them, from `character_stats`, showing only the keys that have a row: Base (Strength, Agility, Stamina, Intellect, Spirit, Armor, Health, Power, Item level), Melee (Attack power, Crit chance, Hit chance, Haste, Expertise, Swing time), Ranged (Attack power, Crit chance, Haste), Spell (Spell power, Healing power, Crit chance, Hit chance, Haste, Mana regeneration), Defenses (Dodge, Parry and Block chance) and Resistances (Holy, Fire, Nature, Frost, Shadow, Arcane). Percent keys show two decimals and a percent sign, whole numbers use the site's number format and other values show two decimals. A group with no row is left out, and a character with gear and no stat rows shows the name and level line alone. The numbers are the last the character's sessions read, buffs included, as the game's own screen shows them. The three columns start at the same height; the centre is the tallest. A Lifetime chapter, shown when a read is stored, gives the client's own totals of quests completed, titles known and zones explored (the latest `QB`, `KT` and `EB`) and the instance locks that still hold with their reset time (`IS`); a character without those lines shows no chapter. The head's route card redraws the walked cells in the order they were first walked (a day at a time, from the daily heat aggregate) over 2.5 seconds when the page opens, while the Kills, Quests, Deaths and Feats figures and the level rule count up to their full values and the death marks appear at the end (`resources/js/sc/replay.js`); a viewer who prefers reduced motion, a hidden tab and a window resized during the replay get the finished head. A **Trail** slider at the foot of the card starts at its right end, Full history, which draws every cell; each step left hides the cells last walked before the next day a cell was last walked on (UTC, from the same aggregate's newest day of each cell), and its label reads "Since Nov 14, 2026". The card has no slider when every cell was last walked on one day, or when its heat answer was cached before the last days were read. Skills lead with the profession ranks over played time, placed from the hours played; play time is the last 21 days and the hour of the week, drawn in the viewer's time zone from the hourly aggregate and in UTC without script. **Compared with the class**, a strip of up to three cells under the overview's comparison, each a place among the plausible characters of the same class and ruleset in the ten levels the character is at, read from `character_rates_bracket`: pace (hours played per level completed, `level_h`, from `character_levels` with at least three completed levels in the bracket), survival (deaths an hour, `deaths_h`) and work (crafts and gathers an hour, `work_h`, peers who crafted or gathered). A cell says "faster than 72% of mages" with the number of characters it comes from, and is left out when that group is under the larger of `min_characters` and 20, or the character has no value; the strip is left out when no cell remains. A character at the cap has no pace cell, since the cap bracket completes no level. The cells are a registry (`App\Support\PeerFigure`) of metric, label, unit and which direction is better. A character with a flagged plausibility shows the strip to its owner only, as with feats. `character_rates_bracket` counts plausible characters only. Public when its owner says so; the owner sees the private parts too. On its class scene, up to one callout from the character's own data fills a prop the class builder leaves unused (Class pages, grounded callouts). The head links `/players/{name}` when a combatant of the character's name exists (Combat log fights). |
| `/c/{name}/runs/{at}` | One dungeon or raid run of a character, set against the server and against the others who ran it with them (Dungeon run pages, below; comp `docs/comps/dungeon.html`). `{at}` is the epoch second of the run's first entry. Visible exactly when the character's page is (public, or the viewer's own), else 404; 404 too for an `{at}` that is no run's first entry. The character page, the session page and the session list link it from each run they list. The run's **Fights** module links the combat log fights of the run (Combat log fights, Fight and player pages) |
| `/c/{name}/battlegrounds` | The scoreboards of a character's ten latest battlegrounds that have `BO` rows (`battleground_scores`): every player the client read, by faction, with killing blows, honorable kills, deaths, honor, damage and healing, under the zone and the result of the match when the `pvp` group holds its `BM` lines (`battleground_matches`). A match is one uploader's rows that share `match_at`; two uploaders of one match each have their own. Visible exactly when the character's page is. Every viewer sees the names as the scoreboard gave them; a name links to its page only when that player's own character is public. The character page links it when the character has a match with a scoreboard |
| `/c/{name}/{class}` | A character's page for its class, with the class's slug (Class pages, above; the comp is `docs/comps/class.html`). Built for all nine classes: a head of the class's own models with a callout on each, six figures, the charts and modules the class is known by (the nine pages, below), a module for each of up to three talents the build holds, what the class does for the party, the character against other characters of its class and level bracket once 20 of them are stored (`class_standings`), and the feats of its class and its build's talent tree. A class with no builder, a slug that is not the character's own class, an unknown character and a character private to the viewer answer 404. Visible exactly when the character's page is. The character page links it, and shows a band of up to five of its figures, read from the row the standings job stored (`class_bands`), once the character has a counted cast |
| `/talents`, `/talents/{class}/{spec}` | Public. Every spec with the characters that play it, and one spec: pick rate by node (a heat on the real tree when a layout is stored, a table always), the most common order of points, builds by level bracket, and builds and outcomes (the ten most held builds with the level-ups, median time to level, deaths and dungeon runs that happened while each was held, from one snapshot to the next; `?level=10-19` to `60`; `ruleset` and `server` as on `/stats`). Each character counts once, by its latest counted build read inside the bracket, and every figure prints its n. `/stats` carries a Talents block with the most played specs |
| `/talents/specs` | Public. Spec Reality Check: one row for each spec with at least `min_characters` characters, with what those characters did while they held the spec (`?level=` brackets, `ruleset` and `server` as `/talents` takes them). Characters are counted as `/talents` counts them, so the All bracket matches its list. Four figures, each printed with its own n, left empty under `min_characters` characters: *time to level*, the median played time of a level whose time is complete, for the level-ups that happened under the spec (`App\Actions\Public\TalentOutcomes` attribution, shared through `App\Support\TalentBuildSpans`: an event counts for the build set by the latest snapshot of its character at or before it, until the next snapshot); *deaths an hour*, the deaths under the spec over the played hours under it, AFK left out, n the hours; *damage*, the median of damage over fight seconds across the `meter_totals` damage rows under the spec, every place but battlegrounds and arenas, n the fights; and *play style*, the share of played time inside dungeons and raids (`play_spans.instance_type` `party`, `raid`, `scenario`) of the time in dungeons and the open world (`none`, none yet), the time in battlegrounds and arenas left out, n the hours counted. A character that switches back to an earlier build within one session writes no new snapshot, so that time counts for the earlier build. A `play_spans` or `meter_totals` row counts for the build in force when it began, so one that straddles a respec counts whole for the first. The figures are the cases of `App\Support\SpecFigure` (label, unit, how a value is written); the view iterates them. `/talents` links it |
| `/talents/legacy` | Public. Legacy Tree ROI: the nodes of the three Legacy trees (Professions, Adventure, Progression; `App\Support\LegacyTree`), one table for each, read from `legacy_ranks` (`ruleset` and `server` as `/talents` takes them, no other parameter). Only plausible characters and counted rows count. A node's name is `LN`'s own name, else the `SN` spell name of the entry most holders have, else `Node <id>`. The *pick rate* is the share of the characters with any counted Legacy rank (the ones with a login baseline or a change) whose latest row of the node has rank 1 or more; a node is listed only when at least `min_characters` characters hold it, and the three tables are one page. The *measured impact* is before and after on the same characters: a character's first purchase of a node is its first counted row of rank 1 or more, kept only when that row is a change from rank 0 (`why` is not the login baseline `s`), so a node the character already held when Scarlet first saw it has no before. Sessions (`sessions.counted`) that ended before the purchase are the before side and sessions that began after it the after side; the session of the purchase is left out. Each side is the sum over those sessions divided by their played hours (`sessions.played_ms`): *XP an hour* (`xp_total`, sessions whose rules give XP), *gold an hour* (the earned copper of the session's counted `money_changes` rows from `M` lines, so only sessions that carry the `economy` group, and only characters that switched "show economy" on; the page shows the aggregate and never a character's gold) and *deaths an hour* (`sessions.deaths`). Under a Hardcore ruleset deaths an hour is replaced by *survival an hour*, one minus deaths an hour (not below zero), and its change is written in points. A figure shows the change, both sides and its characters only when at least `min_characters` characters have sessions on both sides for it; otherwise the cell is empty and the row shows the pick rate alone. The page says that before and after compare the same characters and do not show cause. The figures are the cases of `App\Support\LegacyFigure`; the view iterates them. `/talents` links it |
| `/creatures/{id}`, `/items/{id}`, `/zones/{id}`, `/quests/{id}` | Result pages: kills and killers, drop rates by loot rule, where it is, levels. A creature page's `h1` is its name, or `Creature 7286` until the addon names it; with no name it shows no deaths (deaths are matched by name) and answers 404 only when nothing above the character threshold and no loot window is recorded by its id. An item page also lists the boss encounters that dropped it (`boss_loot`) and the recipes that make or use it (`recipes`, `recipe_reagents`). A creature page, and an object page, add two modules under the drop table (docs/LOOT.md, phase 4; comp `creature.html`): Drop rate by loot rule and Drop rate by group size under the rule the page shows (`?rule=`, else the rule with most corpses). Each is one row for every item with 10 drops or more and one mark for every rule (or size) on a shared 0 to 100% axis: the dot is the rate, the line its 95% range, `k of n` beside it, hollow from 10 to 29 corpses and not drawn under 10. The windows with a corpse key count whole, each corpse once; the windows with no key of a free-for-all arm that two or more characters contributed to count their one reader, and the arm carries `one reader` only then. The first two arms drawn (the most corpses) are compared: the row says `no difference found`, or marks the difference in points with its Newcombe range and the tags of both arms when both arms have 30 corpses and the range stays off zero after 0.05 is divided by the number of items in the chart. A personal-loot arm is drawn and never compared. When fewer than two arms are drawn the module says which rules, or which sizes with their corpses, were recorded. A creature or object page also links `/loot/groups?source=`. An item page adds Rolls in groups (the uploaders' own rolls of the item under the rules that roll: need, greed and pass as a rate with its counts, a bar from 10 rolls, and how many of the rolls everyone passed) and Who received it by class (what other members of a group received by class, from `group_loot` and the class their line named, and what the uploaders received, with each class's share of the receipts from 10 receipts and the rolls of need or greed it made on the item and won; one uploader's view of its group, so a group with several uploaders counts once for each). The two sit side by side under Where it drops, or alone when only one has data; each is left out when fewer than `min_characters` characters contributed (comp `item.html`). A zone page adds Looted here under Creatures met here (docs/LOOT.md, phase 3; comp `zone.html`): the five creatures looted most often in the zone with their corpses looted and most common item, the five items that dropped most often with their best source (each rate with its 95% range, or its counts under 10 corpses), and the link `All loot in {zone}` to `/loot?zone={id}`. It counts every ruleset and every loot rule but personal loot, so the ruleset filter of the page does not narrow it, and fishing is not in it. The module is left out while the zone has no loot |
| `/items/{id}` loot modules | Public (docs/LOOT.md, phase 3; comps `item.html`, `container.html`). Under the item's drop modules: **By zone** (a third) lists the zones where creatures were looted and held the item: Zone, Dropped (corpses that held it) and Per 100 corpses, the share of the zone's creature corpses looted for the first time that held it, with its 95% range after it, or `k of n` while the zone has under 10 corpses; the ten zones with most drops, by Dropped; every ruleset and every loot rule but personal loot. **Where it was looted** (w8) marks the map with where the character stood at each of the newest 600 windows that held the item, as the creature and object pages do. Both are left out for an item no window held. An item that is a container (windows read as `bag`) adds **What it holds**, the object page's drop table over what the container gave: Item, Drop rate with its range, Range, Opened and Per drop, without the rule control. Gathering sources keep Where it's gathered, and fishing windows are in none of them |
| `/loot` | Public (docs/LOOT.md, phase 3; comp `loot.html`). The loot index, over every ruleset and every loot rule but personal loot. The strip: corpses looted, skinned, sources (creatures, objects and containers), items, items of uncommon quality or better, characters; the facts line says how many by how many characters between which days. `?view=` picks the table: `creatures` (default), `objects`, `containers` or `items`. The Sources table (creatures, objects, containers) has Source, Zone (where most of its windows were), Level, Corpses looted (Opened for an object or a container), Items seen, the most common item with its rate, 95% range and counts, and Characters; a source with fewer than 10 windows shows the item's counts only. Level is the creature's level for a creature and the looter's level for an object or a container. The Items table has Item (icon, quality colour), Dropped, Sources, Best source with its rate and range, and the zone it dropped most in. Filters are query parameters of one form, no script: `q` (a name or id of a creature, object or item, or an item a source dropped), `zone`, `min` and `max` (a level range that overlaps the source's level), `quality` (items of that quality or better; a source has one of them), `sort` (`windows`, `items`, `level`), and `cursor` (25 rows a page). Under the table, Zones (windows by zone, each linking `/loot?zone={id}`) and Loot rule and group size (windows by rule and size, each linking `/loot/groups`). Fishing is a note under the table with one link to `/professions/fishing`: the bobber (object 35591) and every window read for fishing are in no table or figure. A zone filter narrows the strip too |
| `/objects/{id}` | Public (docs/LOOT.md, phase 3; comp `object.html`). What a chest, herb, vein or other object gives, on the creature template without kills and deaths. `h1` is the object's name, or `Object 649094` until the addon names it. The facts line says where it was opened, at which looter levels and what it gives. Figures: opened, items, characters, zones. Modules: What it gives (the drop table, over the read the object has most windows of, with the loot rule control for a chest) and Where it was opened (a map of the windows' positions, the newest 600). 404 for an id with no window. `/objects/35591` goes to `/professions/fishing` |
| `/loot/groups` | Public (docs/LOOT.md, phases 4 to 6; comp `groups.html`). Loot rules and group size over every ruleset. The strip: corpses looted, loot rules seen, largest group, creatures under two rules, rolls, groups recorded. Modules, each with its empty state: **What a corpse held, by loot rule** (items per corpse under two rules, `?a=` and `?b=`, else the two rules with the most corpses on creatures seen under both; only sources with 10 corpses or more under each count, each weighted n1 x n2 / (n1 + n2), with the difference, its 95% range, and how many sources and corpses it rests on; the figure over all sources is never shown); **What the looter kept** (receipts that came from a corpse over the items it held, by rule and size, `other creatures` on a size seen only on sources no other size has); **Your share of group loot** (own receipts from corpses, from `group_share_receipts`, against `group_loot` rows of kind looted in the same rule and size, with 1 over the size beside it); **Rolls** (the uploaders' own need, greed and pass by item quality and rule, and items at or above the threshold per 100 corpses in groups); **Kills an hour by group size** (member kills over member hours from `group_spans` and `kills.group_at`, from sessions with kills); **Group composition** (need share by class and armour type, skins per corpse by whether the uploader has Skinning, the only profession a group records, kills an hour with and without a tank and a healer in groups whose members were all seen, no names). `?source={kind}{id}` (`c255851`) narrows every module that can be narrowed to one source and says in one line which cannot (share, rolls, kills an hour, composition), and `?marks=1` adds the developer list of every marked difference between rules or sizes among the 150 creatures and objects with the most corpses under two rules or two sizes. Reads the same `LootGroups` as `/public/loot/groups` |
| `/spells/{id}` | Public. What the client says a spell is (`spells`: cast time, range, cost, passive, description, icon id) and, for a recipe, what it makes and needs. A spell with a name, facts or a recipe has a page. The talent tables on a character's talents page and on a spec page link each talent's spell here; the drawn tree does not link yet |
| `/encounters/{id}` | Public. The items a boss encounter dropped, from `boss_loot`. A drop is counted once per uploader group: rows of one encounter and item within 10 minutes are one drop, and the uploader who saw most of them gives the count. An encounter has no name in the data, so the page says `Encounter <id>`. A **Logged fights** module lists the combat log fights of the encounter, newest first, with the top damage player of each (Combat log fights, Fight and player pages); an encounter with fights and no drops is still a page |
| `/fights/{id}` | Public. One combat log fight counted once however many players uploaded it: the head, every player with damage, healing, damage taken, deaths, interrupts and dispels, the creatures fought, and per player the spells, deaths and auras (Combat log fights, Fight and player pages). Public even when the uploader's character is private (Privacy). 404 for an id no fight has |
| `/players/{Name-Surname}` | Public. A player seen in any upload's combat log, uploader or not: the fights they appear in, newest first and keyset-paged, and the gear, talents and stats of their latest loadout. Links `/c/{name}` when a public character of that name exists. A name with Blizzard's profile or a guild roster row also shows it: head, gear and talents, or the roster page (Combat log fights, Fight and player pages). 404 for a name no combatant, profile or roster holds and for a name its player hid (Claims with Battle.net) |
| `/guilds/{slug}` | Public. A stored Battle.net guild of the region at `{Blizzard's slug}-{battlenet_id}`: its faction, ruleset, member count and roster time, the members by class and the roster, 50 a page, sortable and filterable by class (Battle.net game data, Guilds). A bare id or a stale slug answers a 301 to the stored address; an unknown id is a 404 |
| `/map` | The world map: one seamless map, zoomable down to a zone, with heat from paths, deaths and kills (see Maps). `?character=Name-Surname` is one character's own map (Personal maps), for every viewer who may see that character's page and a 404 for everyone else, noindex. A Timelapse mode beside the layers plays the last 24 whole UTC hours of play zone by zone on the Survey sheet (Maps, Timelapse); the personal map has none |
| `/account/map` | Private, signed in only: the personal map of every character of the account, private ones included (Personal maps). Declared with `->defaults(ScopeRequest::OWN, true)` and `cache.headers:private;no_store`, noindex, not in the sitemap |
| `/developers` | The API reference: how to get and send a key, then every endpoint |
| `/download` | Public. The newest build of the Windows app, laid out as a full-bleed hero stage, a callout strip, a three-part pipeline, an action bento, the privacy table and the release notes. The hero has a download dock: the installer as the main button with its version line, addon zip, `SHA256SUMS.txt` and the GitHub releases page, plus a Release/Beta switch when a pre-release with an installer is ahead of the stable release in semver order (`1.1.8-beta.1` is ahead of `1.1.7`, `1.1.8` is ahead of `1.1.8-beta.1`). The beta channel shows "Download beta for Windows" in the beta blue (`--beta`), "Beta version <version> · date · Windows only · size" and a "Beta release notes" link to `?channel=beta#release-notes`; the page data (`DownloadPage`) lists the channels, picks the requested `?channel=` server side so both Release and Beta work without script, and `resources/js/download.js` swaps the button, meta line and links in place when script runs. The stage runs the full width of the page and its background is the Stranglethorn Vale Survey sheet drawn by `routeArt` (map 1434, fitted to the stage by `resources/js/download.js`; the contour motif shows when the site has no sheets). Beside the dock sits a Scarlet App preview window with Overview, Trail and Feats tabs and an invented character (`Maren Ashlow`), with the feat badges drawn by the real crest component and the feat count read from `Feat::cases()`. Its title bar shows the diamond mark, a pulsing "Recording" status with a session clock, and the tabs; the Overview pane streams a three-line `scarlet.txt` tape (`DownloadPage` supplies the `clock` and the `tape` lines; the stream stops while the browser tab is hidden and never starts under reduced motion). The Trail pane draws its route on the same Survey sheet the first time it is shown. The three panes share one grid cell, so the window keeps one height when the tab changes; the panes that are not shown are `inert`. The pipeline's opt-in switch is a preview only and uploads nothing. The action bento shows an upgrade comparison, links to the Atlas and boards, and, when the release has an addon zip, the zip with the copyable AddOns path (`#addon-zip`). "What Scarlet never records" (`#never`) keeps all nine audited rows: three show first and the other six sit in a closed `details`. The build is read server side from the GitHub releases of `Medalink/scarlet-app` (the newest stable release with an installer, else the newest pre-release; drafts and `beta-channel` are skipped); the cached value carries the beta as `beta`, and a cached value without `beta` reads as no beta. `ClientVersions` keeps reading the stable `version` and cached for 10 minutes, so a page view never reaches GitHub. When GitHub does not answer, the last good answer is shown, and before there is one a link to the releases page. The page's own styles and script load only here (`resources/css/download.css`, `resources/js/download.js`). The landing page's download buttons start the installer itself; a "Download" button in the header links to it on every page, signed in or not; below 390 px wide, where the header has no room for the button, "Download" is the last entry of the Menu instead. The header's site links sit inline from 1280 px wide and in the Menu below that, since the ten links do not fit beside the search and the button at 1024 px |
| `/release-notes` | Public. The running build (version, build number, commit, lines, files, and the lines added and removed by the last commit, this build and all time), a rail of released versions, and one release with its changes grouped by area. Filters by New, Improved or Fixed are query parameters (`?v=0.1.0&only=fixed`), so the page needs no script. The footer of every page shows `v<version>.<build>` and links here |
| `/login`, `/link` | Sign in, link the app |
| `/account` | Account: one card per character (name in its class colour, level, race, class, the ruleset of its latest session, public or private, sessions, time played, last upload) with a Privacy button, the sign-in methods (link, unlink while another remains), the linked installs (revoke), then the dashboard: latest session, the week, feats, play time, gold, comparison, feats within reach, places and when the account plays. A card reads no part sizes or counts, which sum every part of the account and belong to Storage; its newest upload is one `(character_id, created_at)` probe per character. A Discord section holds the two webhooks (Discord webhooks). `/account/settings` is a permanent redirect to it |
| `/account/privacy` | Privacy: one row per character with the state of its three switches and the Privacy button, the characters claimed with Battle.net with a hide switch each and the "Claim characters with Battle.net" button (Claims with Battle.net), and one switch per sharing group of the app (what the app sends next; turning one off stores a refusal, and "Remove from server" deletes what is stored for every character after a confirmation) |
| `/account/api-keys` | API keys: a line linking Battle.net until the account has it, then the keys with their expiry and the form with a 30, 60 or 90 day choice |
| `/account/storage`, `/account/storage/history` | Storage: parts, size before compression, characters, sessions and installs, size by character, by sharing group and by install, the uploads of the last 24 hours with a link to the full history (every upload, `SCARLET_HISTORY_PAGE` to a page, 50 by default, newest first, read without a count by a keyset cursor on `(minute, character id)`, `?before=` and `?after=`, so a page costs what the first costs and a leftover `?page` is ignored), requests by day (Sent is the size of the requests' bodies), and Delete everything you uploaded. One upload is the parts of one character stored in the same minute. `parts` is read once grouped by character and group (`ShowStorage`), `part_claims` once grouped by install (`ShowInstallStorage`, shown as Parts each install lists, where a part two installs list counts for both), and the lists by `(character_id, created_at)` (`ListUploads`) |
| `/account/professions`, `/account/professions/{slug}` | Private, signed in only. The twelve profession pages over only the account's characters (A player's own numbers, Rollups): the same view, scene, modules, filters and `ProfessionController` as `/professions/{slug}`, with the head saying whose numbers they are ("1 of your 3 characters") and linking everyone's page, the trades nav staying under `/account`, "you" for "players" in the module headings, "Your characters by catches" for the board, and no figure of characters who work the profession, since the head says it. `noindex`, no canonical link, no meta description, never edge cached (it is not in `routes/pages.php`, and `cache.headers:private;no_store` on the route sends `max-age=0, must-revalidate, no-cache, no-store, private`), not in the sitemap or in search. A route is a player's own when it is declared with `->defaults(ScopeRequest::OWN, true)`, which `ScopeRequest::ownCharacters()` reads; no controller tests a route name. An account with no character, or none with rows, gets the head ("0 of your 3 characters", or "No play recorded for your characters yet") and one line that Scarlet records this once a character of theirs has recorded the profession's attempts. `/account/professions` goes to the profession with the most attempts or crafts, Fishing when there are none, and carries `?ruleset=` and `?server=`. `/account` and `/account/characters` link it |
| `/account/camps` | Private, signed in only. The camps page over only the account's characters, through the same `CampsController`, view and scene as `/camps`, declared on its route with `->defaults(ScopeRequest::OWN, true)` and read through `ScopeRequest::ownCharacters()`, with the title "Your camps", no meta description, the head saying "1 of your 3 characters" (the characters with camp stays of the account's played characters, from `ScopePlay`; "No play recorded for your characters yet" before any has played), linking everyone's camps, "you" for "players" in the module headings, "Your characters by time by the fire" for the board, and the trades nav of the own profession pages with Camps beside the twelve. Private in the same way as `/account/professions`: no index, no canonical, `Cache-Control: private, no-store`. The answer carries `scope_characters` only for a player's own, so the public API answer is unchanged. With no character, or none with a camp stay, one line says Scarlet records this once a character of yours has camped. `/account` and `/account/characters` link it |
| `/account/sessions` | Private, signed in only: the account's sessions as band cards, newest first, the app's Sessions view (Session bands; comp `account-sessions.html`). `h1` is `Sessions`; a `Sessions` tab sits after `Account` in the account nav. `?character=Name-Surname` narrows the list to one of the account's own characters, a 404 for any other name and for a character of another install; `?before={start}` is the cursor, the first piece's start of the oldest run shown, and `Show more` follows it. The picker lists `All characters` and each own character that has sessions. Declared with `cache.headers:private;no_store`, noindex, not in the sitemap. One `ListAccountSessions` Action reads it |
| `/account/characters` | Redirects to `/account`, where the account's characters, play time by day, gold, level times, imported history and the addons' account totals (Addon counts > Reading) are drawn. Alts exist only there and in the owner bar of `/c/{name}`, which links the account's other characters. No public page, board, rollup or API response groups, dedupes or weights by account: each character is its own player there, and `characters.account_id` and `first_install_id` are hidden from the model's serialization |
| `/dungeons`, `/dungeons/{instance}` | Public. **Index:** every dungeon and raid of the catalog on the `maps` disk (`App\Support\DungeonMaps::catalog()`), and any instance with counted runs that the catalog lacks, as cards ordered by the lowest level, dungeons first and raids after under their own heading. A card holds the name, the level range, runs, characters, median clear time and deaths a run, and the first floor's picture in the dark look; an instance with fewer than `min_characters` characters shows "Too few characters" in place of the figures. **Page:** `{instance}` is the instance map id (`/dungeons/90`). The head names it with its level range and its wings; the tiles are runs, characters, median clear time with the middle half, bosses a run and deaths a run. The tiles are a tally: Runs and Characters count up to their full values once when the page opens, and the other tiles stay as text. Each boss also shows its wipes (`boss_wipes`, one a minute however many players uploaded it, kept when `min_characters` characters wiped on it) and the median fight time of its kills; a catalog boss with wipes and no kill shown is matched by name and keeps the catalog name. The Wings module lists the runs, characters and median time of each wing (`dungeon_runs.wing`, over the merged runs with a boss killed, a run shared by a group counted once by its token) and shows only for a dungeon with wings. Clear time is spread over bins of 5 minutes for a dungeon and 15 for a raid, the last bin holding every longer run, and runs a day over the last 56 days, both read from the merged runs (`App\Support\MergedRuns`). Bosses are listed in game order (the catalog's order), each with kills, the characters who killed it, the kill rate (kills a run, 100% at most) and a link to `/encounters/{id}`, with the loot of each boss (`BossDrops`) in a collapsed row under it. The dungeon's loot is the loot index's item table narrowed to the zone `-{instance}` (`/loot?zone=-{instance}`), the creatures are the creatures met in that zone with their kills and the corpses looted (the counted loot windows; while no creature has been met there, the creatures whose corpses were looted take their place), and the deaths are the top killers of that zone, all under the ruleset and server filters of `/zones/{id}`. The Map section is the floor picker, the floor pictures (plans where the app has drawn the instance, OpenMap's pictures otherwise), the numbered boss pins (from OpenMap's places, or on a plan from recorded kills and else the game's encounter journal) and the Kill places layer (Maps, Dungeon maps; Kill places on plans). A dungeon with several wings opens on its most run wing; `?wing=<name>` picks another and `?wing=all` every wing, and the runs, clear times, bosses and kill places then read only the runs of that wing (`MergedRuns` with `wing`), the Wings module and the wing links keep listing them all. A boss with no kill and no wipe in the wing is left out, and the bosses a wing killed are timed by `median_at_s`, the middle seconds from a run's entry to its first kill of the encounter, and placed on the replay by `median_progress`, the middle share of the run (entry to last leave) gone by then, the scale the kill places use. A drop is counted once per kill that dropped it (`BossDrops` `drops`), so a stack of 200 arrows in each of 2 kills is 2 of 2 kills, and the stack (the items over the kills) is written beside it. The creatures are the dungeon's creatures most killed first, then most met, with each creature's kills the larger of the kill rollup and the kills inside the instance (`kill_places`), and a `critter` flag for a creature seen anywhere as the critter creature type. Every read keeps the `min_characters` rule. A dungeon with no catalog entry and no run is 404 |
| `/cards/{kind}/{key}.png` | Public. The preview card of a character, session, item, dungeon, feat or hardcore ruleset (Search engines and link previews): a 1200 by 630 PNG, 404 for anything the page itself would not show a signed-out visitor |
| `/zones/-{instance}` | Redirects (301) to `/dungeons/{instance}`, with the query kept. `/zones/{id}` with a positive uiMap id is the zone page as before |

### Hardcore memorial

`/hardcore-deaths` and `/hardcore-deaths/{name}` read the uploaders' own hardcore characters, not the death notices
(`hardcore_deaths`). A hardcore character is one with counted sessions filed under a ruleset
of kind Hardcore (`RulesetKind::Hardcore`); sessions of any other kind, flagged sessions and uncounted rows are left
out, and a character counts once.

**Life table.** For each character: `top` is the larger of the highest `level_end` over its counted hardcore sessions
and the level of its first counted hardcore death; the death level is `deaths.level`, or `top` when the row has none.
Only the first death counts, since a hardcore character is done when it dies; a death at level 60 or above is a
character that made it. For each level `l` from 1 to 59: `reached_l` is the characters with `top >= l`, `died_l` the
characters whose first death was at `l`, and `hazard_l = died_l / reached_l`. A character that died at `l` has reached
`l`. The table counts every upload, private characters included, as every rollup does (Every upload counts); the
cards and the replay page are the only places a character is named, and they need it public. A level whose `reached_l`
is under `config('scarlet.min_characters')` has no bar. The class filter narrows the table to the characters of one
class (`?class=<slug>`, a `PlayerClass` slug; any other value fails validation).

**Danger Cliff.** One bar a level for levels 1 to 59: `hazard_l` as a percent, with `Died at level` under the axis and
`Share of characters that reached the level` beside it. The five levels with the highest hazard, among levels that
have a bar, are marked and listed with their share, `died_l` and `reached_l` (ties: more deaths, then the lower level).
With no level that has a bar the block says `No hardcore character has reached a level yet.`, or, for a class,
`No <class> hardcore character has reached a level yet.`

**Will I make 60?** A GET form, `class` and `level`, no script, validated by a Form Request (`class` a class slug, `level`
an integer from 1 to 59). The odds from level `L` are `S = product over l = L..59 of (1 - died_l / reached_l)` over the
chosen class's table (all classes while none is chosen). The block shows `S` as a percent and `reached_L`, the
characters it rests on. It shows no odds and says why, in these words: `Fewer than N characters have reached level L, too
few to work out odds.` when `reached_L` is under `min_characters`; `No character has reached level M, so odds from level L
cannot be worked out.` when a level `M` above `L` has `reached_M = 0`. Under the odds, the five killers of that class
in levels `L` to `L + 4` (59 at most): the killing blows of the counted deaths in hardcore sessions, grouped by killer name with
the count, as the other killer lists are; a killer that fewer than `min_characters` characters died to is left out; a
creature links `/creatures/{id}` by the recorded creature id of its most deaths, else the id the dictionary gives its
name, and a killer that is a player or the world is named as the character page names it. With no deaths there it says `No deaths recorded at these levels.`

**Death Replay cards.** The newest 12 public hardcore characters with a first counted hardcore death, by the time of
that death. A card shows the name in the class colour, the level, class, race, zone, killer and date, and links
`/hardcore-deaths/{Name-Surname}`. With none: `No fallen hardcore character has a public page yet.`

**Replay page.** The head names the character and says `Died at level N`. Sections, each with a literal empty state:
the death pin on the map, drawn with the map viewer (`MapSpec::marked`; no pin when the death has no position); the
recap, up to 20 `death_hits` of the first death, oldest hit to the killing blow, each with the amount, spell, source
and the health after it (`hp`); the talents, the latest build as the character page shows them; and the epitaph, plain
facts: time played, levels gained, kills, quests, dungeon runs, killer and date of death. The replay page shows no gear:
the site stores a character's worn gear in `character_gear` and the character page shows it, but the replay is kept to
the death (`EQ` is not decoded; `inspected_gear` is other players').

**Cache.** Both pages are public and edge cached per URL like the other public pages; the replay is 404 for a viewer
who may not see the character.

### Dungeon run pages

A **dungeon run** is one run of one character: the `dungeon_runs` pieces joined along `continues_previous`
(`App\Support\MergedRuns`; the 30 minute rejoin rule), counted rows only. Its address is `/c/{name}/runs/{at}` with
`at` the epoch second of its first piece's `at`. Level is the first piece's; zone is the one most pieces carry. Time is
the pieces' `inside_ms` added; bosses and deaths are the pieces' `bosses` and `deaths` added, as the dungeon page counts
them, so a boss killed again after a rejoin counts twice there, while the splits list each encounter once, at its
first kill. `run_token` is the last non-null token among the pieces.

**Percentile strip, "vs server".** The run's clear time against the counted runs of the same instance and ruleset
that killed at least as many bosses as this run, by characters whose level at entry is in the same bracket of 5
levels (35 to 39). The run itself is left out. "Faster than N% of level 35-39 runs" with n beside it: N is the
share of the comparison runs that were strictly slower, rounded down, so a tie never counts as beaten. A second strip
reads deaths the same way ("fewer deaths than N%": strictly more deaths). The strip is hidden when the comparison set
holds fewer than `min_characters` distinct characters, and says why in plain words ("Too few characters have run this
at this level to compare"). Runs and characters are filtered as the dungeon page does (`counted`, rulesets).

**Boss splits.** Each boss kill of the run, as seconds from the run's first entry (the kill's `at` minus the first
piece's `at`), beside the median and the fastest tenth (10th percentile) of the same encounter's kills in the
comparison set's ruleset, measured the same way from each run's own first entry. An encounter is compared by encounter
id. The `min_characters` rule applies to each encounter: one with fewer characters shows its time and no comparison.

**Floor progression.** The run's `kill_places` in order, drawn on the instance's floor pictures with the dungeon
page's map and pins (Dungeon maps, Kill places). Kills in one 10-yard cell are one pin, numbered in the order the run
first killed there, and the count of kills in it is listed beside the creature. A floor with no `yards` or no pin is
left out, as is every floor while the pictures are not on the disk; the page never guesses a position.

**Deaths in this run.** Each `deaths` row of the run (decoder `D`) with its time from entry and its killer.
Each death is listed with the first boss the run killed after it ("before Boss", or "after the last boss"), since no row
stores when a fight began. The killer is named as a visitor would see it. The list links to the character page's deaths
(`#h-deaths`).

**Wipes.** The `boss_wipes` rows of the character's own uploads between the run's entry and its last leave, one row a
boss with its wipe count and the least health the boss was left with (one decimal, "0.4% left"). The Wipes figure is "–"
for a run stored before decoder version 31, which recorded none, and "0" for a run with none lost. A boss wiped and
never killed follows the kills in the splits.

**Run combat.** The damage, healing, interrupts, dispels and avoidable damage meters of the run (`meter_totals` rows of the
dungeon place within the run's span): the total, the rate over the fights for damage and healing, and the best single
fight.

**Route.** The subzones walked in order (`dungeon_runs.subzones`) with the boss kills after them. With no subzones the
module is left out, since the kills are the boss splits already. The title joins the dungeon and the wing ("Scarlet
Monastery: Library"), or is the wing alone when it already names the dungeon.

**Shared run.** The runs of other characters that are the same run, found by one pure function over rows
(`App\Support\SharedRun`), in this order:

1. Same `run_token`, when both runs have one: the addon's own token, which every grouped Scarlet player in the instance
   converges on. Two tokens that differ are two runs: the boss kills are not tried then: a token names one run, which is
   stronger evidence than kills that happen to be close.
2. Else, when at least one of the two runs has no token, the same instance, entries within 30 minutes of each other, and
   at least one boss kill of the same encounter within 15 seconds of each other.

Matching is against the viewed run only, with no chain through a third. `group_mates` is never read. A run with a token
also finds runs of that token that began more than 30 minutes away (a player who joined late); a boss that run's players
killed before it entered is listed as "before entering". A member whose
character is public shows by name and links its run page. A member that is not public shows by name too, unlinked, and
gives only its boss kill times: no loot, rolls or deaths, to every viewer, its owner included.

What the section shows: the boss kill times, the earliest of the members' own points of view; the public members' loot
(item, quantity, and the AHledger value (credited as the item page does) where a price exists), under each member's
`show_economy` switch; and the roll winners, from the `loot_rolls` rows of public members' uploads, each by the name
the game gave, or `ResolvePlayerName` gives for an old pseudonym ("a player" when none explains it). A member's loot is
its own receipts (`loot_drops` with `via = receipt`, the `O` lines) inside its run, summed per item; the table lists the
20 most valuable and says how many more there are. The same roll seen in several uploads (the same item within 60 seconds,
the same winner or one side unnamed) is listed once, with its name when any upload resolved it; at most 20 rolls are listed.

### Session bands

`/account/sessions` lists account runs as band cards (comp `account-sessions.html`; `x-sc.session-band`). The card is the
one the desktop app draws in its Sessions view: the two look the same. `x-sc.session-card`, which the account home, the
character's sessions list, the hub and the design system use, is not this card and does not change.

- **Account run.** `AccountRuns` numbers the `sessions` rows of a list of character ids, the account's own or one of
  them, ordered by `(session_start, end, character_id)`: a piece starts a new run unless it starts at most
  `Runs::GAP_SECONDS` after the largest end so far in the rows before it, whoever the character is (a running maximum,
  so a piece that ends inside another's span does not cut the run). A run with under `ShowSession::MIN_PLAYED_MS` of
  played time is left out, as in the character's list. Pages are newest first, 12 runs, and `before` is the first
  start of the oldest run on the page before: a run depends only on earlier pieces, so the cursor drops the later rows
  before numbering. One query reads a page's pieces as `(character_id, session_start, played_ms)`.
- **Main character.** The cast is ordered as the app's `Group::chars()` orders it: by the sum of `end - start` over
  that character's pieces in the run, largest first, a tie keeping first appearance in `(start, end, character_id)`
  order. The first is the main character. The band links to the main character's session page at the start of its
  first piece in the run. The title and zone are read from that character's own pieces of the run (`Headline::read`, the
  reading `titles()` uses), so when the character's own history cuts those pieces into more runs than the account's run does,
  the session page it links can carry another title.
- **Rate, one definition.** Per cast member, over that character's own pieces in the run. Under
  `SessionRecords::MIN_PLAYED` seconds played there is none. A character below `RulesetSummaries::TARGET_LEVEL` at the
  start of its first piece gets XP an hour (the XP gained over the played hours; none when no XP was gained). A
  character at that level gets gold an hour, `(copper_earned - copper_spent) * 3600 / seconds`, which can be negative
  and then carries a minus sign (a gain carries no sign, as in the app); none when the economy group was never sent or no money moved. `SessionRecords` and the band
  read the same function. The page is the owner's, so economy figures are always shown. The headline figure is the main
  character's; each later cast member shows its own after its played time, a loss with its sign.
- **Card.** Left, a band of the Survey sheet of the run's main map with the route on it, fading into the card on its
  right edge, and a zone label bottom left (`Zone`, then `+N zones`). The route stays clear of the bottom 26 px
  (`data-route-foot`), where the label is written, so the start ring never sits on it. A run with no recorded route (a
  session spent inside a dungeon, or path sharing off) shows the Survey sheet of the zone the label names, with no route
  on it, centred and cropped to cover the band (`cover` in the route spec, drawn by the same element and script as a
  route). The zone is found by name in `map_rects`; when its map has no sheet in `public/map-sheets/manifest.json` (a
  dungeon, a city with no sheet) or the site has no sheets, the band keeps its column with the label on the plain ground, so the list stays aligned. Middle: `day · clock to clock · played`
  (the played time of the pieces added up, never more than the seconds the pieces cover, so a stretch two characters
  share counts once, as in the app), the title, the cast row (class-colour dot, name, level or `a to b`; with more than one character each adds its played
  time, and each one after the first its rate as `7g 20s an hour` or `7,200 XP an hour`), and the totals in this order:
  `N kills`, `N quests`, `N dungeon runs`, `N deaths`, each left out at zero. When the headline rate is gold the totals
  end with `<money> earned` and `<money> spent` (each left out at zero), which explain the net figure. No XP total and
  no distance. Right: the rate, a large figure over `XP an hour` or `gold an hour`. The newest run of the first page is the taller hero, with 24 small columns under the figure
  (XP per time bucket, or the copper that came in per bucket for a gold run). A run with no rate draws no figure.
  Under the totals, the `With` row names the other players of the run, as the app's card does: the word `With`, then at
  most five names, each with the class-colour dot of its class file (a grey dot when none is known), then `+N more` for the
  rest of a raid. It is read from `group_mates` (decoder version 25), for the pieces of the run: a player in two pieces
  is one name, the seconds added and a flag true if true in either piece, and every character of the account is left
  out. Order: friends and guild mates first, then the most seconds grouped, then the name. A run with no other player
  draws no row, and neither does a run decoded before version 25 until `ingest:redecode --outdated` has filled its rows.
  Names are stored as the upload carries them and only the signed-in owner is shown them, on this page; the band is one
  link, so a name is not one. Nothing else reads the table.
- **Sizes.** Row: band 330 px, rate block 190 px, figure 34 px, title 23 px, at least 108 px high. Hero: band 500 px,
  rate block 230 px, figure 58 px, title 38 px, at least 212 px high. The map is drawn with the Survey sheet's own
  look (`brightness(1.75) contrast(1.06)`), the route as on the session page (walked line scarlet 2 px, flown dashed
  violet, start circle, white level diamonds, scarlet end diamond), and class colours come from `ClassColor`. Under
  720 px the band goes on top at full width (150 px, hero 210 px) and the rate block sits under the text.
- **Map art.** The route element carries `data-route-lazy="12"`: the route draws at once, and the tiles load only once the
  band is within 300 px of the viewport, at the finest zoom that needs at most 12 tiles (the session page keeps its 40 and
  loads at once). A route spec with `cover: true` has no points: the script scales the sheet to cover the whole band instead
  of fitting the route inside its padding, and other users of the script never set it. The page carries the Survey credit line of Maps:
  "Terrain © Blizzard Entertainment. Drawn by Scarlet.", since its tiles are always the Survey look's.
- **Cost.** A page is 12 runs and never builds a recap per card: one query for the pieces, one for the `sessions` rows
  of the page, one each for the zones and the levels, and one route read per card for the main character's pieces.
  The hero reads its columns from `xp_gains`, or from the `money_changes` that came in for a gold run, of the main
  character's pieces: one query, not a recap. The `With` rows of the whole page are one more query on `group_mates`,
  by character and session start for every piece of the page, run only for the signed-in owner; the rows exist only with `social` on. A page where some band has no route and a zone that has a sheet adds one
  query for all of them (`map_rects` by the zone names, read only for the ids the committed `map-sheets/manifest.json` draws,
  a file read of 35 KB). A page of 12 measured 51 queries and about 70 ms on the first page (the hero's columns included)
  and 46 queries and about 70 ms after it before the `With` rows, and 52 queries and about 72 ms and 47 queries and
  about 72 ms with them (7 of the 12 bands drew a row), over the seeded development account of 6 characters with 234
  `group_mates` rows, five warm runs each; the route reads (two queries each) and the title reads of each distinct
  main character dominate.
- **Words.** The `h1` is `Sessions`. An account with no run shows one sentence. No tagline, helper text or label
  beyond the ones above.

### Search engines and link previews

Every page's head carries a title ending in ` | Scarlet` (pages that name themselves, like the landing page and the
sign-in page, leave it off), a meta description, a canonical link, and Open Graph and Twitter tags with one share
image, 1200 by 630: `public/share.png`, or the page's own card (below). A link shared in Discord, Slack, X, Facebook,
iMessage or WhatsApp shows the page's title, description and that image. The landing page also carries a `WebSite`
JSON-LD block.

**Preview cards.** Six kinds of page carry a card of their own in `og:image` and `twitter:image` (1200 by 630 PNG),
and every other page keeps `share.png`:

| Page | Card |
| --- | --- |
| `/c/{name}` | The name in its class colour, level, race and class, time played, kills, quests and deaths. |
| `/c/{name}/sessions/{start}` | The session's title and figures, and its route drawn from the session's path points on a plain dark sheet. |
| `/items/{id}` | The name in its quality colour, the facts line the page shows (item level and type, required level, binding, sell price), and the AHledger price the page shows, credited as the page credits it. The stored tooltip is on no page, so it is on no card. |
| `/dungeons/{instance}` | The dungeon's name and the figures its page leads with. |
| `/feats/{key}` | The feat's name, what it counts and its tier thresholds. |
| `/stats/{slug}` of the hardcore ruleset | Hardcore deaths by the level the character died at (the Deaths section's counts). |

A card shows only what its page shows a signed-out visitor, and the page names its card only while that holds. A
character's card needs `is_public`; a session's card also needs `show_sessions`; the economy figures of a character or
session appear only with `show_economy`, as on the page. An unknown, private or hidden entity has no card: the page
keeps `share.png`, and its card address answers 404. Nobody who is signed in sees a different card, because a card is
always drawn for a visitor. A card carries no game art, icon or model: it is type, rules and chart marks, in the site's colours (`--bg`, `--panel`, `--line`, scarlet
`--accent`) and fonts (Sofia Sans Extra Condensed, Sofia Sans, Martian Mono).

A card is served at `/cards/{kind}/{key}.png?v={stamp}`, with `kind` one of `character`, `session`, `item`, `dungeon`,
`feat` and `hardcore`, and `key` the character's name, the session's `{start}-{name}`, the item or instance id, the feat
key or the ruleset's slug. Only that canonical key has a card (a name in other letters, an id with leading zeros or a
session address inside a run is a 404), so an entity has one file. The stamp is read from a few indexed columns of the
entity, never from the aggregates the card draws: a character's row, the pieces of a session, an item's `updated_at`,
top name and newest AHledger scan (`ItemMarketScan`), a feat's catalog row and its `feat_shares` rows.
The dungeon and hardcore cards draw on the 15-minute continuous aggregates and the death table, which have no cheap
probe, so their stamp is the quarter hour (`CardStamp::refresh`): such a card is drawn at most once in 15 minutes,
and the page naming it runs none of the card's queries. The stamp lets the page name the card without drawing it. The
request checks the entity's visibility again and runs under the pages' statement timeout (`scarlet.timeout`). It
draws the card with GD and FreeType when no file exists for the entity's stamp, keeps it in
`storage/framework/cards/{kind}/` and deletes the entity's earlier file, so a card is built once per version of its
entity and rebuilt when the entity changes; a request that finds its file deleted by such a rebuild draws it again. A
card whose entity goes private or is removed while it is drawn answers 404 and is not kept. The answer is `public, max-age=604800, s-maxage=60` when `v` is the current
stamp (a stamped address never changes content, and the shared lifetime matches the pages', so a character who goes
private is not served from a shared cache for longer than their page) and `public, max-age=60` when it is not. The
route has no session and sets no cookie (`scarlet.art`) and runs under the pages' rate limit. The fonts are the site's
own `woff2` files, found through the Vite manifest, since the production image has `public/build` and no
`node_modules`. GD's FreeType draws a variable font at its default weight only, so heavier text is drawn at twice the
size with a stroke and scaled down. Both images carry `gd` with FreeType (`docker/dev.Dockerfile`,
`docker/prod.Dockerfile`).

Search results, the sign-in page, the account pages, the link page and a private character seen by its owner carry
`<meta name="robots" content="noindex">` and no canonical link. Every other page names itself as canonical: the
canonical is the page's path with the query string dropped, so filter variants (`?server=`, `?class=`, `?cursor=`,
`?rule=`, `?level=`, `?layer=`, `?sessions=`, `?view=`, `?zone=`, `?min=`, `?max=`, `?quality=`, `?sort=`) point at the unfiltered page. `/stats?ruleset=x` names `/rulesets/x`,
and a character page names the character's stored spelling (`/c/Name-Surname`).

`/sitemap.xml` is a sitemap index. It lists `/sitemaps/pages.xml`, which holds the fixed pages and a ruleset, board
and talent spec page for each that exists, and one file per 25,000 rows for each kind: public characters
(`/c/{name}`, with `lastmod` from `last_seen_at`), creatures, items, objects (those the search finds), zones and quests. `robots.txt` disallows
`/auth/`, `/account` and `/link`, and names `https://scarletweb.io/sitemap.xml`.

The JSON answers the pages fetch (`/api/v1/public/*` and a character's heat endpoint) carry
`X-Robots-Tag: noindex` instead of a robots.txt rule, so a crawler following a URL into them does not index them.

`tools/share-image/build` draws the share image and the touch icon from `share.html` and `icon.html`.
`node e2e/seo.mjs <base URL>` asks a running site for all of the above, including that every card a page names is a
1200 by 630 PNG with the long cache header, and prints what is missing.

### Art and game layer

The stats pages show the same numbers as art and as a game (owner, 2026-11-21: "more fun, more gamified and more
visual", "better art and better backgrounds"). The look is still the survey sheet; this layer adds what a survey
sheet has and the pages lacked. `resources/css/hubs.css` holds it, on the Scarlet tokens, and loads with `tailwind.css` on every page. `sessions.css` (the account's
  sessions and the design system page) and `talent-frame.css` (the talent pages) are their own Vite entries, loaded only by the pages that list them in `styles`.

- **Contour sheet.** `tools/art/contours.mjs` draws `public/art/contours.svg`: isolines of a seeded noise field at the
  sheet's two line alphas, every fifth line heavier, crosses on the summits. The same seed writes the same bytes. It
  sits behind the head of every app page (`body.art`) under a scarlet glow and fades into the plain sheet, and it
  fills a `.plate` band and the podium plinths.
- **The map as the hero.** `/stats` and `/rulesets/{slug}` open on the world map with path heat behind the title
  (`.pg-hero`), the way a zone and a character page do. The map there is decoration: it takes no pointer and is
  hidden from assistive technology. The interactive map stays in "Where characters go".
- **Icons.** `<x-icon name>` is one authored set on a 24-unit grid with one round stroke, coloured by its text.
  No emoji and no icon font.
- **Crest materials and tier colours.** A crest is steel, pewter and parchment, with gold at Scarlet only. The tier's colour
  is the enamel field, the inlay, the gem and the banner's band. `resources/crests/kit.json` is the one table (`artisan crests:kit` writes `App\View\Sc\CrestKit` and the `--tier-N` tokens from it);
  each crest's gradients take ids unique to that crest. A character's
  name carries its class in the game's class colour (`data-class` sets `--class`). Horde and Alliance have one
  colour each. Colour never carries a fact alone: a tier is also named, a class also written.
- **Motion.** The tally counts up once when a page opens, and a character's head plays its history back the same way. Bars on a rule, rank tracks, plinths and flags grow in as
  they scroll into view, with CSS view timelines only, so a browser without them and a viewer who prefers reduced
  motion get the finished page.

- **The camp scene.** `/camps` opens on the game's own Basic Campfire, Camp Tent and Camp Chair drawn in three.js
  through the scene module of the profession pages (below; `scene/scenes/camp.js` and the `camp` setting): the models'
  geometry and textures, their flame emitter and their two lights. The campfire model's spark emitter runs but is drawn
  with front faces only, which hides it, as the head has always looked (`cull` in the scene file). The smoke and the
  ground are drawn by the page, and the line under the head says so. Three callouts on the models carry the share of visits that sit down
  and that use a tent, and the share of Camp Benefits that came with the Camp Chair buff. The scene loads only when
  the head is on screen and the browser has WebGL, stops drawing while the head is off screen or the tab is hidden,
  and draws one still frame under reduced motion (a drag still turns it). When the art is not on the disk the head is a
  plain page head with no stage; when WebGL or the art fails after the page is drawn, the stage keeps its height and
  lists the three callouts. The art is Blizzard's: `tools/scene-art` (`camp`) writes it to the `maps` disk under `camp/`
  (`camp.json`, `tex/<file id>.png`, `icons/<spell id>.png`), `/scene-art/camp/*` serves it with the cache headers of the
  map tiles, `bin/deploy maps` carries it to the server, and no model, texture or icon is committed. The benefit icons in
  the table come from the same folder and are empty squares without it.
- **Item icons** (owner, 2026-11-22). Every item on a profession page shows the game's icon: what comes up, the clams, crates
  and trunks and the poles on a gathering page, and what a recipe makes and the materials the crafts used on a crafting page.
  30,350 items of build 1.60.1.71139 share 3,377 icon files, so the art is stored once per file, not per item or per scene:
  `tools/scene-art/items.mjs` reads the client's `Item` table and writes `items/items.json` (item id to icon file id) and
  `items/icons/<file id>.png` to the `maps` disk. `App\Support\ItemIcons` owns the folder: a page asks for the icons of its
  rows in one cache read, each answer (`0` for none) lives five minutes, and the 30 thousand entry map is read from the disk
  only while an answer has expired. `/item-icons/item/<item id>.png` (an id of at most 7 digits; a longer one is a plain 404) serves the same file by item id, with
  `public, max-age=300` on the file and on the 404 for an item with no icon or no folder, since its address holds no version and a rebuilt
  map must reach browsers and the edge soon; the desktop app uses it. nginx does not match that path (its icon rule takes only `/item-icons/<file id>.png`),
  so PHP's header holds. `/item-icons/<file id>.png` serves a file with the scene art's cache headers, and its
  address carries `?v=` with the time `items.json` was written. The image has its width and height, so a row does not move
  when it loads. Without the folder the tables are as they were, with no placeholders. The art is Blizzard's and is never
  committed. An item the map lacks takes the icon Blizzard's item media names for it (Battle.net game data, Item icons).
- **Spell icons** (owner, 2026-11-22). The class pages' rows show the game's spell icons, stored as the item icons are: once per icon
  file, with a map from spell id to file. `tools/scene-art/spells.mjs` reads the client's `SpellMisc` table (`SpellID`,
  `SpellIconFileDataID`) and writes `spells/spells.json` and `spells/icons/<file id>.png` to the `maps` disk: 31,859 spells share
  2,342 icon files. `AppSupportSpellIcons` and `ItemIcons` are two folders of `AppSupportIconFolder`, which holds the caching,
  and `/spell-icons/<file id>.png` is served as `/item-icons/` is. The folders stay apart, so an icon file that is both an item's
  and a spell's is stored twice. `<x-item-icon :spell="$id" />` draws a spell's icon from its id and an empty square when the
  icon is missing; a row the game has no icon for passes no id and shows no square.
- **Profession scenes** (owner, 2026-11-22: "create a page like this for every profession and gathering"). Each
  profession page opens on a head built like the camp's, drawn from the game's own models. The code is general:
  `resources/js/scene.js` is the page script (WebGL check, load when the head is on screen, callout placing, the
  `data-state="off"` list) and loads one scene's spec and `resources/js/scene/mount.js` as chunks of their own. A scene is
  a data file in `resources/js/scene/scenes/` (`fishing.js` is the first; `camp.js` is the camps page's): the props with where each stands, how each
  model's emitters are tuned, the point each callout stands on, the camera, fog and bloom, and a `setting`, which is
  what the page draws itself. There are three settings. `water` is still water with the moon's glitter and a low bank
  under moonlight (Fishing). `ground` is open ground under one low light, with any number of small warm lights that
  flicker, such as a forge or a lantern (Herbalism, a meadow at first light; Mining, a mine floor lit by a forge;
  Skinning, tanning racks at dusk; and the eight crafting scenes, each a workshop with its station, where the props a
  callout stands on are keyed `station`, `work` and `stock` in every one). Both draw their earth with `settings/land.js`.
  `camp` is the camps page: flat packed earth under a moon, the smoke column (`settings/smoke.js`), and a fire the model
  lights itself: the campfire model's own two point lights and their flicker track, the glow of its camera-facing flame
  batches (`model.js` tags a batch on a bone that faces the camera `userData.billboard` and the setting turns it), its
  blend 7 core and the bloom all follow that one track. A scene that needs another adds a
  module to `scene/settings/` and names it in the spec; a setting may also define `attach(placed)`, called once with the
  placed props, and `warm(dt)`, called with each warm-up step, and its `step` gets the camera and the frame's `dt`. A prop's `emit` may name `all` in place of an index. A
  prop's `emit` lists the model's emitters to draw by index, each with its own rate, size and brightness (an emitter the
  spec leaves out is not drawn). The core draws one facing the camera, stretched along its velocity (`streak`, or by
  the model's tail) or flat on the model's ground plane for water rings (flag `0x1000`), additive and alpha-blended
  alike, and `bite()` ducks a floating prop and fires its
  model's splash emitters; the Fishing scene does that on its own every 7 to 12 seconds. The head markup is the camp's
  under `.scene-head` and the shared `.callouts`, `.callout` and `.credit` rules (`resources/views/pages/profession.blade.php`,
  and `design/scene.blade.php` over invented facts), the stage's label and the credit line are `App\Support\Scene::label()` and `credit()`, so each text exists once, and the stage element carries
  `data-scene`, `data-models` and `data-texture`. The art lives on the `maps` disk under the scene's name
  (`fishing/fishing.json`, `tex/<file id>.png`), is written by `tools/scene-art` and is served by
  `/scene-art/{scene}/models.json` and `/tex/{id}.png` with the camp art's cache headers and `?v=`
  rule; `App\Support\Scene` names the scenes and `App\Support\SceneArt` owns the folder. `/design/scenes/{scene}`
  (local environment only) shows a scene's head over invented facts, for the professions, the camp and the nine classes. The scene builds with three 0.187, which has dropped the soft shadow filter the approved prototype was tuned on: shadows
  use the plain filter.

What the layer adds to each page:

| Page | Addition |
| --- | --- |
| `/stats`, `/rulesets/{slug}` | The hero and a tally of seven figures with glyphs (characters, highest level, hours, kills, deaths, quests, dungeon runs). **Records across every character**: the deadliest creature, where most characters die, the most dangerous level, the slowest level, the busiest hour, the most run dungeon, the most trained profession (professions only, not weapon skills), the most used emote across characters and the share of experience from quests at the highest level, each from a figure the page already reads, each left out when its figure is missing. One death is not a record: the creature and the place need two. **The next round numbers**: kills, hours, quests, deaths, dungeon runs, jumps and gold earned read off a rule whose right end is the next of 10, 25, 50, 100, 250, 500 and so on. **The climb**: the median played time to each level as a ridge from level 1 to the cap, with a flag at each level where characters stand now (the published reach counts, level by level: reached L less reached L + 1) and a dotted line from the end of the ridge to the cap. The dotted line is not data and says so; a flag at a level past the ridge stands on it. A flag is one level's own count, so one under the character threshold is not drawn. The climb is left out until the curve has two levels. **Classes played** and **Horde and Alliance**: characters by class and by faction (`Rollups\Roster`), a class under the character threshold left out. The modules sit in chapters: Levelling, Danger, Dungeons and skills, Who plays, Gold and time, The world. The tally replaces the old figures row; the count at the level cap stays in the level cap table |
| `/leaderboards` | The hall: every board with the character that leads it now and how many characters are on it, for the chosen ruleset and server. It replaces the redirect to one board, and the board picker's first choice, "All boards", leads back to it. A block above the boards, "This week", holds up to four spotlights of the UTC week (Monday 00:00 to now, labelled with the dates): the five fastest to level 20 with no death at levels 1 to 19 (whole-life characters, ranked by played time to 20), the five fastest dungeon runs that killed a boss (the instance named), the most fish caught in one clock hour, and the most Camp Benefits gained. Each is a board of up to 5 public characters with plausible play, in the chosen ruleset or server; a spotlight nobody is on is left out, and the block is left out when all four are. `App\Actions\Public\WeeklySpotlights` reads `character_levels`, `deaths`, `MergedRuns` (the runs of the week only), `gathers` and `camp_benefits` live with a time bound on `at`, and the page's own edge cache is the only cache, so a spotlight is never older than the boards |
| `/leaderboards/{board}` | The first three rows of the first page stand on a podium of gold, silver and copper plinths; the table lists the rest, and later pages are the table alone. New boards: `most-kills`, creatures killed, and `most-jumps`, jumps, both counted from the first recorded session, and `most-time-by-the-fire`, seconds near a campfire (`camp_stays_daily_character`, counted stays), and `most-fish-caught`, `most-herbs-gathered`, `most-ore-mined` and `most-creatures-skinned`, looted gathering attempts (`gathers_daily_character`, counted rows), and one board of crafts for each crafting profession, `most-alchemy-crafts` to `most-first-aid-crafts` (`crafts_daily_character`, counted rows) |
| `/c/{name}` | The head carries the class colour on its dot, a glyph on each figure and a rule from level 1 to the cap with the character's level marked. Record tiles carry glyphs. **Standings**: the character's place on every board it is on, among public characters of every ruleset, with gold, silver and copper for the first three places, each linking to its board; shown for a public character only, since a board lists no other. `GET /public/characters/{name}` carries the same list as `standings`. Records tiles for **Jumps** and the **Favourite emote**, and a bar of **distance by mode** (running, walking, mounted, swimming, flying, in yards): each shown only when the character has rows for it, so an owner who stopped sharing `movement` or `social` loses nothing. **Feats**, 258 feats of five tiers each (below): the 74 general feats and, for every class, its class, talent-tree and role feats. The page shows the six rarest the character has earned in two rows of three, and "View all" opens a dialog with every feat the character can hold: those earned first, then those not yet earned. **Pinned feats**: the owner pins up to three feats (`characters.pinned_feats`, a list of feat keys in pin order, limit `Character::MAX_PINNED_FEATS`) with a toggle on each card in the dialog, whose header shows "2 of 3 pinned". Pinned feats show for every viewer in a row of their own above the six, in pin order, in the same three-column grid. A pinned feat is not also one of the six: the next feat in the order takes its place. In the dialog a pinned feat stays in its group. A fourth pin is refused until one is unpinned. A pinned feat with no row for the viewer (a gold feat while the economy is hidden, or a feat not stored) is skipped. The toggles are a Livewire component for the owner only (`?as=visitor` shows none); visitors get plain HTML with no Livewire. The dialog stays open at its scroll position while a pin saves. A visitor's page is edge-cached for a short time and the API answer for 30 seconds, so a visitor may see the old pins until they expire. The summary counts feats (`{held} of {total} feats`) and, by the tier each holds now, how many are legend, scarlet, gold, silver and copper. A feat not yet earned shows what copper takes; one with a tier shows what the next takes, and a track of five segments shows how far up it is. The order is rarity: the fewest characters holding the tier this character holds, ties by the higher tier, then the order of the table below; the feats not yet earned follow, closest to copper first. Rarity orders the list and is never shown or published. The gold feats (Earner, Spender, Tycoon, Windfall) are listed only when the economy is shown. `GET /public/characters/{name}` carries the same list as `feats`, each with `pinned`; a pinned feat keeps its place in that list |

A feat counts what the character shares, and the gold feats follow the economy switch. An observed count
(DESIGN "Mid-life characters") starts when Scarlet first saw the character, and the module says "since" that date
for a character not recorded from level 1. A value is rounded down before its tier is read (whole hours, one
decimal of a world width), so a feat never shows a tier its number has not reached. A share on the track is rounded
down too, so a segment is full only when its tier is held. Unbroken is also left out when the first death has no
level.

A feat is **new** to its owner when the tier its stored value holds is above `character_feats.seen_tier`, the highest
tier of that feat the owner has been shown (smallint, default 0). A `seen_tier` of 0 means the feat was earned for the
first time; above 0 it was upgraded. A tier that falls and climbs back is not new again, since `seen_tier` never goes
down. The migration that added the column set every existing row to the tier its value held, so nothing earned before
the deploy is announced; a row inserted later starts at 0, so a new character's first feats are. The feat refresh
(`StoreCharacterFeats`) never writes `seen_tier`. Only the owner reads it: the owner's feat wall (`ShowOwnedFeats`, as
`new`, gold feats included) and the app's signed `GET /installs/me/feats` (docs/API.md). `MarkFeatsSeen` raises
`seen_tier` to the tier shown, never above the tier the value holds now, and is safe to repeat and to run at once;
`POST /installs/me/feats/seen` and `MarkOwnedFeatsSeen` call it. `GET /public/characters/{name}` carries neither
`seen_tier` nor `new`.

**Account crests.** A general feat is also counted across the characters of an account (`Feat::account()`: `sum` adds the
characters' counts, `max` takes the highest and names its holder, `none` for class, talent-tree and role feats; 39, 33
and 169 feats). Its account tiers read the feat's `accountThresholds()`: the character's, times 1, 2, 2, 2, 2 for a `sum`
feat (Summit is 20, 60, 120, 180 and 300 levels), the character's for a `max` feat. `ShowAccountFeats` computes them on
every read from `character_feats`, with no stored account row: for a signed-in account over `Character::ownedByAccount` (the
characters with its `account_id` plus those its installs sent), for an install over `Character::ownedBy`. The gold feats follow the economy switch:
on the site the account row shows them when any of the account's characters shows its economy, and the install API shows
them. `/feats` signed in and `/account` open on an `Account` row of crests, earned first, then the started ones; a feat page
shows the account ladder beside the character's when the feat has one. The install API's `account` block carries the
cards and the account feats not yet shown, and `install_account_feats` (install, feat, seen tier) records what the app showed.

**Feat toasts.** The signed-in owner of a character sees a toast on that character's page for each new feat, in the
order of `new`. The stack is part of the owner's Livewire feat wall, so a visitor, a signed-out viewer and `?as=visitor`
get no toast markup and no script work. About 600 ms after the page has loaded, and only while the tab is visible
(otherwise when it becomes visible), the toasts play one at a time at the bottom right, above the page and above an
open feats dialog. Each says "Feat earned" or "Upgraded from Rare", the feat name and its new tier, stays 4.2 s,
pauses while hovered or focused, and has a close button; the next follows 300 ms after one leaves. At most five play.
When more are new, a sixth toast says "N more feats" with a "View all" button that opens the feats dialog. Showing a
toast marks it on the server (`FeatWall::seen`, through `MarkOwnedFeatsSeen`): the toast's feat and tier, or for the
"more feats" toast every feat beyond the fifth. A toast that never showed is not marked, one that was closed early
stays marked, and a reload after the sequence shows nothing. A pin toggle re-renders the section but not the stack,
so it does not restart or repeat the sequence. The crest is drawn in the new tier's colours without the
piece the tier adds. At 120 ms that piece attaches (the shield scales in, the crown drops, the banner rises, the wings,
spurs or laurels spread, the rays scale up), a burst of light grows behind it (two at Scarlet, 260 ms apart), a
white copy of the piece flashes at 400 ms and the ghost of the next piece fades in at 900 ms. With reduced motion there
is only a 150 ms fade and the crest is drawn complete.

A feat is one tier of one ladder. Uncommon comes in the first session or two. Each later tier takes several times the
play of the one before: rare about 50 hours, epic about 200, legendary about 500 and scarlet, the top tier, about
2,500 (owner, 2026-11-21: "much much much harder", "bronze can be easy to get people interested but then things get
slow", "make legends larger, go 150k" for kills with legendary at 30,000). The thresholds were sized from the rates of
one character that plays a lot (53 kills, 2.7 quests and 0.29 world widths an hour), so they are a first setting.
Summit, Unbroken, Artisan, Explorer, Cartographer, Questing and Tracker stop where the game does: scarlet is the level
cap, five professions at 300, or most of the zones, areas, quests and rares of the world. No scarlet asks for more than
one character can reach (owner, 2026-11-22: "capped to possibility"). Cartographer counts the discoveries that give experience: the client's
AreaTable has about 585 such areas in the zones of the two continents, and a discovery gives none at the level cap or
far above the area's level, so scarlet at 500 asks for the areas of both factions' zones found while leveling. Artisan and Master count
Cooking, First Aid, Fishing and the two primary professions with the highest ranks, each at most 300, and leave out
Lockpicking and Poisons. `skill_ups` keeps the highest rank of a profession the character dropped, so a dropped
primary can stand in for a held one, but the count never passes what two primaries reach. No feat counts yards flown: the realms have no flight a player
steers (taxis are not movement stretches), so no character could earn one. Delver, Crafter, Angler and Gatherer are
sized for play given to them, such as 130 hours of fishing. The summary counts the feats held, and its counts by
tier add up to them.

| Feat | Counts | Uncommon | Rare | Epic | Legendary | Scarlet |
| --- | --- | --- | --- | --- | --- | --- |
| Summit | levels reached | 10 | 25 | 45 | 55 | 60 |
| Veteran | hours played | 2 | 50 | 200 | 500 | 2,500 |
| Devoted | days played | 3 | 14 | 60 | 150 | 365 |
| Steadfast | days played in a row | 2 | 7 | 21 | 60 | 180 |
| Seasoned | weeks played | 1 | 4 | 12 | 26 | 52 |
| Regular | sessions played | 5 | 60 | 250 | 600 | 3,000 |
| Long Haul | sessions of two hours or more | 1 | 15 | 60 | 150 | 600 |
| Longstanding | days since the first recorded session | 7 | 30 | 90 | 180 | 365 |
| Unbroken | levels reached without dying (only for a character recorded from level 1) | 10 | 20 | 35 | 50 | 60 |
| Slayer | kills | 100 | 2,500 | 10,000 | 30,000 | 150,000 |
| Bestiary | kinds of creature killed | 10 | 250 | 750 | 1,250 | 2,000 |
| Finisher | killing blows of your own | 50 | 1,000 | 5,000 | 15,000 | 75,000 |
| Gladiator | players killed | 1 | 25 | 100 | 500 | 2,500 |
| Rampage | kills in one session | 50 | 300 | 600 | 1,000 | 2,000 |
| Fallen | deaths | 1 | 10 | 40 | 100 | 400 |
| Flattened | points of damage in the biggest killing blow from a creature | 50 | 300 | 1,000 | 2,500 | 5,000 |
| Nemesis | deaths to one killer | 2 | 4 | 8 | 15 | 30 |
| Territorial | kills in one zone | 50 | 500 | 1,500 | 4,000 | 12,000 |
| Roamer | zones with 100 kills or more | 1 | 8 | 16 | 24 | 32 |
| Questing | quests turned in | 10 | 150 | 500 | 1,000 | 1,500 |
| Errand Runner | quests turned in in one session | 3 | 10 | 20 | 35 | 50 |
| Fickle | quests abandoned | 1 | 20 | 75 | 150 | 300 |
| Cartographer | areas discovered that gave experience | 5 | 100 | 250 | 400 | 500 |
| Local Hero | zones with 25 quests or more turned in | 1 | 4 | 8 | 12 | 18 |
| Thorough | quests turned in in one zone | 10 | 30 | 60 | 90 | 110 |
| Delver | dungeon runs | 1 | 20 | 75 | 200 | 500 |
| Vanquisher | dungeon bosses killed | 1 | 50 | 250 | 1,000 | 2,500 |
| Spelunker | dungeons and raids entered | 1 | 5 | 12 | 18 | 22 |
| Raider | raid runs | 1 | 10 | 40 | 100 | 250 |
| Conqueror | raid bosses killed | 1 | 25 | 100 | 300 | 800 |
| Deep Dweller | hours inside dungeons | 1 | 20 | 75 | 200 | 600 |
| Flawless | dungeon runs with a boss killed and no death | 1 | 10 | 40 | 100 | 300 |
| Familiar | runs of one dungeon | 2 | 8 | 20 | 50 | 120 |
| Soloist | dungeon runs alone | 1 | 5 | 20 | 50 | 150 |
| Full House | dungeon runs in a group of five | 1 | 20 | 75 | 200 | 500 |
| Explorer | zones entered | 5 | 20 | 40 | 55 | 65 |
| Globetrotter | zones with an hour or more of play | 2 | 10 | 20 | 30 | 40 |
| Local | hours in one zone | 2 | 15 | 40 | 100 | 300 |
| Wayfarer | world widths walked | 1 | 15 | 60 | 150 | 750 |
| Jumper | jumps | 100 | 5,000 | 20,000 | 50,000 | 250,000 |
| Swimmer | yards swum | 500 | 10,000 | 50,000 | 125,000 | 600,000 |
| Runner | yards run | 1,000 | 400,000 | 1,500,000 | 4,000,000 | 15,000,000 |
| Rider | yards ridden | 1,000 | 100,000 | 1,000,000 | 4,000,000 | 20,000,000 |
| Stroller | yards walked | 100 | 2,000 | 10,000 | 50,000 | 250,000 |
| Tracker | rare creatures seen | 1 | 10 | 30 | 60 | 100 |
| Scout | elite creatures seen | 5 | 75 | 250 | 500 | 900 |
| Witness | bosses seen | 1 | 5 | 15 | 30 | 50 |
| Naturalist | kinds of creature seen | 25 | 750 | 2,000 | 3,500 | 5,000 |
| Skullseer | creatures seen whose level the game hides | 1 | 5 | 20 | 50 | 100 |
| Looter | corpses looted | 10 | 1,500 | 6,000 | 15,000 | 75,000 |
| Scavenger | poor items looted | 5 | 250 | 1,000 | 3,000 | 12,000 |
| Lucky | uncommon items looted | 1 | 100 | 400 | 1,000 | 4,000 |
| Collector | rare items looted | 1 | 15 | 60 | 150 | 500 |
| Jackpot | epic items looted | 1 | 3 | 10 | 25 | 75 |
| Curator | kinds of item received | 25 | 600 | 1,500 | 2,500 | 4,000 |
| Unboxer | containers opened from the bags | 1 | 25 | 100 | 300 | 1,000 |
| Angler | fish caught | 10 | 250 | 1,500 | 5,000 | 15,000 |
| Fishmonger | kinds of catch | 3 | 15 | 30 | 45 | 60 |
| Wading | zones fished in | 1 | 5 | 10 | 20 | 30 |
| Gatherer | nodes gathered | 10 | 250 | 1,500 | 5,000 | 15,000 |
| Forager | zones gathered in | 1 | 5 | 10 | 20 | 30 |
| Artisan | ranks of the five professions one character can hold | 75 | 300 | 750 | 1,350 | 1,500 |
| Master | of those five, the professions at rank 300 | 1 | 2 | 3 | 4 | 5 |
| Practised | skill-ups | 10 | 300 | 1,000 | 1,800 | 2,500 |
| Crafter | items crafted | 5 | 500 | 2,500 | 10,000 | 25,000 |
| Repertoire | kinds of item crafted | 3 | 25 | 75 | 150 | 300 |
| Earner | gold earned (only when the owner shows the economy) | 1 | 100 | 1,000 | 5,000 | 25,000 |
| Spender | gold spent (only when the owner shows the economy) | 1 | 100 | 1,000 | 5,000 | 25,000 |
| Tycoon | gold carried at once (only when the owner shows the economy) | 1 | 50 | 500 | 2,000 | 10,000 |
| Windfall | gold earned in one session (only when the owner shows the economy) | 1 | 10 | 50 | 200 | 1,000 |
| Expressive | emotes used | 10 | 250 | 1,000 | 5,000 | 25,000 |
| Mime | kinds of emote used | 3 | 15 | 40 | 80 | 120 |
| Signature | uses of one emote | 5 | 100 | 500 | 2,000 | 10,000 |
| Indecisive | talent respecs | 1 | 3 | 10 | 25 | 60 |

The other 184 feats belong to a class, a talent tree or a role, and a character only ever sees the ones that apply
to it. Applicability is by class: the feats of the character's class, the feats of its class's talent trees and the
role feats of the roles its trees play. A Mage never sees a Warrior feat, and a feat that does not apply is not
stored at all. A session plays the tree of its login spec: the session's first talent read names its spec tab, the
tab with the most points (Druid Feral is both Tank and Melee). Class and tree casts count in every session of the
class, whichever spec that session played. The role feats count only the sessions whose tree plays that role, and
their hours, meters, runs and kills come from those sessions alone. Casts match spells by their English name in the
`names` table; `feats:spells` lists, per cast rule, the spell names that table does not hold, so a spell the server
renamed shows up. `feats:proof <tables>` checks every rule against the client's own spell tables: which spells the
client lets each class learn and cast, and the fastest the scarlet tier could be earned from them. [FEAT-PROOF.md](FEAT-PROOF.md)
is its output.

The tables on this page describe catalog version 1, 258 feats. Version 2 has 241: 22 feats are retired into others, five
are added (Streak, Trailblazer, Frequent Flyer, Companion, Fireside), four are renamed and 195 thresholds are lower. Its
one source is `Feat`, `FeatRows`, `FeatRules`, `FeatMeta` and `FeatRetired` in `app/Support`; `php artisan feats:export`
writes it as `resources/feats/feats.json`, the file the app and the addon generate their catalogs from.

| Feat | For | Counts | Uncommon | Rare | Epic | Legendary | Scarlet |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Battle Cry | Warrior | casts of Battle Shout | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Charger | Warrior | casts of Charge, Intercept | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Executioner | Warrior | casts of Execute | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Stance Dancer | Warrior | casts of Battle Stance, Defensive Stance, Berserker Stance | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Mortal Striker | Warrior, Arms | casts of Mortal Strike | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Overpowering | Warrior, Arms | casts of Overpower | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Bloodletter | Warrior, Arms | casts of Rend | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Weapon Master | Warrior, Arms | hours played with Arms as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Bloodthirsty | Warrior, Fury | casts of Bloodthirst | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Whirling | Warrior, Fury | casts of Whirlwind | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Seeing Red | Warrior, Fury | casts of Death Wish, Recklessness, Berserker Rage | 5 | 100 | 500 | 1,500 | 6,000 |
| Berserker | Warrior, Fury | hours played with Fury as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Sunderer | Warrior, Protection | casts of Sunder Armor, Devastate | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Vengeful | Warrior, Protection | casts of Revenge | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Blockade | Warrior, Protection | casts of Shield Block, Shield Wall, Shield Slam | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Shieldbearer | Warrior, Protection | hours played with Protection as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Judicator | Paladin | casts of Judgement* | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Benediction | Paladin | casts of Blessing of *, Greater Blessing of * | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Last Resort | Paladin | casts of Lay on Hands | 1 | 10 | 30 | 80 | 200 |
| Untouchable | Paladin | casts of Divine Shield, Divine Protection | 1 | 30 | 125 | 400 | 1,500 |
| Radiant | Paladin, Holy | casts of Holy Light | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Quickening | Paladin, Holy | casts of Flash of Light | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Purifier | Paladin, Holy | casts of Cleanse, Purify | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Lightbringer | Paladin, Holy | hours played with Holy as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Bastion | Paladin, Protection | casts of Holy Shield | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Lawbringer | Paladin, Protection | casts of Hammer of Justice | 5 | 100 | 500 | 1,500 | 6,000 |
| Consecrator | Paladin, Protection | casts of Consecration | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Templar | Paladin, Protection | hours played with Protection as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Sealbearer | Paladin, Retribution | casts of Seal of * | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Hammerfall | Paladin, Retribution | casts of Hammer of Wrath | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Zealot | Paladin, Retribution | casts of Repentance | 5 | 100 | 500 | 1,500 | 6,000 |
| Crusader | Paladin, Retribution | hours played with Retribution as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Playing Dead | Hunter | casts of Feign Death | 5 | 100 | 500 | 1,500 | 6,000 |
| Trapper | Hunter | casts of * Trap | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Marked Prey | Hunter | casts of Hunter's Mark | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Beast Tamer | Hunter | casts of Tame Beast | 1 | 10 | 40 | 120 | 400 |
| Unleashed | Hunter, Beast Mastery | casts of Bestial Wrath | 1 | 30 | 125 | 400 | 1,500 |
| Intimidating | Hunter, Beast Mastery | casts of Intimidation | 5 | 100 | 500 | 1,500 | 6,000 |
| Pet Mender | Hunter, Beast Mastery | casts of Mend Pet, Revive Pet, Feed Pet | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Pack Leader | Hunter, Beast Mastery | hours played with Beast Mastery as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Deadeye | Hunter, Marksmanship | casts of Aimed Shot | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Spreadshot | Hunter, Marksmanship | casts of Multi-Shot | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Arcane Archer | Hunter, Marksmanship | casts of Arcane Shot | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Sharpshooter | Hunter, Marksmanship | hours played with Marksmanship as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Close Quarters | Hunter, Survival | casts of Raptor Strike, Mongoose Bite | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Wing Clipper | Hunter, Survival | casts of Wing Clip | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Escapist | Hunter, Survival | casts of Disengage, Deterrence, Counterattack | 5 | 100 | 500 | 1,500 | 6,000 |
| Survivalist | Hunter, Survival | hours played with Survival as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Unseen | Rogue | casts of Stealth | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Pickpocket | Rogue | casts of Pick Pocket | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Locksmith | Rogue | casts of Pick Lock | 5 | 100 | 500 | 1,500 | 6,000 |
| Vanishing Act | Rogue | casts of Vanish | 1 | 30 | 125 | 400 | 1,500 |
| Eviscerator | Rogue, Assassination | casts of Eviscerate | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Bleeder | Rogue, Assassination | casts of Rupture, Garrote | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Cold Blooded | Rogue, Assassination | casts of Cold Blood | 1 | 30 | 125 | 400 | 1,500 |
| Assassin | Rogue, Assassination | hours played with Assassination as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Cutthroat | Rogue, Combat | casts of Sinister Strike | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Gouger | Rogue, Combat | casts of Gouge | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Blade Dancer | Rogue, Combat | casts of Blade Flurry, Adrenaline Rush, Evasion, Sprint | 5 | 100 | 500 | 1,500 | 6,000 |
| Swashbuckler | Rogue, Combat | hours played with Combat as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| First Strike | Rogue, Subtlety | casts of Ambush, Cheap Shot | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Sandman | Rogue, Subtlety | casts of Sap | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Bloodspiller | Rogue, Subtlety | casts of Backstab, Hemorrhage, Ghostly Strike | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Shadowstalker | Rogue, Subtlety | hours played with Subtlety as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Fortifier | Priest | casts of Power Word: Fortitude, Prayer of Fortitude | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Aegis | Priest | casts of Power Word: Shield | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Puppeteer | Priest | casts of Mind Control | 1 | 30 | 125 | 400 | 1,500 |
| Shrieker | Priest | casts of Psychic Scream | 5 | 100 | 500 | 1,500 | 6,000 |
| Inner Flame | Priest, Discipline | casts of Inner Fire | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Dispeller | Priest, Discipline | casts of Dispel Magic | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Infuser | Priest, Discipline | casts of Power Infusion, Inner Focus | 5 | 100 | 500 | 1,500 | 6,000 |
| Disciplinarian | Priest, Discipline | hours played with Discipline as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Mender | Priest, Holy | casts of Lesser Heal, Heal, Greater Heal, Flash Heal | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Renewer | Priest, Holy | casts of Renew | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Prayer Leader | Priest, Holy | casts of Prayer of Healing, Holy Nova | 10 | 400 | 2,000 | 6,000 | 25,000 |
| High Priest | Priest, Holy | hours played with Holy as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Mind Flayer | Priest, Shadow | casts of Mind Flay | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Pain Bringer | Priest, Shadow | casts of Shadow Word: Pain | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Mind Blaster | Priest, Shadow | casts of Mind Blast | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Voidspeaker | Priest, Shadow | hours played with Shadow as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Totemic | Shaman | casts of * Totem | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Pack Runner | Shaman | casts of Ghost Wolf | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Shock Therapy | Shaman | casts of Earth Shock, Flame Shock, Frost Shock | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Twice Born | Shaman | casts of Reincarnation | 1 | 5 | 15 | 40 | 100 |
| Bolt Thrower | Shaman, Elemental | casts of Lightning Bolt | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Chain Reaction | Shaman, Elemental | casts of Chain Lightning | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Purger | Shaman, Elemental | casts of Purge | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Stormcaller | Shaman, Elemental | hours played with Elemental as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Stormstriker | Shaman, Enhancement | casts of Stormstrike | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Weapon Imbuer | Shaman, Enhancement | casts of * Weapon | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Charged | Shaman, Enhancement | casts of Lightning Shield | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Spiritwalker | Shaman, Enhancement | hours played with Enhancement as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Wave Rider | Shaman, Restoration | casts of Healing Wave, Lesser Healing Wave | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Chain Healer | Shaman, Restoration | casts of Chain Heal | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Tide Turner | Shaman, Restoration | casts of Mana Tide Totem, Nature's Swiftness | 1 | 30 | 125 | 400 | 1,500 |
| Tidecaller | Shaman, Restoration | hours played with Restoration as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Sheep Herder | Mage | casts of Polymorph* | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Portal Master | Mage | casts of Portal: * | 1 | 30 | 125 | 400 | 1,500 |
| Quartermaster | Mage | casts of Conjure * | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Blinker | Mage | casts of Blink | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Missile Barrage | Mage, Arcane | casts of Arcane Missiles | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Detonator | Mage, Arcane | casts of Arcane Explosion | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Channeler | Mage, Arcane | casts of Evocation, Arcane Power, Presence of Mind | 5 | 100 | 500 | 1,500 | 6,000 |
| Arcanist | Mage, Arcane | hours played with Arcane as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Firestarter | Mage, Fire | casts of Fireball | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Pyromaniac | Mage, Fire | casts of Pyroblast | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Scorcher | Mage, Fire | casts of Scorch, Fire Blast | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Pyromancer | Mage, Fire | hours played with Fire as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Frostbinder | Mage, Frost | casts of Frostbolt | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Shatterer | Mage, Frost | casts of Frost Nova, Cone of Cold | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Iceborn | Mage, Frost | casts of Ice Block, Ice Barrier | 5 | 100 | 500 | 1,500 | 6,000 |
| Cryomancer | Mage, Frost | hours played with Frost as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Soul Harvester | Warlock | casts of Drain Soul | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Life Tapper | Warlock | casts of Life Tap | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Fearmonger | Warlock | casts of Fear, Howl of Terror, Death Coil | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Summoner | Warlock | casts of Ritual of Summoning | 1 | 30 | 125 | 400 | 1,500 |
| Corruptor | Warlock, Affliction | casts of Corruption | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Agonizer | Warlock, Affliction | casts of Bane of Agony | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Leech | Warlock, Affliction | casts of Drain Life, Siphon Life | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Hexweaver | Warlock, Affliction | hours played with Affliction as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Demon Caller | Warlock, Demonology | casts of Summon Imp, Summon Voidwalker, Summon Succubus, Summon Felhunter, Inferno, Ritual of Doom | 5 | 100 | 500 | 1,500 | 6,000 |
| Funneler | Warlock, Demonology | casts of Health Funnel | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Pactbinder | Warlock, Demonology | casts of Demonic Sacrifice, Fel Domination, Subjugate Demon, Soul Link | 5 | 100 | 500 | 1,500 | 6,000 |
| Demonologist | Warlock, Demonology | hours played with Demonology as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Bolt Slinger | Warlock, Destruction | casts of Shadow Bolt | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Immolator | Warlock, Destruction | casts of Immolate | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Searing | Warlock, Destruction | casts of Searing Pain | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Destroyer | Warlock, Destruction | hours played with Destruction as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Shapeshifter | Druid | casts of Bear Form, Dire Bear Form, Cat Form, Travel Form, Aquatic Form, Moonkin Form | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Wild Gift | Druid | casts of Mark of the Wild, Gift of the Wild | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Back From The Brink | Druid | casts of Rebirth | 1 | 10 | 30 | 80 | 200 |
| Entangler | Druid | casts of Entangling Roots, Hibernate | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Wrathbringer | Druid, Balance | casts of Wrath | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Starcaller | Druid, Balance | casts of Starfire | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Moonlit | Druid, Balance | casts of Moonfire | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Stargazer | Druid, Balance | hours played with Balance as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Mauler | Druid, Feral | casts of Maul, Swipe | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Shredder | Druid, Feral | casts of Claw, Shred, Rake | 50 | 2,500 | 12,000 | 40,000 | 200,000 |
| Savage | Druid, Feral | casts of Ferocious Bite, Rip | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Wildheart | Druid, Feral | hours played with Feral as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Greenthumb | Druid, Restoration | casts of Healing Touch, Regrowth | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Rejuvenator | Druid, Restoration | casts of Rejuvenation | 25 | 1,500 | 7,500 | 25,000 | 100,000 |
| Swiftmender | Druid, Restoration | casts of Swiftmend, Nature's Swiftness, Tranquility, Innervate | 5 | 100 | 500 | 1,500 | 6,000 |
| Grovekeeper | Druid, Restoration | hours played with Restoration as the main talent tree | 2 | 40 | 150 | 400 | 1,500 |
| Caretaker | Healer | hours played in sessions played as a healer | 2 | 40 | 150 | 400 | 1,500 |
| Lifegiver | Healer | healing the client's meter counted in sessions played as a healer | 2,500 | 500,000 | 5,000,000 | 25,000,000 | 150,000,000 |
| Miracle Worker | Healer | the most healing in one fight in sessions played as a healer | 500 | 8,000 | 30,000 | 75,000 | 150,000 |
| Field Medic | Healer | dungeon runs in sessions played as a healer | 1 | 15 | 50 | 150 | 400 |
| Chaplain | Healer | dungeon bosses killed in sessions played as a healer | 1 | 40 | 200 | 750 | 2,000 |
| Raid Medic | Healer | raid bosses killed in sessions played as a healer | 1 | 20 | 80 | 250 | 650 |
| Guardian Angel | Healer | dungeon runs with a boss kill and no death in sessions played as a healer | 1 | 8 | 30 | 80 | 250 |
| Resurrector | Healer | casts of Resurrection, Redemption, Ancestral Spirit, Rebirth, Revive in sessions played as a healer | 1 | 30 | 125 | 400 | 1,500 |
| Cleanser | Healer | casts of Cleanse, Purify, Dispel Magic, Cure Disease, Abolish Disease, Cure Poison, Abolish Poison, Remove Curse in sessions played as a healer | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Battle Medic | Healer | kills in sessions played as a healer | 50 | 1,500 | 6,000 | 20,000 | 100,000 |
| Stalwart | Tank | hours played in sessions played as a tank | 2 | 40 | 150 | 400 | 1,500 |
| Damage Sponge | Tank | damage taken the client's meter counted in sessions played as a tank | 5,000 | 750,000 | 7,500,000 | 40,000,000 | 200,000,000 |
| Unbreakable | Tank | the most damage taken in one fight in sessions played as a tank | 1,000 | 10,000 | 50,000 | 120,000 | 250,000 |
| Vanguard | Tank | dungeon runs in sessions played as a tank | 1 | 15 | 50 | 150 | 400 |
| Bulwark | Tank | dungeon bosses killed in sessions played as a tank | 1 | 40 | 200 | 750 | 2,000 |
| Juggernaut | Tank | raid bosses killed in sessions played as a tank | 1 | 20 | 80 | 250 | 650 |
| Immovable | Tank | dungeon runs with a boss kill and no death in sessions played as a tank | 1 | 8 | 30 | 80 | 250 |
| Provoker | Tank | casts of Taunt, Mocking Blow, Challenging Shout, Growl, Challenging Roar, Seal of Fury in sessions played as a tank | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Frontliner | Tank | kills in sessions played as a tank | 50 | 1,500 | 6,000 | 20,000 | 100,000 |
| First To Fall | Tank | deaths in sessions played as a tank | 1 | 8 | 30 | 80 | 300 |
| Brawler | Melee DPS | hours played in sessions played as melee DPS | 2 | 40 | 150 | 400 | 1,500 |
| Bruiser | Melee DPS | damage the client's meter counted in sessions played as melee DPS | 5,000 | 1,000,000 | 10,000,000 | 50,000,000 | 300,000,000 |
| Onslaught | Melee DPS | the most damage in one fight in sessions played as melee DPS | 1,000 | 10,000 | 50,000 | 120,000 | 250,000 |
| Skirmisher | Melee DPS | dungeon runs in sessions played as melee DPS | 1 | 15 | 50 | 150 | 400 |
| Headhunter | Melee DPS | dungeon bosses killed in sessions played as melee DPS | 1 | 40 | 200 | 750 | 2,000 |
| Warbringer | Melee DPS | raid bosses killed in sessions played as melee DPS | 1 | 20 | 80 | 250 | 650 |
| Untouched | Melee DPS | dungeon runs with a boss kill and no death in sessions played as melee DPS | 1 | 8 | 30 | 80 | 250 |
| Silencer | Melee DPS | casts of Kick, Pummel, Shield Bash, Earth Shock, Hammer of Justice, Rebuke, Repentance, Bash, Feral Charge in sessions played as melee DPS | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Cleaver | Melee DPS | kills in sessions played as melee DPS | 50 | 1,500 | 6,000 | 20,000 | 100,000 |
| Duelist | Melee DPS | players killed in sessions played as melee DPS | 1 | 20 | 80 | 400 | 2,000 |
| Longshot | Ranged DPS | hours played in sessions played as ranged DPS | 2 | 40 | 150 | 400 | 1,500 |
| Artillery | Ranged DPS | damage the client's meter counted in sessions played as ranged DPS | 5,000 | 1,000,000 | 10,000,000 | 50,000,000 | 300,000,000 |
| Barrage | Ranged DPS | the most damage in one fight in sessions played as ranged DPS | 1,000 | 10,000 | 50,000 | 120,000 | 250,000 |
| Backliner | Ranged DPS | dungeon runs in sessions played as ranged DPS | 1 | 15 | 50 | 150 | 400 |
| Spellslinger | Ranged DPS | dungeon bosses killed in sessions played as ranged DPS | 1 | 40 | 200 | 750 | 2,000 |
| Siegebreaker | Ranged DPS | raid bosses killed in sessions played as ranged DPS | 1 | 20 | 80 | 250 | 650 |
| Out Of Reach | Ranged DPS | dungeon runs with a boss kill and no death in sessions played as ranged DPS | 1 | 8 | 30 | 80 | 250 |
| Warden | Ranged DPS | casts of Polymorph*, Frost Nova, Fear, Howl of Terror, Banish, Freezing Trap, Scare Beast, Scatter Shot, Hibernate, Entangling Roots, Shackle Undead, Mind Control, Psychic Scream, Frost Shock, Earthbind Totem in sessions played as ranged DPS | 10 | 400 | 2,000 | 6,000 | 25,000 |
| Sniper | Ranged DPS | kills in sessions played as ranged DPS | 50 | 1,500 | 6,000 | 20,000 | 100,000 |
| Bombardier | Ranged DPS | players killed in sessions played as ranged DPS | 1 | 20 | 80 | 400 | 2,000 |

The feats and their thresholds are one table in code: `App\Support\Feat` names them, `FeatRows` holds their cards
and `FeatRules` holds the rule of every class, tree and role feat. The counts are stored in
`character_feats` (one row per character and feat, the `value` and when it was counted): `RefreshCharacterFeats`
runs after every decode of the character and `feats:refresh` queues it for one character or for every
character with a session, as a daily safety net. `CountFeats` and its counters under
`App\Actions\Feats\Counts` read the base tables only, `sessions` and the fact tables, never a continuous
aggregate, so a count never lags the decode that triggered it. The tier is not stored: it is read from the
value with `Feat::tier()`, so a threshold change needs no recount. Values that are hours, gold or days are
rounded down before they are stored, and Wayfarer down to one decimal, so a value never shows a tier it has
not reached. The emote feats leave out `Emote::READ`, as the emote rankings do. The character page and the API read the stored rows. `CountHolders` counts, for every feat and tier,
the characters whose stored value reaches it (one query, cached 15 minutes), and `ShowCharacterFeats` orders by it.

**Feat events, shares and score.** `RecordFeatTiers` wraps the count in `RefreshCharacterFeats`: it reads the tier each stored feat holds, runs `StoreCharacterFeats`, reads the tiers again, writes one `feat_events` row for each feat that now holds a higher tier (`tier`, `from_tier`, the `session_start` of the newest session decoded since the previous count, null when none was, and `at`), and sets `characters.feat_score`, the tiers held over the general feats that are not gold feats (`Feat::scores()`, 68 feats, 340 at most). Only the refresh calls it, so the catalog migration, which stores counts through `StoreCharacterFeats` alone, writes no event, and a threshold change writes none because both reads use the thresholds of the day. A character's score fills when it is next counted: after a decode or at the daily `feats:refresh`. `feats:shares` (daily, 04:50) rewrites `feat_shares`: for each feat and tier, `holders` of the `of` characters with a stored count of the feat and at least 20 recorded hours (`--hours` changes it) that hold the tier or higher, and `share` as a percent to two places, then deletes the `feat_events` older than `scarlet.feats.event_days` (90) days; `feat_events_at_index` serves that delete and the hub's week. The board `feat-score` lists public characters with a score above 0, highest first.

**Feat pages.** `/feats` (`FeatsController`, `ShowFeatsHub`, `FeatsPage`) shows the catalog to a visitor: every feat at tier 0 with the share holding Copper, a family chip row, a name search and a sticky panel with the tier ladder (`FeatLadder`, `x-sc.ladder`) of the feat in `?feat=`. A signed-in owner with a counted character gets `?scope=compare` (default: the character's feats with the share at the tier held, three feats closest to the next tier, the ring, tier tiles and feat score), `mine` (the same without shares) or `everyone`; `?as=` picks another of their characters. Only `everyone` and the visitor view are indexed. `/feats/{key}` (`FeatController`, `ShowFeatPage`) is the public page of one feat: the ladder with shares, the top 20 characters, the last 10 tiers reached and the collection it belongs to; it takes the viewer's count from the same character choice. `/design/feats` draws the hub from `FeatsDemo` over the real catalog. Both pages are in the sitemap and in site search (`SitePages`). Shares hide below 20 characters, as on the public API.

### Class pages

A character has a page for its class, `/c/{name}/{class}` (owner, 2026-11-22: "go deeper into class fantasy so we
have metrics/charts/visuals for specific classes and talents", "fun and exciting and for all classes and talents").
It shows what only that class does: a warlock's soul shards, Life Tap and demons, a shaman's totems, a druid's forms.
The design is approved: the comp is `docs/comps/class.html` (the Warlock) and the Scarlet app gets the same
view. Status: all nine pages are built, one for each class. Built: the art (the nine heads, `warrior` to `druid` in
`resources/js/scene/scenes/` and in the `SCENES` table of `tools/scene-art`, with `AppSupportScene` and
`PlayerClass::scene()` naming them, and `/design/scenes/{class}` showing each over invented numbers, and the spell icons,
Spell icons), the view layer, the route, the reads, the comparison and the nine pages (below). Every class has a builder,
and a character has its page once its sessions counted a cast.

**What is built (the view layer).** `App\Support\ClassPage\ClassPage` is the typed page object every class fills: the
character line, the links, the callouts, the six figures, rows of modules (each a list of blocks), the talent modules,
the party rows, the comparison and the feats. A block is a `Flow`, `Link`, `Mirror`, `Stack`, `Bag`, `Rank`, `Pair`,
`Split`, `Titled` or `Columns`; each renders through `resources/views/components/class/<name>.blade.php`, and
`<x-class.page>` lays out the skeleton. The geometry of the flow, link and mirror charts is in `App\View\ClassPage`
(`FlowLayout`, `LinkLayout`, `MirrorLayout`) and is drawn on the server with no JavaScript. `ClassIcons::of` collects
every `Icon` on a page so the page resolves them once, items through `ItemIcons` and spells through `SpellIcons`. The
class colour is `data-class` plus `--class`. The rules are in
`resources/css/class.css`, scoped under `.cls-page` and `.cls-band`, loaded only by a page that asks for it, so no other
page changes. `/design/class`, `/design/class-rogue` and `/design/class-shaman` render the Warlock, Rogue and Shaman
pages from invented numbers (`App\View\Design\ClassPages`); the band (`<x-class.band>`) sits on `/c/{name}`. The head's
scene and callouts come from the art that the nine heads provide.

**What is built (the route, the reads and the Warlock).** `GET /c/{name}/{class}` is `CharacterClassController`, which
asks `App\Actions\Public\ClassPage\CharacterClassPage` the way the battlegrounds page asks its Action: unknown or private
to the viewer, a slug that is not the character's own class, or a class with no page is a 404. A character has a class
page when its class has a builder and its sessions counted a cast (`HasClassPage`: a counted `spell_casts` row with `casts`
above 0, since a channel or an interrupted cast alone writes a row with none). The route asks that rule once per
request; the band and the link on `/c/{name}` come from the stored band (below), which exists only where the rule held,
so a link never leads to a 404. The route validates only what it reads (`CharacterClassRequest`).

**A withheld group is not a zero.** A figure or module whose rows the character does not share is left out, not drawn as
0: no pet rows (the `combat` group removed) means no demon figures, no `item_flows` rows means no soul shard figures, and
a share whose whole is 0 (a damage share when no damage was counted) is not drawn. A figure the rows cannot answer has no
stored standing either.

- **Reads.** `App\Support\ClassRows\ClassRows` is the one typed reader over the six class tables (docs/ROWS.md, "The class
  tables"): one aggregate query for each table over its counted rows, plus the spell names, the descriptions the `SD` lines
  filled, the kills a party member got, the played time by level and the levels seen. It memoizes, so a builder asks for
  anything as often as it likes. A builder holds no SQL. A read takes only what it is asked for: `states(StateKind ...)`
  and `items('Soul Shard', '*Healthstone')` (names, `*` as a wildcard) read those kinds and names, a call with no argument
  reads everything, and a read that covers a later one answers it. Every sum is capped at 2^52 in SQL and the level axis at
  60, so a stored number cannot grow a page; the value objects cap what they draw (a bag 32 slots, a stack 60 columns and
  12 series, a rank 20 rows, a flow 8 and 12 ribbons, a link 10 a side). `holds(ClassTable)` says whether a table has a
  counted row for the character, which is how a builder tells a group that was withheld from one that counted nothing.
  `Tallies::count($key, $a, $b)` matches any value for a `null` list and nothing for an empty one.
- **Items.** The rule for soul shards and every other flow is in `ItemFlow`: "made" is direction In at place `o` only
  (`made()`), what a spell spent is direction Out at `o` (`spent()`), and "in the bags now" is the sum of every change
  (`held()`). A bank withdrawal or a loot pickup is in the bags but never made. "Other spells" is what `o` spent on a spell
  the chart does not name.
- **Builders.** `App\Contracts\ClassBuilder::handle(ClassRows, ClassFacts): ClassParts` returns what only the class knows:
  the head icon, the callouts, the six figures, the one to five of the band (a figure the rows cannot answer is not in it),
  the sheet, the talent modules, the party rows and the figures the page is compared on (each only when it can be worked
  out). `ClassFacts` carries the character, its latest build, the talents of that build
  that have a module (`TalentModules`, at most three) and the stored peers. `ClassBuilders` maps each `PlayerClass` to its
  builder; a class missing there has no page. The page adds the character line, the links, the comparison and the feats.
- **Warlock.** `WarlockBuilder` draws its sheet from `App\Support\ClassPage\Warlock\`: `Spells` (the spell sets), `Shards`
  (the flow of soul shards and the bag), `Taps` (Life Tap by level and the health traded), `Demons` (the stack by level,
  the callouts and the ranks), `Casting` (curses and banes, damage by spell, what finished the kill), `Talents`
  (Nightfall, Shadowburn, Siphon Life), `Party` (stones, summons, fear and control) and `Standings`.
- **Comparison.** `class_standings` holds one row for each character and figure (class, level at the count, ruleset,
  value), and `class_bands` one row for each character (below). `RefreshCharacterFeats` queues `RefreshClassStandings` for
  a character whose class has a builder, so a feat recount (after every decode and daily) rewrites them. The job runs on
  the backfill queue, in one transaction that locks the character's row first, as a decode and `RemoveGroup` do, and
  reads the character's rows inside it. A figure the rows cannot answer has no row. The time spent drinking is stored for
  every character of every class that has a builder (`Drinking::figure`), since the "Every class" comparison reads the
  other classes' rows. `ClassPeers` reads the other public characters in the bracket with one grouped query for every
  figure of a page view. The page draws "More than N% of warlocks" (the share of the others strictly below the
  character's stored value, rounded down, at most 99) only when the bracket holds 20 characters, the character included,
  and the character has a stored value for the figure; under that it draws nothing, and the Life Tap module's drinking
  comparison goes with it. Its "Every class" row needs 20 characters of other classes that hold the figure.
- **Stored band.** `class_bands(character_id, class, icon, figures, counted_at)` holds the figures of `/c/{name}`'s band,
  written by `StoreClassBand` with the standings and deleted with them. `/c/{name}` reads that one row
  (`CharacterClassBand`, `StoredBand::restore`) and builds nothing from the class tables; a character with no row has no
  band and no link to a class page. `RemoveGroup` deletes the characters' standings and bands in its transaction
  (`ForgetClassStandings`) and queues the job after it commits, so no figure drawn from the removed rows survives;
  `RemoveEverything` removes them with the characters (cascade). Bands of characters that already have a page appear at
  their next decode or the daily `feats:refresh`.
- **Navigation.** `CharacterLinks` builds the line (Character, the class's name, Battlegrounds) for `/c/{name}`, the class
  page and `/c/{name}/battlegrounds`; `CharacterClassBand` gives `/c/{name}` its band of up to five, first under the line of pages. A
  caller that knows whether the class page exists passes the answer (`$hasClassPage`). The
  sitemap does not list battlegrounds pages, so it does not list class pages either.
- **Charts of a short range.** A mirror or a stack of twelve levels or fewer names every level on its axis; longer ones
  name the first and each ten.
- **Where a by-level chart starts.** A chart starts at the first level that has a counted row of what it reads, and a
  share of played time counts only the time from that level: `ClassRows::levels()`, `playedByLevel()` and `playedMs()`
  take the tables or state kinds the chart reads (a demon chart reads the pet spans, a Life Tap chart the casts). The
  levels played before the rows existed are not drawn as "No demon out" or "No form"; a fight with no pet still is.
- **Fixture.** `Shard-Keeper` (`e2e/warlock-lines.mjs`) is a warlock of the first e2e install with six hours over levels 50
  to 52, written so every module has rows. `e2e/warlock-expected.mjs` holds the figures worked out from its lines before
  the page was read, and `e2e/checks/class-page.mjs` reads the page against them.

**Where the Warlock page differs from the comp.** Built by `WarlockBuilder` and the classes in
`App\Support\ClassPage\Warlock` (above). The rows the decoder writes cannot answer some of the comp's modules,
so the page leaves them out or says what the rows can. Soul shards: the pair "most held at once, typical pull, pulls with
none" is replaced by "In the bags now", since no row holds the bag over time. Nightfall: "Seconds to use one" is replaced
by "Shadow Bolts under it". Shadowburn: "Shards lost to it" is replaced by "Shards spent", and the kill cell reads "Killed
within 3 seconds". Siphon Life: "Fights with it" is replaced by its shares of the healing and damage meters, which list
only a fight's top five spells and say so. Summons: "At a dungeon door", the places the summons went and "Most in a day"
are replaced by "Interrupted". "Deaths undone by your own" reads "Deaths undone by a soulstone". The head has no link to
a build page. A killing blow with no cast of yours in the 3 seconds before it is labelled "No cast in the 3 seconds
before", with the note "a wand, a melee swing, a pet or a damage-over-time spell": the rows cannot tell which.

**Where the Warrior page differs from the comp.** Built by `WarriorBuilder`: a head of a target dummy, a weapon rack and
an armour stand with a callout each (the attack cast most, the weapon type held longest in the main hand, the shield);
six figures (Charges with Intercept, Executes, Sunder Armors, Battle Shouts, Taunts, Deaths); damage dealt and taken a
fight by level; the stance held, as a share of fight time and by level; how fights open; attacks; Execute; shouts;
weapons in the main hand; damage by spell; a module for each of Mortal Strike, Sweeping Strikes, Enrage, Death Wish,
Flurry, Last Stand and Shield Slam that the build holds (at most three, in the build's order); and what the warrior
does for the party. The comp's modules the rows cannot answer are replaced or left out. Execute: "within a second" of
a cast reads "within 3 seconds", which is what the `kill_blow` tally counts. Charge and the other casts: "in dungeons"
is dropped, since `spell_casts` has no place, and Holding the pull says casts are counted in every place. Stances:
"Most in one fight" and "Fights with it" are replaced by "Changed in a fight" and the share of fight time. Mortal Strike
and Shield Slam: "Fights with it" is replaced by "Killed within 3 seconds". Sweeping Strikes, Enrage, Flurry and Death
Wish: "Attacks under it" comes from the `cast_under` tally. Interrupts: "Interrupts landed" is the client's meter, which
counts every interrupt of yours, so "Landed of casts" can pass the casts of Pummel and Shield Bash and is capped at
100%. Battle Shout: no figure counts the hours a party stood next to the warrior, so the rate is casts a played hour
and the share of fight time the buff was up. Weapons: the time before the first gear change of a session is not
known, so the module says it counts from there. The fixture is Iron-Vanguard (`e2e/warrior-lines.mjs`, three clusters
of fights at levels 50, 51 and 52); `e2e/warrior-expected.mjs` works its figures out from the lines with
`e2e/lines-facts.mjs` and `e2e/checks/class-page-warrior.mjs` reads the page against them. The fixture holds three
talents, so the Death Wish, Flurry, Last Stand and Shield Slam modules were run against its rows with those talents
held and not stored as a page check. The comparison with other warriors waits for 20 of them, as for the Warlock.

**Where the Paladin page differs from the comp.** Built by `PaladinBuilder`: a head of the warhorse, a lectern and a
shield rack with a callout each (the mount's hours and summons, the blessing cast most, the bubbles and how many of
them had a Hearthstone cast inside); six figures (Judgements, Blessings cast, Lay on Hands, Divine Shields, Hammers of
Justice, Players raised); the chart from the seal to the judgement (a link of the seal put up to its fate, from
`seal_fate`, with the fates "ended another way" and "still up when the fight ended" beside the comp's three); the aura
held, by level, over the time played; blessings; spells for the undead; the bubble; Lay on Hands; heals; control; a
module for each of Seal of Command, Repentance, Consecration, Divine Favor, Holy Shock, Holy Shield and Blessing of
Kings that the build holds; and blessings, saves and cleansing for the party. What the rows cannot answer is replaced
or left out. "Seconds from seal to judgement" is an average to the end of the seal, not a median, since the tally keeps
a sum. "Against the undead and the rest" is "Spells for the undead": a kill is not stored with the creature type, so the
share of undead kills is left out and the note says so. Repentance, Consecration and Divine Favor: "in dungeons" and
"cut short" are replaced by "Used in a fight" and a rate. Blessings in a group: no row holds group time, so the rate is
over the time played, and "Lay on Hands in the open" is left out of Saves. Hearthstones inside a bubble come from
`cast_under` and deaths after a bubble from `death_after_aura`, both counting only the shield and protection that
the character cast. The comp's split of the Symbols of Kings between the greater blessings is "Symbols of Kings used":
the rows hold the symbols that left the bags and not who was blessed, and a note says so. The fixture is Oath-Bearer (`e2e/paladin-lines.mjs`); `e2e/paladin-expected.mjs` works its figures
out from the lines, including the fate of each seal by the rules of docs/ROWS.md, and `e2e/checks/class-page-paladin.mjs`
reads the page against them. The Warrior, Paladin and Hunter checks share `e2e/checks/class-page-kit.mjs`.

**Where the Hunter page differs from the comp.** Built by `HunterBuilder`: a head of the pets (a cat, a wolf, a boar and
an owl, each with a callout of its name, family, hours out and share of pet time); six figures (Hours with a pet out,
Tame Beast casts, Shots fired, Hours of Auto Shot, Traps set, Feign Deaths); the chart from where the ammo came to where
it went (bought, crafted, looted, mailed or traded in, on one side; fired by ammo, sold or destroyed, and held, on the
other); the quiver; the pet out, by level; pets; the aspect up, by level; shots; traps; Feign Death; tracking; a module
for each of Bestial Wrath, Intimidation, Aimed Shot, Scatter Shot, Deterrence and Counterattack that the build holds; and
auras, Freezing Trap, Tranquilizing Shot and Mend Pet for the party. What the rows cannot answer is replaced or left
out. "Beasts tamed" is Tame Beast casts, since no row says a taming worked. The comp's gold spent on ammo and its fights
that ran out of ammo are replaced by shots a fight and ammo bought, because no row prices an item or says a fight began
without ammo. The quiver is a bag of stacks of 200 counted from the changes the addon saw, since `BC` does not say which
bag is a quiver. A pet of any other family than the four with a model is "Another pet" in the level chart and keeps its
name in the list. Tracking lists the `MP` types that are spells, named by spell id; the minimap's own filters, such as an innkeeper or a
flight master, carry no spell and are left out. Auto Shot is found by the
name of the spell id the `r` rows carry, as they hold no name. "Auras for the group" and the traps are hours up and
casts: no row holds group time, so "in dungeons" is left out. Bestial Wrath and Intimidation read casts, the share
used in a fight and casts a fight, in place of the boss fights, since no row holds an encounter; Aimed Shot reads its
casts, its share of the shots and the kills within 3 seconds of one, in place of the fights it opened and the casts a
resist cut short, since no row says why a cast failed. Shots fired are the ammo item changes that Auto Shot
caused, read as for the item flows of docs/ROWS.md. Scatter Shot, Deterrence and Counterattack carry the "Used in a
fight" pair and a rate or deaths within 10 seconds; the fixture holds none of the three, so they were checked once
against synthetic talents and are not a page check. The fixture is Pack-Warden (`e2e/hunter-lines.mjs`), whose pets,
ammo and aspects are scripted per fight; `e2e/hunter-expected.mjs` works its figures out from the lines and
`e2e/checks/class-page-hunter.mjs` reads the page against them. The comparison with other hunters waits for 20 of them.

**Where the Rogue page differs from the comp.** Built by `RogueBuilder` and the classes in
`App\Support\ClassPage\Rogue`. The rows hold no money or items from a pocket, no dungeon split and no kills by
fight, so Pick Pocket reads "A played hour" and "Most in a row" where the comp has "Gold lifted", "Items taken" and
"What came out most". Locks read "Lockboxes opened" and "A played hour" instead of "Lockpicking skill". The poisons
are items, so each row carries the item's name and icon, and the counts of the ranks of one poison are added.
Blade Flurry and Adrenaline Rush read "Time up" and "Casts under it" instead of kills by fight and boss fights; Riposte
reads "Cast in a fight" and "Most in a row"; Sap reads "Fights opened with one" and "Of all fights" instead of
dungeons; Scouting is a rank of Distract, Detect Traps and Disarm Trap instead of hours in stealth inside dungeons.
"Kicks on bosses" is left out, since the rows do not split casts by encounter. The other talents with a module are Cold
Blood (casts, time up, casts under it), Ghostly Strike (casts, share in a fight, most in a row), Premeditation (casts,
casts from stealth) and Remorseless Attacks. The decoder does not watch the Remorseless proc for the casts that spend
it, so that module reads "Times it came up" and "Time up" and nothing about what spent it. The six figures kept for the
comparison are the share of fights opened from stealth, the share of played time in stealth, pockets and locks a played
hour, the share of Kicks that landed and the share of fights with a Vanish.

**Where the Priest page differs from the comp.** Built by `PriestBuilder` and the classes in
`App\Support\ClassPage\Priest`. The healing, damage and absorbs come from the client's meters after each fight, so a
fight's figures are the client's own, and the by-spell rank lists only the top five spells of a fight and says so.
Players raised are the casts of Resurrection: the rows hold no zone for a cast, so "Raised from the dead" reads "Players
raised", "A played hour" and "Most in a row" where the comp has a rank by dungeon, and the head's altar callout drops "1
in 3 dungeon runs". The comparison reads "Players raised a played hour" for the same reason. Overhealing and who was
healed are not recorded, so the page shows neither. Control shows casts only: the channel time of Mind Control is not
read. The wand module shows hours and the share of fight time, and the comparison puts it beside other priests. Inner
Focus reads "Casts", "Time up" and "Casts under it" instead of the heal that followed it. Spirit of Redemption reads
"Times it came up", "Time up" and "Heals cast as one". Lightwell, Power Infusion and Vampiric Embrace read casts, the
share cast in a fight and the most in a row, and Shadowform reads casts, time up and casts under it. The six figures kept
for the comparison are healing a fight, shields a fight, players raised a played hour, the share of played time in
Shadowform, the share of fight time with the wand firing and deaths a played hour.

**Where the Shaman page differs from the comp.** Built by `ShamanBuilder` and the classes in
`App\Support\ClassPage\Shaman`. A totem's time is the time it stood, cut at the next totem of its slot and at its
duration, so the head's hours and each element's "Stood" are never more than the totems could have run. What a totem did
for the party or against the enemy is not recorded, so the page shows drops, hours and how each ended, and nothing about
what a totem gave. "Totems for the group" ranks the hours the group totems stood, not the hours the character was
grouped. The fight tally holds how many of the four elements had a totem down, not how many totems were dropped, so
"Totems in a fight" reads "Fights with all four down", "Median elements down a fight" and "Fights with a totem down"
where the comp has the median totems dropped and the most dropped in one fight. The comparison reads Astral Recalls a
played hour where the comp compares the count, and the share of deaths walked off where the comp compares Reincarnations
a hundred deaths. Stormstrike reads "Casts", "Cast in a fight" and "Most in a row" where the comp has the
share of the character's damage; Elemental Focus reads "Times it came up", "Spent on a spell" and "Used"; Flurry reads
"Times it came up", "Time up" and "Casts under it" where the comp has the share of fights with it. Lightning Mastery and
Nature's Swiftness read casts, time up and casts under it, and Mana Tide Totem reads casts, the share cast in a fight and
the most in a row. The six figures kept for the comparison are totems dropped a fight, the share of fights with all four
elements down, shocks a fight, the share of played time as a Ghost Wolf, the share of deaths walked off with
Reincarnation and Astral Recalls a played hour.

**Where the Mage page differs from the comp.** Built by `MageBuilder` and the classes in `App\Support\ClassPage\Mage`
(`Spells`, `Conjuring`, `Schools`, `Portals`, `Casting`, `Control`, `Party`, `Talents`, `Standings`); it reads the spells a
meter listed by level through `MeterSpellLevels`. Its fixture is `Frost-Weaver` (`e2e/mage-lines.mjs`, worked out in
`e2e/mage-expected.mjs`), a mage of the stranger install, so the first install's character counts do not move. The rows
cannot answer some of the comp's modules, so the page says what they can. Conjured water and food: the site never receives
the bag contents, so "in the bags now" is not known, and what is left in the bags and what was gone at logout cannot be
told apart; they are one row, "In the bags or gone at logout" (conjured less everything that left), and a note says so.
The bag chart is left out for the same reason, and "Stacks conjured a played hour" reads "Conjured a played hour". Water
and food handed out leaves out "Most handed out in a day" and the trades, since no row holds a day or who took an item,
and a note says so. Arcane Intellect reads "Casts a played hour" where the comp has casts a group hour, since no row holds
group time. Damage by school by level counts the Frost, Fire and Arcane spells the damage meter listed, which holds the
five largest spells of a fight, and a note says so. Polymorph reads casts, the share cast in a fight and "Interrupted",
without "Polymorphs in dungeons"; Counterspell says in a note how many interrupts the client's meter landed. "Curses lifted
and sheep kept" is "Curses lifted", the Remove Curse casts and the client's dispel meter, since no row says how long a
sheep held. The talent modules are Ice Barrier, Cold Snap, Ice Block, Presence of Mind, Arcane Power, Pyroblast and
Combustion, in that order, and the page shows the first three the build holds. "Fights with it" reads "In a fight"; Ice
Barrier adds the damage absorbed, which counts the fights where the meter listed it, and a note says so; Cold Snap reads
casts, the share in a fight and the hours between casts, without "Near a freeze", since no row says what a Cold Snap
followed; Ice Block reads casts, in a fight and deaths within 10 seconds of one ending. The comparison covers water
conjured, water handed out, portals opened, kills in the biggest pull, time spent drinking and Blinks, each as a rate a
played hour or a share, and waits for 20 mages.

**Where the Druid page differs from the comp.** Built by `DruidBuilder` and the classes in `App\Support\ClassPage\Druid`
(`Spells`, `Forms`, `Casting`, `Talents`, `Party`, `Standings`). A form is the aura of `state_times` kind `a` under its client name (Bear Form and Dire Bear Form
are one), and the form chart reads the `shift_form` tally, which counts gains only: the left side has "No form", the
right side has none. A shift back into the form just left inside 2 seconds is the tally's `a` equal to `b`. Its fixture is
`Moon-Walker` (`e2e/druid-lines.mjs`, figures in `e2e/druid-expected.mjs`), a druid of the stranger install. The rows
cannot answer some of the comp's modules, so the page says what they can. "What each form did" lists the spells that need
a form (Maul, Claw) and the caster's spells, by casts instead of a share, since no row holds the form worn at a cast, and
a note says so. Left out, since no row says where or in which fight a cast fell: Rebirths by dungeon, Innervates in a
dungeon run and in boss fights, most shifts in one fight, forms worn in one fight, and "The role played in dungeons",
which "The form worn in fights" replaces (the form's share of fight time, over every fight). Rebirth and Innervate show
casts, the share cast in a fight and Rebirth's interrupts or the hours between Innervates; who a spell was cast on is not
recorded. Prowl shows the hours prowling, the casts of Prowl and the spells cast while it was on (`cast_under`), in
place of the openers and fights opened. Leader of the Pack shows the hours it was up, its share of the time in Bear or
Cat Form and the times it went on, since the group is not recorded. Healing by spell reads the healing meter and says it
lists five spells a fight. The talent modules are Feral Charge (Bear), Omen of Clarity, Leader of the Pack, Nature's
Grasp, Moonkin Form, Nature's Swiftness and Swiftmend, the first three the build holds shown first. Omen of Clarity is a
Balance talent in this client, and its procs are the Clearcasting auras. The comparison covers shapeshifts a fight, the
time in a form of played time, Travel Form of travel, the shifts back into the form just left, Rebirths and Innervates in
ten played hours, and the fight time in Bear or Cat Form, and waits for 20 druids.

**Where it lives.** `/c/{name}/{class}` with the class's slug (`warrior`, `paladin`, `hunter`, `rogue`, `priest`,
`shaman`, `mage`, `warlock`, `druid`); any other slug, and a class the character is not, is 404. Visible exactly when
the character's page is. `/c/{name}`, the class page and `/c/{name}/battlegrounds` share one line of navigation under
the head (Character, the class's name, Battlegrounds), each shown only when it has something to show. `/c/{name}`
carries a band of up to five of the class's figures first under the line of pages, linking to the page. There is no public page for
"all warlocks": the class page is a character's, and the one place other characters appear is the comparison below.

**The skeleton, the same for every class.**

1. A head built like a profession page's (Profession scenes): the game's own models for what the class is known by,
   in the `ground` setting, with a callout on each model carrying the character's own number for it. A callout
   stands on its model and takes the side and the pole length at which its text touches no model, no other callout and
   no edge of the scene, at 1280 and at 390 wide (`resources/js/scene/callouts.js`, from the models' screen rectangles
   that `mount.js` projects); where a scene leaves no such place, the callout with the least overlap wins, and the nine
   class scenes' anchors are placed so that one exists. The models stand still: the scene module draws no skeleton animation. A creature needs its skin, so `tools/scene-art` reads a
   creature's display row and puts its texture variations in the model's slots 11 to 13 before it writes the art.
   **Grounded callouts.** On the character page's own scene (not `/c/{name}/{class}`), `GroundedCallouts` fills a prop slot the class's builder leaves unused with a fact from the character's own data, by the registry `GroundedFact`: the spell cast most (`spell_casts`, as `Casts`) on the mage's `books`; the highest feat crest (the highest tier, the first in catalog order on a tie; plausible characters only) on the paladin's `banner`; the signature profession (the highest skill rank of the twelve professions with a page, `skill_ups`) on the warrior's `brazier`. A fact whose data is missing leaves its callout out, and a key a builder already placed is never placed twice. The hunter's and warlock's pet family is already a builder callout (hours out in `state_times`), and no other class has a free anchored prop, so those classes show no grounded callout; the scenes, props and anchors are unchanged. The callouts are drawn only on `/c/{name}`; the shared `.callouts` markup is unchanged for `/professions/{slug}`.
2. The name line (the class with its icon, the character, level, talent build with points by tree, hours played),
   the navigation line and the credit line.
3. Six figures with the game's icons.
4. The sheet. The first row is the class's own chart, the one no other class has. Below it, rows for what the class
   spends its time on: by level where the answer changes as the character grows, as a rank where it is a list.
5. **From the talents.** One module for each talent the build has that changes how the class plays, up to three,
   tagged with the points spent (`2 of 2`). A module is shown only while the latest build has the talent, so a
   respec changes this section and nothing else.
6. **For the party.** What the class does for other players: stones and summons, water and portals, blessings,
   totems, resurrections.
7. **Against other characters of the class.** Six of the page's figures as a place among characters of the same
   class in the level bracket, drawn on `.rules`. Hidden for a bracket under the character threshold.
8. **Class feats.** The feats the catalog already holds for the character: the four of its class and the four of
   the talent tree its latest build has most points in, read from the stored rows as the feat wall reads them. The
   page adds no feat of its own, and the other trees' feats and the role feats stay on the wall.

**Colour.** The class colour (`data-class`, `--class`) carries the class's own resource and its charts' first series.
Scarlet stays what it is everywhere else: recorded totals, the character against others, tiers. Grey is what was
lost or wasted (a shard destroyed, a seal that ran out), white what is still held. Every game icon is the client's
own and never committed. Item icons are the ones the profession pages use (Item icons); spell icons are stored the
same way, once per icon file with a map from spell id to file, under `spells/` on the `maps` disk. A row whose icon
is missing shows an empty square, and a row the game has no icon for (deaths, "every other spell") shows no
square. A rogue's poisons are items, so their rows carry the item's name and icon.

**Charts the page adds.** A *flow*: what was made on the left, one pool in the middle with the total, what it went to
on the right, each ribbon as wide as its count (soul shards, ammo, conjured water). A *link*: the same without the
pool, pairs from a left list to a right list (opener to finisher, the form left to the form entered, a seal to what
became of it). A *mirror*: two series by level from one axis, one up and one down (health for mana, healing against
damage). A *stack*: shares of time by level (the demon out, the stance, the form, the aura). A *bag*: the bag's slots
with the item in the ones that hold it. The rest are the site's `rank`, `pair`, `tally`, `rules` and feat crests.

**The nine pages.** Spell and item names are the client's own for build 1.60.1.71139, which differ from the old
game's in places (`Bane of Agony`, `Subjugate Demon`); a page prints the name the client gives for the id.

| Class | Head | Six figures | First chart | Rows below it |
| --- | --- | --- | --- | --- |
| Warlock | The Imp, Voidwalker, Succubus and Felhunter on a ritual circle. A callout on each demon: its name, the hours it was out and its share of the time a demon was out | Soul shards made, Life Taps, hours with a demon out, healthstones made, soulstones made, players summoned | Flow: where soul shards came from (Drain Soul, Shadowburn) and what they bought (a demon summoned, Shadowburn, Soul Fire, healthstones, soulstones, Ritual of Summoning, other spells, destroyed to make room, in the bags now), beside the bag with its shards | Mirror: health traded for mana by level, beside Life Tap (taps in combat, most in a row, deaths within 5 seconds of a tap, time spent drinking against other classes). Stack: the demon that was out by level, beside the demons by hours with their names. Curses and banes cast. Damage by spell. What finished the kill |
| Warrior | A training yard: a target dummy, a weapon rack and an armour stand by a brazier. Callouts: the attack used most, the weapon type fought with longest, the share of fights with a shield | Charges, Executes, Sunder Armors, Battle Shouts, Taunts, deaths | Mirror: damage dealt and damage taken a fight by level, beside the stance (share of fight time in each, changes a fight) | Stack: the stance held by level, beside how a fight opens (Charge, Intercept, Bloodrage, a ranged pull, nothing in 3 seconds). Attacks used, beside Execute (casts, kills within a second of one). Shouts. Weapons in the main hand by hours. Damage by spell |
| Paladin | A cathedral yard: the paladin's mount (the Warhorse, the Charger from level 60), a lectern and a shield rack under a banner. Callouts: hours on the class mount and times it was summoned, the blessing cast most, Divine Shields with how many ended in a Hearthstone | Judgements, blessings cast, Lay on Hands, Divine Shields, Hammers of Justice, players raised | Link: the seal put up to what became of it (judged, ran out, replaced, still up when the fight ended), beside Judgement (seconds from seal to judgement, judgements a fight) | Stack: the aura that was up by level, beside blessings by casts. Spells against the undead and demons with their share of kills, beside the bubble (casts, Hearthstones used inside one, deaths within 10 seconds of one ending). Lay on Hands. Heals. Hammer of Justice and control |
| Hunter | A camp clearing with the character's own pets, each family's model. A callout on each pet: its name, family, hours out and share of pet time | Hours with a pet out, beasts tamed, shots fired, hours of Auto Shot, traps set, Feign Deaths | Flow: where the ammo came from (bought, crafted, looted, mailed or traded) and where it went (fired, by ammo; sold or destroyed; in the quiver now), beside the quiver | Stack: the pet that was out by level, beside pets by hours with feeds, revives and the happy share. Stack: the aspect that was up by level, beside shots by casts. Traps. Feign Death (casts, deaths within 5 seconds after one). Tracking by hours |
| Rogue | A cellar at night: a chest, a rack of poison vials and a coin sack under a lantern. Callouts: locks picked with the lockpicking skill, the poison applied most, pockets picked with the gold lifted | Hours in stealth, openers from stealth, pockets picked, locks picked, poisons applied, Vanishes | Link: how a fight opened (Cheap Shot, Ambush, Garrote, Sap, no opener, not stealthed) to its first finisher (Eviscerate, Slice and Dice, Kidney Shot, Rupture, Expose Armor, none), beside stealth (hours, share of played time, seconds stealthed before the opener) | Stack: the finisher used by level, beside Pick Pocket (pockets, gold, what came out). Attacks used, beside locks (picked, lockboxes opened, skill). Poisons applied. Escapes. Kicks against interrupts landed |
| Priest | A chapel corner: a lectern, an altar, a pew and candles. Callouts: the heal cast most, players raised, shields cast with the damage they absorbed | Healing done, shields cast, players raised, Fortitudes cast, hours in Shadowform, hours of wand | Mirror: healing and damage a fight by level, beside where the healing was done (dungeons, raids, battlegrounds, the open world) with the share of the group's healing | Stack: the heal cast by level, beside healing by spell. Shadow and Holy damage spells by casts with the hours in Shadowform, beside the wand (hours, share of fight time, against other classes). Shields. Control. Buffs kept up |
| Shaman | Open ground under a storm sky: one totem of each element. A callout on each: the element's most dropped totem, its drops and the hours it stood | Totems dropped, hours a totem stood, shocks cast, hours as a Ghost Wolf, Reincarnations, Astral Recalls | Totems by element: four ranks side by side (fire, earth, water, air), each totem with its drops and hours standing | Link: the element to how the totem ended (stood its full time, replaced, gone early, still standing when the fight ended), beside totems in a fight (fights with all four down, the median, the most). Stack: elements with a totem down by level, beside shocks. Weapon imbues. Reincarnation (taken, Ankhs bought, share of deaths walked off). Ghost Wolf and Astral Recall against mounted hours |
| Mage | A tower floor at night: a portal, a sheep, a table of bottles and a bookshelf. Callouts: portals opened with the city opened most, sheep made, water conjured with how much was handed to others | Water conjured, portals opened, teleports, sheep made, Blinks, Frost Novas | Flow: where conjured water and food went (drunk, eaten, handed to another player, gone at logout, destroyed, in the bags now), beside the bags | Stack: damage by school by level, beside portals and teleports by city. Spells cast, beside the big pull (most kills in one fight, fights with five or more, hours of Blizzard). Polymorph. Escapes. Mana (Evocation, mana gems, time spent drinking against other classes) |
| Druid | A moonlit grove with the druid's forms, each form's model: bear, cat, travel and aquatic. A callout on each: the hours worn and its share of time in a form | Shapeshifts, hours as a bear, hours as a cat, hours in Travel Form, Innervates, Rebirths | Stack: the form worn by level, beside forms by hours with shifts a fight | Link: the form left to the form entered, with the shifts back into the same form inside 2 seconds, beside travelling (Travel Form, Aquatic Form and mounted hours). What each form did: bear, cat and caster attacks, beside healing by spell. Control. Prowl. Teleport: Moonglade and the buffs |

Talent modules for the builds the mocks show: Nightfall, Shadowburn and Siphon Life (Warlock, Affliction 30 / 0 / 12);
Mortal Strike, Sweeping Strikes and Enrage (Warrior, Arms 31 / 20 / 0); Seal of Command, Repentance and Consecration
(Paladin, Retribution 17 / 0 / 31); Bestial Wrath, Intimidation and Aimed Shot (Hunter, Beast Mastery 31 / 20 / 0);
Blade Flurry, Adrenaline Rush and Riposte (Rogue, Combat 5 / 31 / 15); Inner Focus, Spirit of Redemption and Lightwell
(Priest, Holy 14 / 32 / 0); Stormstrike, Elemental Focus and Flurry (Shaman, Enhancement 20 / 31 / 0); Ice Barrier,
Cold Snap and Ice Block (Mage, Frost 12 / 0 / 35); Feral Charge (Bear), Omen of Clarity and Leader of the Pack (Druid,
Feral Combat 11 / 31 / 1). Each build was checked against the client's talent table (`Talent`, `TalentTab`): a talent
on tier N needs 5 times N points in its tree before it. A talent gets a module when the character can see it work: a
spell it casts, a buff it gains or a proc it uses. A talent that only adds a percentage gets none. The list of
talents with a module is one table in code beside the feats, keyed by the talent's spell. Beyond the three of the
mock's build, a class lists at least two talents of each of its other trees, shown after them while the build holds
them. The Warlock adds Fel Domination, Demonic Sacrifice and Soul Link (Demonology, 10, 20 and 30 points before them)
and Conflagrate (Destruction, 30, beside Shadowburn at 10); the Mage and the Druid lists are in their sections above.

**Where the numbers come from.** Every module reads lines the addon already writes; the page needs no new line.

| What the page shows | Lines |
| --- | --- |
| Casts of a spell, in or out of a fight, by level and day | `C`, with `F` for the fight and `L` for the level; `CH` for the seconds of a channel |
| Time under a buff: a stance, a form, an aspect, an aura, a seal, Stealth, Shadowform, Ghost Wolf, a drink | `A` gained and ended, with its seconds |
| Things made and used up: soul shards, ammo, conjured water and food, healthstones, Ankhs, reagents | `I` with where it came from or went, `DI` for what was destroyed, `BC` for what the bags hold, `TR` for what was handed to another player |
| The pet or demon that was out, its name and family, the stable | `PT`, `PD`, `SG` |
| Totems: each drop and how long it stood | `TW` |
| Auto Shot and wand time | `AR` |
| Damage, healing, damage taken, absorbs, interrupts and dispels a fight, and the top five spells | `DM`, `DS`, and `DP` for the group's totals |
| What finished a kill, and kills inside one fight | `K` with the `C` before it, inside the `F` span |
| Deaths after a spell, and deaths walked off | `D` with the `C` before it, `SR` |
| Teleports, portals, hearthstones | `TE` |
| Mounted hours, weapon in hand, lockpicking skill, tracking | `MO`, `G` with `II`, `SL`, `MP` |
| Whether the build has a talent, and the points in it | `TA` |

Four limits, stated on the page where they bite:

- **An amount the client does not report is estimated.** Life Tap's health and mana are the rank's own numbers from
  its description (`SD`) times the taps, and the module says "estimated". No other module estimates.
- **Not recorded, so not shown.** Auras on an enemy (how long a curse or a sheep lasted), who a spell was cast on
  (who was blessed, healed or took a portal), a pet's own damage, range to the target, and rage, energy and combo
  points. A page shows none of these until the addon writes them, and the design holds no placeholder for them.
- **The top five.** The damage meter names a fight's five largest spells, so a "by spell" rank says so under it.
- **A death walked off.** `SR` says a soulstone or Reincarnation was on offer, not that it was taken. The build
  settles how a taken one is read from the lines after the death before the soulstone and Reincarnation modules
  count anything.

The web reads the lines from the six class tables the decode fills (docs/ROWS.md, "The class tables"): casts by spell and
level, time under auras and in fights, pet spans, bag changes, damage and healing meters, and the tallies of what
finished a kill, what a death followed and what a spell was cast under. The comparison against other characters of the
class reads `class_standings`, the figures of each character that its rows can answer, not a rollup. The app reads the same lines from the
character's own log and needs neither.

**Class feats.** The first design gave each class six feats of its own (most soul shards held at once, deaths within
5 seconds of a Life Tap). The class, talent-tree and role feats landed the same day, so the page shows those and the
six were dropped; what they counted stays on the page as modules. Zealot counts Repentance: Crusader Strike exists
on build 1.60.1.71037 only as a creature spell, so a rule naming it could never be earned.

**The app.** The Scarlet app gets a view named for the character's class, after Talents in its navigation. It
does not compute the charts from the local log: it reads the page from the site over the install's signed request,
`GET /installs/me/class-page/{character}` (docs/API.md), as its Feats view reads feats, so the decoder keeps the one
copy of the nine classes' derivations (the app cannot share its crate). `ClassPageJson` writes the same
`ClassPage` the web page draws, one case for each block type. The view is shown only for a character the site
answered a page for, so it is missing with uploading off, for a character not uploaded yet and for a class or a
character with no page. It draws a banner in the class colour with the class name, the character line and the link to
the page on the site, the six figures as cards, the first chart and the rows below it in panels, the talent modules,
the party rows, the comparison and the feats. Icons load from the addresses the answer gives and a card without an icon
is a plain card. The app draws no still of the head's scene: the answer names the scene and the banner stays plain.

### Search

Search finds public characters, creatures, items, objects, zones, quests and the site's own pages by name. One Action,
`App\Actions\Public\Search`, answers the search page, the instant results under a search field and the public API.

**How a name matches.** The text is split into words and every word must be in the name. A hit carries how it
matched, and the tiers rank in this order (`App\Support\SearchMatch`):

| Tier | A name matches when | Example for "wolf" |
|---|---|---|
| `exact` | it is the text, ignoring case | Wolf |
| `prefix` | it starts with the text | Wolfguard Worg |
| `word` | one of its words starts with the text | Timber Wolf |
| `contains` | the text is somewhere inside it | Direwolf |
| `fuzzy` | it is a close spelling of the text | "razormne wolf" finds Razormane Wolf |

A number finds the creature, item, object, quest or zone with that id as an `exact` hit. `fuzzy` runs only when
nothing matched any other way, in any kind asked for, and the text has four characters or more, so a correct spelling
costs what it cost before and never pulls in look-alikes. It uses the trigram indexes the search already has (`word_similarity` at 0.6, PostgreSQL's default:
0.5 let "stats" find Starving Mountain Lion), with no new index. It finds a dropped, doubled or swapped letter inside a
longer word; two letters swapped in a four-letter word share too few trigrams to be found. Close spellings list the
closest first.

**Order inside a tier** is by how much players did with the thing, most first, then the shorter name: kills for a
creature, turn-ins for a quest, hours played for a zone, sources for an item, times opened for an object, time played for a character. An object with no score is not found. The
numbers are the ones a result line shows, under the same character threshold, read from `search_scores` (kind, id,
score), which a scheduled Action refills every hour from the rollups. A thing with no score ranks after those with
one.

**Site pages** are results too: the dashboards, each leaderboard, each ruleset, each class and spec of the talents
pages, the map, the download and the API reference. They come from a registry in code
(`App\Support\SitePages`), matched the same way on their title and a few keywords, and read no table.

**Instant results.** The search field in the header and the one on `/search` are comboboxes
(`resources/js/site/search.js`). From two characters they show a panel with the best hit of every kind first, grouped
with the kind's glyph, the class colour of a character and the quality colour of an item, and a last row that opens
the full results. `/` puts the cursor in the header field, the arrow keys move through the hits, Enter opens the
marked one or the full results, Escape closes the panel. With no text the panel lists the last searches made on this
device, kept in the browser only. The panel reads `GET /search/suggest?q=`, a page route (so it shares the pages'
rate limit and edge cache) that answers the lines already formatted; the script formats nothing. Without the script
the field is the plain form it was.

**The search page.** The field sits in a page head over the contour art. Results open with the best hit as one large
line with its numbers, then the groups; the matched part of each name is marked. When only close spellings matched,
the page says so above them. With no text, and under a search that found nothing, the page shows what players search
for by doing it: the most killed creatures, the zones with the most deaths, the most finished quests
(`App\Actions\Public\SearchStart`, which calls the three rollup Actions that already rank them).

### Versions and release notes

The package `medalink/laravel-app-version` (a `vcs` repository in `composer.json`, pinned to the newest tag that is at
least 7 days old) turns git history into a version and release notes.

- The version is the `VERSION` file. The build number is the count of commits since `VERSION` last changed, so a
  version is cut by changing `VERSION` in a ship of its own (`0.1.0` to `0.2.0`). Nothing is tagged: `ship` pushes
  no tags and the lander rewrites SHAs, so a tag would point at a commit that is not on `main`. Judge's lean was
  `app:version:set` on every ship; it commits and tags, which this flow cannot keep.
- One release note per version, compiled from commit subjects (`release_notes.unit = commit`, because changes land
  without pull requests). Subjects are public text: `config/app-version.php` drops anything that names a player,
  another site or a key, and work on the repo's own tooling; `detail_rewrites` holds the hand-written sentences for
  subjects that read badly in past voice. A commit subject should say what a visitor can now do, starting with a verb.
- The build writes `storage/app/version.json` and `storage/app/release-notes.json` while it has the full history, and
  the deploy publishes the second into `release_notes` after the migrations (docs/HOSTING.md). The running app never
  reads git.
- A signed-in account sees a strip under the header while its read state is behind the current release: "Updates since
  you last logged in", the release's lines, Dismiss (hides the strip) and Mark as read (the account has read
  everything listed). State is `release_note_reads` keyed by account id.
- A release lists commits as changes, not as a commit list: the build panel on `/release-notes` carries the commit,
  the commit count and the lines changed.
- The "Release notes" section of `/download` is not the website's own notes. It shows the GitHub releases of
  Medalink/scarlet-app (the app and the addon), so it follows every release without a change here
  (`ShowAppReleases`, `AppNotes`). One fetch of up to 3 pages of 100 releases serves the download box and the notes and
  is kept for `scarlet.app_download.fresh_seconds`. `RefreshAppReleases` (queue `default`, one at a time, a no-op while the
  fresh answer is kept) reads it every 5 minutes, and a visitor who finds the fresh answer gone is shown the last good one
  while the job reads it. Only before any answer exists does the first visitor read GitHub, and when GitHub fails the last
  good answer is shown. The lines of each release body are compiled with the package's compiler when the answer is
  fetched. The list holds every stable release and every published beta whose body lists a change, each with its own
  changes (a beta body lists the changes since the beta before it). A "Release" and "Beta" switch above the notes picks
  which of the two the rail lists, newest first, the betas only the 20 newest: `?channel=beta` picks the betas, and `?v=` of a beta (a version with a
  `-`, as `1.1.111-beta.1`) picks the beta channel too. Release is the default, and with no beta the switch is not shown.
  A version is a beta by its `-`, so an answer cached before the betas were listed one by one still reads. `channel` is
  one of the query parameters `EdgeCacheable` keeps in its cache key. Nothing is saved to `release_notes`.

### Where the built pages differ from the comps

- **Ruleset names** are the five of WoW Forever: Normal, PvP, Roleplay, Roleplay PvP and Hardcore. A row that no
  signal or realm names is "Not identified", listed last on /rulesets and left out of the filters unless it is the one
  on show. Hardcore is not out yet, so the filters and /rulesets show it as "Hardcore (not out yet)", greyed out and
  without a link, until a hardcore ruleset has data. The address of a ruleset is its kind (`/rulesets/normal`); an
  address from before kinds redirects to the ruleset that took it over. Rows with no sessions are not listed.
- **Art and game layer**: the contour sheet, the map hero, the tally, records, rules, the climb, the roster, the hall,
  the podium and feats are not in the comps or in the gallery that rebuilds them (`/design/*`). "Art and game
  layer" above is their design.
- **Camps** (`docs/comps/camps.html`): the comp's head is a still with no game art; the built head is the three.js scene
  above. The approved prototype differed from the page in five places. Tent rests by level stands where it had rested
  experience by level, because the recording does not say whether experience was rested. "Lost to a death" stands where it
  had "Median kept". "Play with Camp Benefits" stands where it had "The half hour after a camp". Visit lengths use six
  ranges around the 60 second mark (under 30 s, 30 to 59 s, 1 to 2 min, 2 to 5 min, 5 to 10 min, 10 min and over)
  instead of minutes. The figure strip is the contract's six (visits, characters, hours by the fire, median visit, visits a
  played hour, Camp Benefits earned) and the head has no line of facts under the title. "Kits and blueprints" is not
  built: kits are crafted or mailed, not looted, and no table records that. Play with Camp Benefits has no kills
  figure: no aggregate gives a kill rate by level. A note under the benefits table gives the share of Camp Benefits
  given for two hours instead of one. Under 820 px the stage shows the three names and the shares are a list below it.
- **Class filter**: leaderboards filter by class (`characters.class`). The dashboards and result pages do not: no
  aggregate carries the class.
- **Reach**: "Characters that reached each level" in place of the comp's wording; the chart counts characters.
- **Dungeon table**: "Bosses a run" replaces "Median level"; "Skills" replaces "Professions"; the gold chart is the mean
  earned and spent per character, not the median carried.
- **Map layers**: the third layer is creatures met; kills carry no position. The map has no Hours/Days toggle.
- **Aggregates without a ruleset**: item and drop-rate figures cover every ruleset, as the drop aggregates have none.
- **Not built**: Played with and the progress bar on the character page (the decoder yields no group membership),
  "How it kills" and "Rolls in groups" on creature and item pages.
- **Distance** is in world widths; a step longer than 0.05 of the world is a teleport and is not counted. Distance by
  mode on the character page is different: the yards its `W` movement stretches report. The Wayfarer feat and the
  most-distance board stay on the path length.
- **Phone header**: Stats, Map and Loot stay in the landing and demo header on a phone; the other pages drop out first.
- **View transitions**: the `@view-transition` opt-in is also inline in the head, ahead of every stylesheet. Chromium
  re-checks the opt-in as each sheet loads, and with the rule only in site.css a click was cancelled with an unhandled
  rejection whenever another sheet arrived first.

## Maps

Every map on the site is one viewer over one world: the stitched Azeroth of the OpenMap addon, a rectangle of
1002 x 668 world units (3:2) where a point is `u, v` from 0 to 1 across and down. A zone page, a character's paths
and a creature's sightings are the same viewer opened on a rectangle of that world.

**Art.** OpenMap bakes every zone's art into world tiles (`Media/Textures/Forever/MapZones/<i>_<j>.blp`: 512 px,
of which 510 are the tile's own and the rest its neighbours' edge, 16 px per world unit; `Data/Forever/ZoneArt.lua`
lists the tiles). `tools/map-tiles` reads an installed copy of the addon and writes a web tile pyramid: 256 px WebP
tiles, `{look}/{z}/{x}/{y}.webp`, from the full detail down to one tile for the whole world. The images are not in
git. They live on the app's `maps` disk (local storage in development, object storage in production) and are served
with a one-year cache under a path that carries the build's version.

**Two looks.** *Game* is the art as baked. *Survey* is the site's dark sheet, built from the same tiles at build
time: luminance mapped onto the sheet's greys, the sea darkest, so scarlet data reads on it the way it does on the
landing page. The viewer remembers the choice. Survey is the default.

**Dungeon maps.** A dungeon is not on the world map. Its page (`/dungeons/{instance}`) shows the map of each floor.
Where the app's plan folder has plans of the instance, the floors are those plans: Scarlet's own drawing of the game's
terrain from above (the app's `app/maps-dark/instances`), one picture for each level or wing, in the order of the
app's table. A plan is 2004 by 1336, 3:2, is served as it is, and its floor carries that size. Where the folder has no plan of the instance, the
floors are the pictures the OpenMap addon ships (Blizzard's own dungeon maps, maps of WoW Forever's dungeons drawn by
a player who lets OpenMap use them, and maps laid from the game's minimap pictures), drawn in the dark look by
`tools/map-tiles/dungeons.mjs`: light and dark kept, most of the colour taken out. An OpenMap floor picture is 1002
by 668. A plan names the instance's own level or wing, and a floor of OpenMap keeps its name. OpenMap's boss places
(shares of the picture, 0 to 1) become numbered pins on its pictures, and each boss in the list under the map links to
its creature page when the site knows a creature of that name. A plan has no OpenMap boss place: its bosses are pinned
from recorded kills, and else from the game's encounter journal (Kill places, Bosses on plans). The pictures are not in git: they live on the `maps` disk under
`dungeons/` with `dungeons.json`, `/dungeon-maps/{instance}/{floor}.webp` serves them, and a page has the section only
while that list has its instance (`App\Support\DungeonMaps`). `dungeons.json` also lists every dungeon and raid with
its level range, its wings and its bosses in game order (`DungeonMaps::catalog()`), which is what the index lists; the
index card shows the first floor, a plan where there is one. A plan instance that the catalog does not list is not
built. A floor of OpenMap is credited to its artist under the picture, by the name OpenMap credits, which comes from
`dungeons.json` and is not in this repo. A plan floor has `plan: true`, `credit: null`, the journal's boss shares
(Bosses on plans) and, with `yards`, its `cut` and `low` in yards and its `mask`, where the plan has floor (Kill places on plans). The plan tool
writes the mask for each plan into `plans.json`, and `dungeons.mjs` carries it into the floor unchanged after checking
its size; a plan with no mask, or `mask: null`, has floor everywhere in its frame.

**Kill places.** A `KP` line follows a kill's `K` line inside an instance: creature id, instance map id, and x, y, z in
world yards times 10 (`kill_places`, decoder version 23). The Forever client hides the player's position inside an
instance (measured 2026-12-02: the addon's walked distance inside two instances came from its speed fallback, 31 of 67
foot stretches on a multiple of 7 yards against 318 of 2,115 outside), so the addon writes none there. The line comes
from the app, which reads the creature's own last position before it died from the game's combat log file and adds it
to the kill (Scarlet's FORMAT.md, `KP`). The client hides the creature too, so a kill inside an instance is `K ? ?` and
the app gives it the death nearest in time; the `KP` carries the creature id the log's GUID holds, which makes it the
only line that says what was killed there, and `name-refs.tsv` lists it so the creature's name is sent with it. It is where the creature stood, it has no z, since the log has no height, and
it exists only for a player who has advanced combat logging on, which the addon's combat log option turns on. A line
the addon wrote on a client that gives a position is where the character stood and can have a z. A floor picture lies on the
instance map by `yards = [east, south, across]` in `dungeons.json` (from the minimap tables of OpenMap, MIT, whose
notice the data carries): the yards east and south of the picture's top-left corner and the yards across it. A kill
place of X, Y yards (the stored tenths over 10) is on that floor at `px = ((17066.67 - Y) - east) / across` across
and `py = ((17066.67 - X) - south) / (across * 668 / 1002)` down, and only when both are from 0 to 1; a point outside
that is on no floor of the picture and is not drawn there. A floor with no `yards` is never guessed at: its boss pins
stay on the picture and its kill places go in a separate Kill places plot beside it, on a dark sheet in yard space with
the points scaled to fit. Kill places are read by `App\Actions\Public\DungeonKillPlaces` into cells of 10 yards,
counted in SQL, and a cell is kept only where `min_characters` characters killed in it. The page carries the cells of
one instance (a cached read, `/dungeons/{instance}/places`), a creature filter narrows them, and the layer control is left out while
the instance has none. Every module of the page reads without them.

**Kill places in time.** With `?wing=<name>` the places answer holds only the kills inside merged runs of that wing, and
the cells without one keep every kill, with or without a run. `progress` runs with `cells`: the middle of where in its run
the kills of a cell fell, in thousandths of the run's time inside (a kill with no run has none), and `duration` is the
median seconds inside of those runs. A placed cell in `floors` and `plot` is `[creature, across, down, kills, t]` with `t`
that progress. `replay` carries the bosses (floor, pin in thousandths, `at_s`, `t`, kills, wipes, kill rate, median fight
seconds) and the wipes, each at its boss's pin just before its kill, for the progression replay.
The boss rail lists each boss with its replay clock time (`t / 1000 * duration`, formatted like the clock) and "N / M" reached in its header, so the times never run out of order; the boss table keeps `median_at_s` in its At column, and its kill rate carries a small bar.

**Kill places on plans.** A plan's `yards` come from its frame: `across = yWest - yEast`, `east = 17066.67 - yWest`,
`south = 17066.67 - xNorth`, and the picture is placed by the formula above. A plan also has a `cut`, the height in
yards it is cut at, and a `mask`, the cells of its picture where it draws floor: `{cell, width, height, bits}`, the
picture of 2004 by 1336 cut into squares of `cell` picture pixels (`width` = ceil(2004 / cell) across, `height` =
ceil(1336 / cell) down), `bits` the base64 of one bit for each square, row by row from the top left, bit n = row *
width + column in byte n >> 3 at bit n & 7 (least significant first). A set bit means floor in that square or one of
its 8 neighbours, which the plan tool has already widened, so a reader tests one square: the one at column
floor(px * 2004 / cell) and row floor(py * 1336 / cell), each clamped to the grid
(`App\Support\DungeonFloorMask`). Its `mask` is null when the plan has floor everywhere in its frame, as an instance on
outdoor ground has. One rule places every kill place (`DungeonPlacement::onPlans`): a plan has floor at a point when its
frame holds the point and its mask, if it has one, is set at the point's square. A kill place at height z (the stored z
over 10) belongs, among the plans that have floor at it, to the one with the lowest `cut` above z, and above every such
cut to the one with the highest cut, as in the app. A kill place with no z, which is every one the app adds from the
combat log, belongs to every plan that has floor at it. When no plan has floor at the point but some frame holds it,
the frames alone decide, by the same two sentences, so a place a little off the drawn floor is not lost. A point that
no frame holds is on no plan and goes to the plot of places off the pictures. Two levels over each other at one x and y have different cuts, so a cell must know its height: on an instance drawn
from plans the cell is also split by the plan cuts, and the cell's level is the number of distinct cuts (tenths of a
yard, ascending) at or below its z, `width_bucket(z, cuts)` in SQL, null when it has no z. A cell is the creature, the
column, the row and the level, and the `min_characters` rule applies to that cell. Its cells carry the level as a
fifth number; an instance not drawn from plans has cells of four numbers and its z is ignored. The server places a
cell with a level by the lowest height of its band, the cut just under it (any cut for level 0), which gives the same
plan for every z of the band.

**Bosses on plans.** The catalog's bosses in game order are the list, as before. On an instance drawn from plans a
boss is pinned where it was killed most: among the kept cells of a creature of that name, the one with the most kills
that lies on a plan, and the pin is on the first plan of the answer of the rule above, in table order (a cell with no
height has one answer for each plan that has floor there). A boss with no kept kill place is pinned where the game's
encounter journal puts it: the app's plan folder carries `bosses.json` (the app's `tools/terrain/bosses.mjs`), each
place the journal's name, a plan and the share of its picture across and down, read from the current World of Warcraft
client, since the WoW Forever client has no journal for its dungeons. `tools/map-tiles/dungeons.mjs` gives a catalog
boss the journal place whose name is its own, else the first whose words its name holds ("Nekrum" in "Nekrum
Gutchewer"), and writes it as a boss share of that plan's floor under the catalog's name; the journal's name is never
shown. The pin is numbered on its plan in game order, and a boss with neither is listed under the map as not placed,
with no pin. OpenMap's boss shares are not used on plans, since they are shares of other pictures. A run's page uses the same rule for each kill it recorded: one pin for
each 10-yard spot and level, numbered in the order the run first killed there.

**Credit.** The credit under a map follows its look. The Survey look, which this site's tools draw from the game's
terrain with no pixel of the game's map art, says "Terrain © Blizzard Entertainment. Drawn by Scarlet.". So does a
dungeon plan floor, which is drawn from the game's terrain the same way. The Game look and the dungeon floors of
OpenMap, which show the game's art as OpenMap lays it out, say "Map art © Blizzard Entertainment. Map by OpenMap."
with OpenMap linked. The viewer rewrites the line when the look is switched. Data or code copied from OpenMap into this repo carries its MIT notice
(`tools/map-tiles/OPENMAP-LICENSE.txt`).

**Where a recorded point is.** The recording gives a zone map and a position on it (`uiMapID`, x, y). The world
position needs that zone's rectangle on the world, which the game computes. `map_rects(ui_map_id, u0, v0, u1, v1)`
holds one row per zone map, loaded from `docs/map-rects.tsv`. Zephras Isle (2521) is its own continent, which the
game's world map does not hold, so the tables give it no rectangle: `tools/map-tiles/rects.mjs` places it by hand
(`AWAY`) on the island the world's own art paints south of the Maelstrom, at the world's scale. The battlegrounds
(1459 to 1461) and Darkspear Islands (2524) are not on the world either and have no rectangle; nothing has been
recorded on them. The game's tables hold no map of a dungeon; a position inside one is a kill place (Dungeon maps, Kill places). Ingest stores `u, v` next to the zone position on
`path_points`, `deaths` and `creature_sightings` (null for a map that is not on the world, such as a dungeon), and
the heat rollups are keyed by a world cell: `cell_i = floor(u * 768)` and `cell_j = floor(v * 512)`, a grid of 768 by
512. The world is 3:2 (16032 by 10688 px at the top zoom), so those cells are square: 20.875 px at the top zoom, about
1.3 of the world's 1002 by 668 units a side. A point with no `u, v` is in no cell. `bin/artisan maps:place-points` fills
the nulls of rows whose map has a rectangle, in windows of seven days, then refreshes the world heat and measures
again the sessions whose path points it placed; it finds nothing to do on a second run. `maps:load-rects` does the
same after it loads the table, and the deploy runs that, so a rectangle added to the table reaches the points
recorded before it, and nothing is uploaded again. Kills carry no
position on the world map, so its third layer is the creatures met (`creature_sightings`), not kills.

**Heat levels.** Heat is kept at four cell sizes so that zooming in shows detail, not bigger squares. Level `n` is a grid
of `192 * 2^n` columns by `128 * 2^n` rows: 192, 384, 768 and 1536 columns for paths (the fine rollups), 192, 384 and 768
for deaths and creatures. A coarser level is read from the finest rollup by integer division of `cell_i` and `cell_j`, so
the levels nest exactly, and the minimum-characters rule applies to each cell of each level. Paths are recorded about
once a second, 0.16 world units apart at the median, so the 1536 grid (0.65 units a cell) joins them into lines.
`GET /api/v1/public/map/density?layer&level&ruleset&creature` answers one whole level: `columns`, `rows` and `cells`, a
flat list of pairs (cell index minus the previous cell's index, counter), cells in index order with `index = j * columns
+ i`. It needs an API key; the map page reads the same answer from `GET /map/density`, which takes the same parameters
and is cached like a page. Pages carry no heat cells: the viewer asks for the level
that suits its zoom (the finest one whose cells are at least 2.4 CSS px wide; it keeps the coarser one on screen while
the finer one loads, and switches back only when a cell falls under 1.9 px).

**Timelapse.** `GET /map/traffic?ruleset` answers the last 24 whole UTC hours of play, a page route of `routes/pages.php`
like `/map/density`, cached like a page and kept out of search results (controller, `MapTrafficRequest`, the `WorldTraffic`
Action). `hours` is the 24 hour starts as epoch seconds, oldest first, and `zones` lists `{id, seconds: [24 numbers]}` for
each zone with play in them, where `seconds` is the play time of that hour in `play_hourly_ruleset` (counted rows, the
chosen ruleset or every ruleset). A zone is listed only when `min_characters` distinct characters played in it over the 24
hours, and an hour of a listed zone that fewer than `min_characters` characters played in is 0, as is an hour with no
play, so no hour shows what fewer players did. The viewer's Timelapse mode
(`resources/js/map/timelapse.js`, opt-in through the page's spec: `timelapse: {url}`) has a play and pause button and an
hour scrubber labelled in the viewer's own time zone, and draws each zone's rectangle in the scarlet data colour with an
opacity scaled to the hour's seconds, capped at the 98th percentile of the nonzero zone-hours like the heat. With
`prefers-reduced-motion` it does not play by itself. The heat, trails and density layers and the personal map do not read
it and are drawn as before.

**Drawing heat.** The counters of a level go into a grid, are blurred with a Gaussian of 0.6 cell, put through a log
scale that tops out at the 98th percentile of the nonzero cells (so one hotspot does not saturate the rest), and coloured
by a ramp that is transparent at low density and scarlet to rose at high. The result is one texture per level, drawn
scaled with bilinear filtering; a frame is a single `drawImage` of the visible part. A character's page draws its own
cells (1536 grid, no threshold) the same way, and the replay shows a texel once the first cell that touches it has been
walked. The page does not carry those cells: its map spec names `/c/{name}/heat`, which answers `data.grid` and `data.cells`
(a flat list of cell_i, cell_j and points, in the order first walked) to exactly the viewers who may open the page, and the
viewer reads it after the first paint; a replay waits for it like it waits for tiles.

**Lines.** Paths are drawn as lines once a cell of the finest grid is 1.9 CSS px wide (fully from 2.6 px; the texture
stays under them at 0.3 of its strength, as the glow, and fades further once a cell is over 14 px so it never washes
over a city). The viewer builds them from the cells, once per level
(`resources/js/map/trails.js`, about 40 ms for 20,000 cells): gaps of up to 3 cells that walked cells enclose are
closed, the walked cells are thinned to their one-cell-wide middle (Zhang-Suen), and a cell that thinning removed
with every neighbour comes back as a dot. Each cell left is a point at the middle of the counters of its 3 by 3
neighbourhood, weighted by them, which puts a road that runs between two rows of cells between them. Points that touch
are joined, three passes move each point to the mean of itself and the points it is joined to, and each point is
stroked as a curve from halfway to one neighbour to halfway to the other. Width and colour follow the counters round
the point against the median point: five steps from a 1 px wine line at a quarter of the median to a 2.7 px rose line
at four times it, so a map of one character is a plain scarlet line and a shared road stands out. The widths are
scaled by a fifth of the cell's width in px, between 0.7 and 1.5, so a whole zone is fine lines. Lines are vectors,
drawn 32 by 32 cells at a time from the chunks in view, so they stay sharp at every zoom. Deaths and creatures are
places, not routes, and stay the texture. A replay draws the points walked so far.

**Sheets.** The Survey look is the Scarlet app's drawing, as one continuous world: the app's dark sheets (`app/maps-dark`,
no pixel of the game's art in them) stitched together and cut into the same 256 px tile pyramid the Game look uses, so
the map zooms and pans without ever changing sheet. The app's terrain tool draws 53 of the 55 sheets from the game's
terrain heights (shaded relief, contour lines, water, building shapes); Ironforge and Undercity are floor plans of the
building each stands in, laid over their zones as the plan itself with a soft margin, not as their whole rectangle.
Only `<uiMapID>.webp` is a sheet: the app's `<uiMapID>-around.webp` files show the land around a map and are not read.
`tools/map-tiles/sheets.mjs` builds the pyramid into `public/map-sheets`, which is committed (1,025 tiles, 10.1 MiB). The deepest level (6, 16032 by 10688 px, 16 px a world unit, about 2.8 yards a pixel) is one drawing of the whole world, made by the app's terrain tool in one run (`node tools/terrain/sheets.mjs <files dir> <out dir> 947 --width 16032 --format png`, about 70 s and 10 GB of memory). The drawing holds both continents and Teldrassil, each continent with one tone range, so a line is as sharp at every point and no seam shows where two zones meet. It is not committed. The drawing's open sea inside a continent's frame differs by a few levels from the sea outside it, so every pixel within 3 levels of the sheet's ground colour is set to that colour. Ironforge and Undercity (older traced plans inside a model, laid over their zones by OpenMap's `MapCityMask`) and Zephras Isle (apart from both continents, cut by `MapCore`, laid with its whole faded rectangle and then, like a zone before, past its shore and on its land) are not in the drawing, and are laid on it from their own sheets, the zone's edge faded over 1.2 world units; Darnassus and the other cities are in the drawing. Each level above 6 is that picture scaled down and mixed with the app's world sheet (uiMap 947, a small sheet) by share: levels 0 to 3 are the world's sheet alone, level 4 is half and half, levels 5 and 6 are the drawing. Zephras Isle is laid on every level, since the world's sheet does not draw it. A tile that is the bare sheet is left out and the manifest's `ground` colour
fills it. `manifest.json` is the tile manifest plus `places`: each zone's rectangle and its names (the client's area,
town and flight point names, from the app's label tables) in world coordinates, and `tones`: the land tone range of each
continent's frame in the drawing, `{ <continent id>: { lo, hi } }` in yards, which the terrain tool writes for the same
drawing with `--tones <file>`. `tones` is not part of the version, so a change to it alters `manifest.json` and no tile.
Names are lettered as the app letters
them, towns with a dot and areas in spaced capitals: a zone's towns once it is 380 px wide on screen, all its names
from 1000 px. The viewer fades each tile level into the next over the first 0.45 of a level, so the change from the
world's sheet to the finer drawing is a dissolve. Heat and lines are drawn over the whole world, unmasked. The Game look
keeps the game's tile pyramid. The world map page lists the 12 zones with the most recorded play, busiest first, with
the world on top and the opened zone added when it is not among them: a row moves the map to that zone,
`/map?zone=<uiMapID>` opens on it, and the highlighted row, the zone page link, the address, the ruleset links and the
line under the map follow the zone the view is on (of the zones that fill two fifths of the view, the one whose
rectangle the centre is deepest inside; none over the whole world). Zone rectangles overlap, so the readout names the
zone under the pointer by the same rule: the one whose rectangle the pointer is deepest inside, measured against the
rectangle's size, and a continent only where no zone is. A double click on a zone's name does what one click does. A `zone` that is no uiMapID is ignored. `zone` is one of the query parameters the
page cache keeps (`EdgeCacheable`), so each opened zone is its own cached page. A map with no sheet manifest reads the
Survey look from the game's pyramid.

**Map detail files.** The site hosts the files the Scarlet app draws a map from at any zoom: per map, the ground's
heights, its water and its building shapes, built by the app's terrain tool from the game's terrain. They are the
game's geometry, so they are map art: out of git, in the art store, served from disk at `/map-tiles/detail/`
(docs/HOSTING.md, Map art). `detail/manifest.json` is `{ format: 1, maps: { <uiMapID>: { bytes, sha256,
continent, frame, file } } }`: `file` is the name beside the manifest, `<uiMapID>.<first 16 hex digits of the sha256>.bin`,
`continent` the game's map id of the land the map lies on and `frame` its rectangle in that land's yards, so a reader
can lay neighbouring maps beside each other. A map built again gets a new name; the manifest is the only address whose
bytes change. The tile pyramid is the Survey look at every zoom up to 16 px a world unit; past that the world map page
reads these files (Live land, below).

**Live land.** On `/map`, once the Survey look is zoomed in to 30 device px a world unit (the tiles are then magnified nearly twice, the
most the viewer allowed before; below that the tiles' heavier lines read better than the live ones), the viewer draws the zones in view from their detail files with the app's own WebGL2 renderer, and lets the
visitor zoom to 256 device px a world unit instead of 32. The renderer is the app's, copied unchanged:
`resources/js/map/live/` holds `detail.js`, `live.js`, `live-job.js`, `live-worker.js`, `live-prep.js` and
`live-shaders.js`, and `pin.json` names the app commit they come from and the sha256 of each. `node
tools/map-tiles/live-sync.mjs <scarlet-app checkout>` copies them and `--check` fails when a copied file differs from its
pin and, given a checkout, from the checkout's committed file; a copied file is never edited here. Everything else is `resources/js/map/live-land.js`, with its feed in
`live-feed.js`. `mountMap` imports it dynamically, and only when it is given `detail`, so a page without live land loads
none of this code (the map chunk is 29.5 kB, and live land a chunk of its own, 26.4 kB, plus the Worker's); an import
that fails leaves the tiles and throws nothing.
- **When it starts.** Only when the page asks for it (the `/map` page's spec carries `liveDetail`, and `mountMap` gets
  `detail`, the detail manifest's address), the look is Survey, the page has the sheet manifest, the view is past the
  sharpest tiles, the browser has WebGL2 and Workers, and it does not ask to save data (`saveData`, or an
  effective connection type of `2g` or `slow-2g`). The files download on their own, with no switch: the owner asked for
  as much detail as possible at any zoom, and a visitor who asked the browser to save data gets the tiles. The save-data
  rule is read once, when the layer first becomes active: a browser that asks then keeps the tiles for the life of the
  page, and one whose connection drops to 2g later keeps the layer it has. Every other
  page, the Game look and a browser that does not qualify keep the tiles and the 32 px cap, and make no request for
  detail files. The zoom limit rises to 256 once the detail manifest has loaded and the renderer is open, and returns
  to 32 when the look changes to Game or the layer gives up. It stays at 256 while a lost context's renderer is being
  reopened, so a loss never snaps a deep zoom back.
- **What it draws.** A map is one of the `places` that has an entry in the detail manifest; its detail frame is its
  place's rectangle. Each map in view is fetched one at a time, most visible first, checked against the manifest's size
  and sha256, decoded and prepared in a Worker, and uploaded to the GPU in slices of about 3 ms so the page keeps
  moving. It is painted over the tiles in device pixels before the heat, paths, marks and names, and fades in over a
  quarter of a second; the tiles stay underneath. The tone range is its continent's from `tones`, so two zones of one
  continent meet without a step; a map whose continent has no range (Zephras Isle) uses its own. Larger maps are
  painted first, so a smaller zone lies over the land around it. A map's contour lines bend within a few cells of its
  edge, so after the rectangles each map's inner part, inside that band, is painted again. A place with no detail file
  (Ironforge and Undercity lie inside their zones' rectangles) is a hole: its rectangle is cut from every map's painted
  strips, so the tiles show there, with the live land around it. A map with nothing left to paint is not counted by
  `data-live`.
- **Memory.** About 128 MB of GPU memory, estimated from each file's sizes before anything is uploaded; maps out of view
  are freed, oldest first, to make room, and a map too large for the budget is not opened.
- **Failure.** Each map is absent, wanted, loading, ready or failed. A detail manifest that answers with an error (a `204`
  included), is not a detail manifest or does not arrive is asked for again after 5 minutes. A file that answers with an
  error, does not arrive, has a size or sha256 that differs from the manifest, or does not decode is asked for again only
  while its zone is in view, after 15 s, then 30 s, doubling to 5 minutes; a draw that throws is one failure. One timer
  always serves the earliest retry among the manifest and the failed maps in view. A map too large for the memory budget is not
  asked for again. A lost WebGL context frees every map and opens them again on a new context, twice; a third loss
  stops the layer. A browser with no WebGL2 or no Worker asks for nothing and never raises the zoom limit; one that has Workers but cannot
  make a module Worker, or whose Worker script fails to load (an `error` event before the Worker ever answered), gives
  up after its first file: the layer is dead and the limit returns to 32. A Worker that fails after it has answered is
  made again for the next file. Leaving the page (`destroy`) is final: no new context, download, Worker or timer
  follows it. In
  every case the picture is the tiles. The canvas carries `data-live`, the number of maps painted in the last frame, and `data-zoom-limit`, the most device px a world unit the view may show.
- **Limits.** Land no zone's file covers and the holes (Ironforge, Undercity) stay tiles, and soften past the sharpest tiles. A zone's
  rectangles overlap its neighbours', and where only one map covers an edge its contour lines still bend there.
  Phones and integrated GPUs were not measured. The renderer's canvas grows on its first draw; growing it to the page's
  canvas beforehand was measured in headless Edge at three places (5 runs each, also with a 4x CPU slowdown) and left the
  longest frame gap where it was (6 to 12 ms, 17 to 40 ms slowed), so it is not done. Switching to the Game look keeps
  ready maps and the context allocated until the page closes or the layer is destroyed.
- **Routes.** `/map-tiles/detail/manifest.json` (`204` when the store has none, cached 5 minutes) and
  `/map-tiles/detail/<file>.bin` (cached a year, immutable), served from the `maps` disk as the tiles are.

**Personal maps.** `/map?character=Name-Surname` and `/account/map` draw one character's trails, or every character of the signed-in account together, on the same viewer, from `/c/{name}/trails` and `/account/map/trails` (`MapTrails`), which the page reads after the first paint: every cell of the finest path grid (1536 columns, no threshold) with its points counted three ways, on foot (`path_points.mode` running, walking or swimming), mounted (mounted or flying) and of no known mode (a session decoded before version 16, or a stretch under a yard), and each flight route (`flights`) once with the times it was flown, as a straight line from where the flight began to where it landed, since a flight records no points on the way. Ends within 0.005 of the world of each other are one flight master, drawn at their mean, so a route flown many times, either way, is one line. A flight that took off in the first 10 s of its session is left out: the player logged in or reloaded in the air, and where the flight began is unknown. A **Travel** switch (All travel, On foot, Mounted) keeps the cells of its modes; All travel counts the unknown ones too. A **Flight paths** switch, on by default, draws the routes as blue lines with a dark casing and a dot at each flight master, over the scarlet paths. Both switches are the page's own and change no request: the address keeps them as `travel=foot|mounted` and `flights=off`. A **Trail** slider starts at its right end, Full history; each step left keeps only the sessions that began on a later UTC day, stepping through the days a session with travel in it began on (`sessions.session_start`, a session with no distance kept counting). The trails answer lists those days as `days`, and `since=YYYY-MM-DD` asks for the cells and flights of the sessions that began on that day or later (`path_points.session_start` and `flights.session_start`), read again 200 ms after the slider stops and kept per day for the page's life. The address keeps the choice as `since=YYYY-MM-DD`, and `since` is one of the query parameters the page cache keeps. The slider is hidden while the answer has fewer than two days, which is also how an answer cached before `days` came reads. Visibility is the character page's: a character private to the viewer, or unknown, is a 404 on the page and on its trails. `character` is one of the query parameters the page cache keeps, so a visitor's cached answer for one character is never another's or the world's. A signed-in viewer gets a **Whose map** switch on `/map` and on the personal maps: Everyone, All my characters (with more than one), and each of their characters, plus the character on show when it is someone else's; more than four choices become a drop-down. The busiest-zones list and the readout count the subject's own play (`MapZones` over a `CharacterScope`). The character page's map legend links its world map. Everyone's map has no travel or flight switch: the public heat has no mode, and a public flight layer would need its own minimum-characters rule.

**Best places.** `/map?scope=mine&tab=<all|profession slug>` is the signed-in account's personal map with its gathering
places ranked beside it: the places of Your professions, the same ranking and the same figures. It is opt-in by `tab`:
`/map?scope=mine` without it, the world map, one character's map and every other page that draws a map are unchanged.
A visitor, or a signed-in viewer who asks for `tab` without `scope=mine`, gets the page they got before. A response that
shows places is private (`ScopeRequest::PRIVATE_CACHE`), noindex.

- Query parameters: `tab` (`all` for every gathering profession, or a gathering profession's slug; an unknown slug is
  `all`), `days` (`7`, `30`, `all`; default `30`), `character` (one of the account's characters; the map then draws that
  character's trails and the Whose switch shows it; one that is not the account's is a 404), `sort` (`rate`, `worth`,
  `hours`; default `rate`), `prices` (`now`, `then`; default `now`, the price basis of Your professions), `page` (the
  list's page of 10, default 1) and `zone`. The validation is lenient as on the earnings page. The list has the same
  "Prices" switch beside its sort and the same place rows, so "Open in map" carries `prices` and a place reads the
  same on both pages.
- One owner ranks the places: `App\Actions\Earnings\RankedPlaces` reads `GatherPlaces` for one page and numbers the rows.
  The earnings page and the map both call it, so a place has the same rank, rate, worth, time and nodes on both. The map's
  own Action, `MapPlaces`, only resolves the account's characters and prices and asks `RankedPlaces`. A rank is
  `(page - 1) * 10 + position`; a page past the end shows page 1.
- The list is a numbered ranked list of 10 beside the map, under the Whose map switch. It has the earnings page's three
  sorts as a switch, "Gold per hour", "Total gold" and "Time spent" (a place under 5 minutes has no rate and sorts last by
  rate), a "1 to 10 of 23" line with Previous and Next, and for each place its rank, name and cell, rate, time, worth and
  nodes. A place's name is its zone's name. In another zone than the one on show the name is a link: choosing it opens
  the map on that zone and keeps the tab, period, character, sort and page. In the zone on show it is plain text, since a
  link would move the map to where it is. The sort links and the pager keep the zone the map is on, as the Whose map
  switch does. A map's zone list ("Busiest zones") stays below the list and keeps the places too. On a phone (900px and
  narrower) a map with places is 60% of the screen high and the page scrolls to the list; every other map keeps the fixed
  screen height and the side panel that scrolls inside it.
- Pins: the places of the page shown that have a position are drawn as numbered discs, in world coordinates, so a
  pin's number is its rank in the list. A place with no position has no pin and stays in the list. The map keeps drawing
  the trails under the pins.
- With no `zone` the map opens on the zone of the best place of the sort (rank 1, whatever the page). With no place the
  map opens as it would without `tab`, and the list shows "No gathering is recorded for your characters in this period."
- The page says what was open: a line "Mining, last 30 days, all characters, by gold per hour" with a link back to the
  earnings page on the same tab, period, character, sort and page. "Open in map" on the earnings page, on a place of a
  tab and of an item's detail, carries `tab`, `days`, `character`, `sort`, the list's `page` when it is past 1 and the
  place's `zone`, so the place keeps the rank it had on the earnings page.
- The query is `GatherPlaces` for one page of 10, ranked in SQL, selecting only the columns the list and the pins use.
  It is kept as every earnings read is, per scope, prices, kind, sort and page.

**Creatures.** A creature page marks where it was met with dots. Neither a sighting nor a kill records the creature's
position, so a dot is the nearest position the same character's path recorded within ten seconds of the sighting, else
the middle of the sighting's cell. A dot carries no time and no character. A creature met more than 600 times is drawn
as the same density surface instead (768 grid). The map opens on the dots' bounding box, never wider than a zone.

**The viewer** is the site's own canvas module, with no map library: tiles by zoom, drag and wheel and pinch to move,
plus and minus keys, a heat layer drawn as a density surface, paths as scarlet lines, death crosses, zone names from the dictionary at the zooms where they fit, and a link from a zone's name to its page. It
loads only the tiles in view. The wheel zooms towards the pointer and a double click zooms in twice as close (out with
Shift), both eased so the map glides; a notch of the wheel is 1.4 times. The wheel zooms a map, except one that lies behind a page head (a character page,
a zone page): there the wheel and a one-finger vertical swipe scroll the page, so a visitor is never stopped on the way
down. Clicking or dragging that map hands it the wheel until the pointer leaves it, and Ctrl or Command with the wheel
always zooms. Two fingers pinch and move it. Dungeons and other maps that are not on the world keep the plain sheet with their own
x, y.

## Hosting

Nothing here is deployed. See [HOSTING.md](HOSTING.md) for the options, their monthly cost and what the owner has to
decide and register.

## Ground rules for the code

Laravel code follows the IRIS house rules (`AGENTS.md`): controllers authorize, validate with a Form Request and call
one Action; Eloquent first; bounded jobs; short database-only transactions; UTC. No tests of any kind. Checks are
Pint, Larastan with the house rules, and the real app. PHP 8.5. Every dependency is the newest release that is at
least 7 days old.

Local development runs in wslc containers only ([DEV.md](../DEV.md)): the app, Horizon, PostgreSQL with TimescaleDB
and Redis, with a private database per worktree. Changes land through the owner's continuous flow with `ship`; there
are no pull requests and no CI. The license is GPL-3.0-only, as for the rest of Scarlet.

The landing page says what is true once uploading exists: Scarlet keeps the recording on the player's PC, and
uploading is optional and off until the player turns it on.
