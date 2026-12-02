# Page comps

The design of every page of the web app, as static HTML with invented names and numbers. Open a file in a browser.
A page is built from its comp and reviewed against it: same markup classes, same order of modules, same copy style.

- `assets/site.css` is the Scarlet website's stylesheet, unchanged. `assets/app.css` is what the app pages add.
  Both ship in the app as they are; page work adds rules to `app.css` and never restyles a class `site.css` owns.
- `assets/comp.js` draws the charts with invented numbers. It is the spec for the chart module: the same marks
  (hairline grid, mono axis labels, a scarlet median line with a band for the middle half, white for a second
  series, the heat palette) drawn from API data. `assets/map.js` is the site's map drawing.
- `build.mjs` writes the HTML files: `node docs/comps/build.mjs docs/comps`.

| Comp | Page |
| --- | --- |
| `stats.html` | `/stats` and, with a ruleset chosen in the filters, `/rulesets/{slug}` |
| `camps.html` | `/camps`. The head is a still: the page draws the game's campfire, tent and chair there, and the comp holds no game art |
| `fishing.html` | `/professions/{slug}` for the four gathering professions. The comp is Fishing; Herbalism, Mining and Skinning use the same modules with their own words (a pick, a strike, a skin) and leave out the modules that are fishing only. The head is a still: the page draws the profession's scene there |
| `cooking.html` | `/professions/{slug}` for the eight crafting professions. The comp is Cooking; the others use the same modules and leave out the ones they have no rows for. The head is a still, and there is no map module |
| `professions.html` | `/professions?scope=mine`, the All tab: the signed-in player's earnings across professions. Head with the scope switch, a character pick and a period segment, the price line crediting AHledger, the profession tabs ordered by what each made, six figures, the highlight cards, professions ranked by what they made, characters by worth, worth by day and the items table |
| `professions-mining.html` | The same page on a gathering tab (Herbalism, Skinning and Fishing use it too): places ranked by gold per hour, ten a page, beside a map that numbers the same ten, then the items table with the item detail (where you get it, market price for 30 days, by character) |
| `professions-cooking.html` | The same page on a crafting tab: worth crafted, reagent cost and profit, the note on crafts with no recipe on record, the items table with Cost and Profit columns and the reagents in the item detail. No places and no map |
| `professions-empty.html` | The same page when the player's uploads hold no gather or craft in the period |
| `rulesets.html` | `/rulesets` |
| `leaderboards.html` | `/leaderboards` |
| `search.html` | `/search` |
| `character.html` | `/c/{name}`: the head, the owner's bar and the two modules the web app adds, the Gear section right under the owner's bar (19 slots around a centre; tooltips open on hover, focus and tap; the comp holds no game art, so the icons are empty squares; it links `assets/gear.css`, a copy of `resources/css/gear.css`), and, above "This week", the class band that links to `/c/{name}/{class}`. The rest is the site's `character.html` as it is |
| `class.html` | `/c/{name}/{class}`. The comp is the Warlock; every class uses the same modules with its own figures. The head is a still and the comp holds no game art. This comp links the shipped sheets (`resources/css/site.css`, `app.css`, `game.css`) and `assets/class.css`, which is what the page adds to them. `/design/class` renders it from the page object; `/design/class-rogue` and `/design/class-shaman` have no comp and draw the Rogue and Shaman mocks the same way |
| `creature.html`, `item.html`, `zone.html`, `quest.html` | the result pages |
| `dungeons.html`, `dungeon.html` | `/dungeons`, the cards of every dungeon and raid, and `/dungeons/{instance}`, one dungeon. The comp draws the floor as a dark sheet with the boss pins; the built page draws the floor picture and the kill-place dots from DESIGN.md "Dungeons". This comp links `resources/css/dungeons.css` |
| `loot.html`, `object.html`, `container.html` | `/loot`, the loot index, `/objects/{id}`, and the What it holds module of a container item |
| `market-farming.html` | `/market/farming`: sources ranked by gold an hour from players' solo loot, with the kind segment, the ruleset, server, level and faction filters, the sort, the minimum-sample note and the AHledger credit. A row whose worth was capped by what the market sells says so |
| `market-crafting.html` | `/market/crafting`: every recipe with an output, worth, cost, profit, margin, sold a day and a 7 day line, sortable by profit, margin and sold a day. An uncosted recipe shows – and is listed last. The "Recipes my characters crafted" segment is the signed-in view of the same page, private and noindex |
| `world.html` | `/map`, the world map. The comp draws the invented sheet; the built page draws the tile pyramid of DESIGN.md "Maps" |
| `account.html` | `/account` |
| `account-sessions.html` | `/account/sessions`: the account's runs as band cards, the first one the taller hero. The comp draws an invented sheet with the route on it and holds no map art; it links `assets/sessions.css`, what the page adds to the shipped sheets |
| `login.html`, `link.html` | `/login`, `/link` |
| `developers.html` | `/developers` |
| `admin.html` | `/admin`, the operator's overview: totals, 90 days of growth and what the characters are. The four admin pages share the segmented nav in the page head, and no other account can open them |
| `admin-api.html` | `/admin/api`: requests that reached the origin over 30 days, and the addresses, accounts, installs and characters behind them |
| `admin-database.html` | `/admin/database`: sizes, hypertables, jobs, index use and vacuum, read from the PostgreSQL and TimescaleDB catalogs. The bar in Size by table is the stack bar inside a table cell |
| `admin-ingest.html` | `/admin/ingest`: parts from upload to decoded session. The chart by sharing group is the chart module's stacked bars, with five groups and Other |

Rules that hold on every page: one `h1` naming the thing; a line of facts under it; the figure strip; then modules on
the 12-column sheet divided by hairlines. Headings say what the chart shows. No helper text that restates a heading.
A bucket with too few characters says "Too few characters" in place of a number. Empty modules say what is missing.
The landing page says uploading is optional and off until the player turns it on.
