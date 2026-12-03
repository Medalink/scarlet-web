/**
 * Item icons learned from Blizzard's item media (docs/DESIGN.md, Battle.net game data, Item icons), against the stand-in
 * for Blizzard (e2e/bnet-stub.mjs). One invented character wears three invented items: one whose icon the art store does
 * not hold, one whose icon file it does (the check puts a png of that name in the art store), and one the stand-in answers
 * with a 404. Without a client id nothing is asked; with one, the icons are learned, served and cached by address, and a
 * miss is not asked again until its date is due.
 *
 * The queue runs in the artisan process (QUEUE_CONNECTION=sync), so a queued job has finished when the command returns. The
 * check removes the rows, the copies and the art file it made, and the rows any other run of the learn step made meanwhile.
 */

import { CLIENT_ID, CLIENT_SECRET, ICON_ITEMS, JPG, PNG } from "../bnet-stub.mjs";
import { runner } from "../market-seed.mjs";
import { artisanWith, expect, expectEqual, startStub } from "./bnet.mjs";

const WALKER = "icon-walker";
const ICON_ITEM_IDS = Object.values(ICON_ITEMS);
const LEARNED = String.raw`\App\Support\LearnedItemIcons`;
const ICONS = String.raw`\App\Support\ItemIcons`;
const MODEL = String.raw`\App\Models\BnetItemIcon`;
const LEARN = String.raw`\App\Actions\Battlenet\LearnItemIcons`;
const MAX_RUNS = 12;

export async function learnedItemIconsAreServedAndMissesWait(ctx) {
  const run = runner();
  const q = (statement) => run(statement).trim();
  const php = (code) => artisanWith({}, "tinker", `--execute=${code}`).trim();
  const stub = await startStub();
  const live = {
    BATTLENET_CLIENT_ID: CLIENT_ID,
    BATTLENET_CLIENT_SECRET: CLIENT_SECRET,
    SCARLET_BATTLENET_API_URL: stub.origin,
    SCARLET_BATTLENET_OAUTH_URL: `${stub.origin}/token`,
    SCARLET_BATTLENET_RENDER_ORIGIN: stub.origin,
    SCARLET_BATTLENET_REGION: "us",
    QUEUE_CONNECTION: "sync",
  };
  const withoutClient = { ...live, BATTLENET_CLIENT_ID: "", BATTLENET_CLIENT_SECRET: "" };
  const learn = (settings = live) => artisanWith(settings, "battlenet:item-icons", "--limit=30");
  const forgetPause = () => artisanWith({}, "cache:forget", "battlenet:pause");
  const mediaRequests = (itemId) => stub.requests().filter((entry) => entry.path === `/data/wow/media/item/${itemId}`).length;
  const anyMediaRequest = () => stub.requests().filter((entry) => entry.path.startsWith("/data/wow/media/")).length;
  const rows = () => q(`select string_agg(item_id || ',' || coalesce(file_id::text, 'none') || ',' || (url is not null) || ',' || (next_at is not null), ' ' order by item_id) from bnet_item_icons where item_id in (${ICON_ITEM_IDS.join(", ")})`);
  const addresses = () => JSON.parse(php(`$c = '${ICONS}'; echo json_encode($c::icons([${ICON_ITEM_IDS.join(", ")}]));`));
  const artFile = (action) => php(`$c = '${ICONS}'; $path = $c::path('icons/${ICON_ITEMS.art}.png'); ${action}`);
  const started = q("select now() - interval '1 second'");

  const clean = () => {
    php(`$m = '${MODEL}'; $l = '${LEARNED}'; foreach ($m::query()->where('checked_at', '>=', '${started}')->orWhereIn('item_id', [${ICON_ITEM_IDS.join(", ")}])->get() as $row) { Cache::forget($l::cacheKey($row->item_id)); if ($row->url !== null) { foreach (['png', 'jpg'] as $e) { Storage::disk('renders')->delete($l::path($row->file_id, $e)); } } $row->delete(); } echo 'cleaned';`);
    artFile(`Storage::disk('maps')->delete($path); if (Storage::disk('maps')->allFiles('items') === []) { Storage::disk('maps')->deleteDirectory('items'); } echo 'cleaned';`);
    run(`delete from bnet_characters where name_key = '${WALKER}'`);
  };

  clean();
  try {
    forgetPause();
    const worn = JSON.stringify(ICON_ITEM_IDS.map((item, slot) => ({ item, slot: `SLOT${slot}`, quality: "EPIC", durability: 90 })));
    run(`insert into bnet_characters (region, name_key, name, tier) values ('us', '${WALKER}', 'Icon-Walker', 3); insert into bnet_character_sections (character_id, section, body, fetched_at) select id, 1, '${worn}'::jsonb, now() from bnet_characters where name_key = '${WALKER}'`);
    artFile(`Storage::disk('maps')->put($path, base64_decode('${PNG.toString("base64")}')); echo 'put';`);

    learn(withoutClient);
    expectEqual(artisanWith(withoutClient, "tinker", `--execute=$c = '${LEARN}'; echo app($c)->handle(30);`).trim(), 0, "the learn step asks for nothing and returns 0");
    expectEqual(anyMediaRequest(), 0, "without a client id the item media is never asked");
    expectEqual(q(`select count(*) from bnet_item_icons where item_id in (${ICON_ITEM_IDS.join(", ")})`), 0, "without a client id no row is made");

    let runs = 0;
    while (q(`select count(*) from bnet_item_icons where item_id in (${ICON_ITEM_IDS.join(", ")})`) !== "3") {
      expect(runs++ < MAX_RUNS, `the three invented items were not asked for in ${MAX_RUNS} runs of ${"battlenet:item-icons"}`);
      learn();
    }
    const media = stub.requests().filter((entry) => entry.path.startsWith("/data/wow/media/item/"));
    expect(media.every((entry) => entry.headers["battlenet-namespace"] === "static-forever-us" && entry.headers.authorization === "Bearer e2e-token"), "every item media request carries the static namespace and the bearer token");
    const { learned, art, missing } = ICON_ITEMS;
    expectEqual(rows(), `${learned},${learned},true,false ${art},${art},false,false ${missing},none,false,true`, "a learned item keeps its file and the address it was copied from, an item whose file the art store holds keeps only the file, and a 404 is a miss with a date");
    expectEqual(q(`select round(extract(epoch from next_at - checked_at) / 86400) from bnet_item_icons where item_id = ${missing}`), 7, "a miss is asked for again in 7 days");
    expectEqual(`${mediaRequests(learned)},${mediaRequests(art)},${mediaRequests(missing)}`, "1,1,1", "each item was asked for once");

    const address = addresses();
    expectEqual(address[learned], `/game-art/icons/${learned}.jpg`, "a learned icon the art store lacks is served from the site's own copy");
    expectEqual(address[art], `/item-icons/${art}.png`, "a learned icon the art store holds is served as the art's own icon");
    expectEqual(address[missing], null, "a miss has no icon address");

    const copy = await fetch(`${ctx.base}${address[learned]}`);
    expect(copy.status === 200 && copy.headers.get("content-type") === "image/jpeg" && Buffer.from(await copy.arrayBuffer()).equals(JPG), "the route serves the stored copy as a jpeg");
    expectEqual(copy.headers.get("cache-control").split(", ").sort().join(", "), "immutable, max-age=31536000, public", "a learned copy is cached for a year");
    const own = await fetch(`${ctx.base}${address[art]}`);
    expect(own.status === 200 && own.headers.get("content-type") === "image/png" && Buffer.from(await own.arrayBuffer()).equals(PNG), "the art's own route serves the file of a learned item");
    for (const bad of [`${learned}.png`, `${missing}.jpg`, `${learned}.gif`, "x.jpg", `${learned}.jpg.php`, `..%2F${learned}.jpg`]) {
      expectEqual((await fetch(`${ctx.base}/game-art/icons/${bad}`)).status, 404, `/game-art/icons/${bad} is not an icon`);
    }
    expectEqual((await fetch(`${ctx.base}/item-icons/item/${learned}.png`)).status, 404, "the by-item address stays on the art map alone");

    learn();
    expectEqual(`${mediaRequests(learned)},${mediaRequests(art)},${mediaRequests(missing)}`, "1,1,1", "a learned item and a miss that is not due are not asked for again");
    run(`update bnet_item_icons set next_at = now() - interval '1 minute' where item_id = ${missing}`);
    learn();
    expectEqual(`${mediaRequests(learned)},${mediaRequests(art)},${mediaRequests(missing)}`, "1,1,2", "a miss that is due is asked for again");
    expectEqual(rows().split(" ").at(-1), `${missing},none,false,true`, "and is still a miss with a new date");

    php(`$l = '${LEARNED}'; Storage::disk('renders')->delete($l::path(${learned}, 'jpg')); echo 'lost';`);
    learn();
    expectEqual(mediaRequests(learned), 2, "an item whose copy is gone is asked for again");
    expectEqual(php(`$l = '${LEARNED}'; echo Storage::disk('renders')->exists($l::path(${learned}, 'jpg')) ? 'yes' : 'no';`), "yes", "and its copy is stored again");
  } finally {
    stub.close();
    clean();
  }
}
