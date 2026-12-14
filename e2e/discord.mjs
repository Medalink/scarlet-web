/**
 * Proof of the Discord webhooks (docs/DESIGN.md, "Discord webhooks") over the real app. A stand-in for Discord
 * (e2e/discord-capture.mjs) runs in the dev tools container and the app is told to allow it as a webhook address. The
 * lane signs in, links an install, adds a personal webhook on /account in a headless browser, then uploads invented
 * characters whose sessions hold a level 40 ding, a level 50 ding that also earns a Legendary Summit, a faster second
 * run of a dungeon and a hardcore death, and one character made private first. Two more characters must post nothing:
 * one played two hours ago, before the webhook's `created_at` (backdated one hour), and one whose first sync holds a
 * level 50 earned five days ago. It reads what the stand-in received.
 *
 *   SCARLET_DISCORD_LOCAL_ORIGIN=http://<tools container>:8791 on the server, then
 *   node e2e/discord.mjs --url http://127.0.0.1:8540 --tools <tools container> [--db <database>]
 *
 * The server needs the development sign-in and the lane's rate limits (DEV.md). It removes what it uploaded again.
 */

import { spawn, spawnSync } from "node:child_process";
import crypto from "node:crypto";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { Browser, browserCommand } from "./cdp.mjs";
import { InstallClient, xorDigest } from "./client.mjs";
import { linkToAccount, signIn } from "./checks/pages.mjs";
import { Http, Jar, expectStatus, sleep, waitFollowingProgress } from "./support.mjs";

const args = Object.fromEntries(process.argv.slice(2).reduce((pairs, word, at, all) => (word.startsWith("--") ? [...pairs, [word.slice(2), all[at + 1]]] : pairs), []));
const BASE = args.url ?? "http://127.0.0.1:8540";
const TOOLS = args.tools ?? "scarlet-web-wt-lead3-hooks";
const PORT = 8791;
const CAPTURE = "/tmp/discord-capture.ndjson";
const ORIGIN = `http://${TOOLS}:${PORT}`;
const ID = "112233445566778899";
const PERSONAL_TOKEN = "personalTokenAbCdEf0123456789";
const GUILD_TOKEN = "guildgoneTokenAbCdEf0123456789";
const PERSONAL_URL = `${ORIGIN}/api/webhooks/${ID}/${PERSONAL_TOKEN}`;
const GUILD_URL = `${ORIGIN}/api/webhooks/${ID}/${GUILD_TOKEN}`;
const DISCORD_POLL_MS = 1000;

const HOUR = 3_600;
const DAY = 24 * HOUR;
const now = Math.floor(Date.now() / 1000);
const DEADMINES = 36;
const open = [60_000, "Z", "", DEADMINES, "party", 1, "The Deadmines", ""];
const leave = (at) => [at, "Z", 1429, 0, "none", 0, "Elwynn Forest", "Northshire Valley"];
const begin = (cls, race, level) => [[0, "S", "1.15.8", cls, race, level, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 300, 1400, 120, 60], leave(1000)];

const CHARACTERS = {
  "Ember-Keeper": [
    { start: now - 3 * HOUR, lines: [...begin("PRIEST", "Human", 39), open, [400_000, "B", 644, "Rhahk'Zor"], leave(900_000), [1_200_000, "ES"]] },
    { start: now - 420, lines: [...begin("PRIEST", "Human", 39), [30_000, "L", 40], open, [200_000, "B", 644, "Rhahk'Zor"], leave(260_000), [330_000, "ES"]] },
  ],
  "Ash-Walker": [{ start: now - 300, lines: [...begin("MAGE", "Gnome", 49), [30_000, "L", 50], [120_000, "ES"]] }],
  "Cinder-Vow": [{ start: now - 300, lines: [...begin("WARRIOR", "Human", 12), [500, "GR", 3, 1], [20_000, "D"], [90_000, "ES"]] }],
  "Hidden-Veil": [
    { start: now - 2 * HOUR, lines: [...begin("ROGUE", "Dwarf", 38), [60_000, "ES"]] },
    { start: now - 300, lines: [...begin("ROGUE", "Dwarf", 39), [30_000, "L", 40], [120_000, "ES"]], later: true },
  ],
  "Old-Echo": [{ start: now - 2 * HOUR, lines: [...begin("MAGE", "Gnome", 49), [30_000, "L", 50], [120_000, "ES"]] }],
  "Dusk-Warden": [
    { start: now - 5 * DAY, lines: [...begin("ROGUE", "Dwarf", 49), [30_000, "L", 50], [120_000, "ES"]] },
    { start: now - 120, lines: [...begin("ROGUE", "Dwarf", 50), [60_000, "ES"]] },
  ],
};
const BEFORE_OPT_IN = ["Old-Echo", "Dusk-Warden"];

const GROUP_OF = { S: "core", Z: "core", ES: "core", L: "core", GR: "core", B: "combat", D: "combat", K: "combat" };
const GROUP_ORDER = ["core", "combat"];
const ZERO_DIGEST = "0".repeat(64);

const results = [];
const check = (name, ok, detail = "") => {
  results.push(ok);
  console.log(`${ok ? "ok  " : "FAIL"} ${name}${ok ? "" : `\n     ${detail}`}`);
};

const partsOf = (character, { start, lines }) => {
  const byGroup = new Map();
  for (const [at, code, ...fields] of lines) {
    if (!byGroup.has(GROUP_OF[code])) byGroup.set(GROUP_OF[code], []);
    byGroup.get(GROUP_OF[code]).push({ at, text: [code, ...fields].join("\t") });
  }
  return GROUP_ORDER.filter((group) => byGroup.has(group)).map((group) => {
    let before = 0;
    const rows = byGroup.get(group).sort((a, b) => a.at - b.at).map(({ at, text }) => {
      const row = `${at - before}\t${text}`;
      before = at;
      return row;
    });
    const text = [["scarlet-part", 1, character, start, group].join("\t"), ...rows].join("\n") + "\n";
    return { group, text, id: crypto.createHash("sha256").update(text).digest("hex"), lines: rows.length, raw_bytes: Buffer.byteLength(text), session: start };
  });
};

async function upload(client, character, sessions) {
  const parts = sessions.flatMap((session) => partsOf(character, session));
  const groups = [...new Set(parts.map((part) => part.group))].sort();
  expectStatus(await client.sync(character, groups, parts.length, ZERO_DIGEST), 200, `sync of ${character}`);
  const need = (await client.manifest(character, groups, parts.map(({ text, ...part }) => part))).json?.need ?? [];
  const wanted = parts.filter((part) => need.includes(part.id)).map((part) => part.text);
  if (wanted.length > 0) expectStatus(await client.parts(wanted), 200, `parts of ${character}`);
  expectStatus(await client.sync(character, groups, parts.length, xorDigest(parts.map((part) => part.id))), 200, `last sync of ${character}`);
}

async function decoded(client, names) {
  await waitFollowingProgress(`${names.join(", ")} decoding`, {
    pollMs: DISCORD_POLL_MS,
    probe: async () => {
      const seen = (await client.status()).json?.characters ?? [];
      const mine = seen.filter((one) => names.includes(one.name));
      const done = names.every((name) => mine.some((one) => one.name === name && one.sessions_waiting === 0 && one.sessions > 0));
      return { settled: done, state: mine };
    },
  });
}

const inTools = (...command) => spawnSync("bash", ["bin/run", ...command], { encoding: "utf8", cwd: path.resolve(import.meta.dirname, "..") });
const tinker = (code) => inTools("php", "artisan", "tinker", `--execute=${code}`).stdout.trim();
const received = () => inTools("cat", CAPTURE).stdout.split("\n").filter(Boolean).map((line) => JSON.parse(line));
const embedOf = (post) => post.body.embeds[0];
const fieldsOf = (post) => Object.fromEntries((embedOf(post).fields ?? []).map((field) => [field.name, field.value]));

async function settled(count, what) {
  await waitFollowingProgress(`${what}: the stand-in receiving posts`, {
    pollMs: DISCORD_POLL_MS,
    probe: async () => {
      const got = received().length;
      return { settled: got >= count, state: got };
    },
  });
}

async function legendaryCounted(names) {
  const list = names.map((name) => `'${name}'`).join(",");
  await waitFollowingProgress(`the Legendary tier of ${names.join(", ")}`, {
    pollMs: DISCORD_POLL_MS,
    probe: async () => {
      const counted = Number(tinker(`echo DB::table('feat_events')->join('characters', 'characters.id', '=', 'feat_events.character_id')->whereIn('characters.name', [${list}])->where('feat_events.tier', '>=', 4)->distinct()->count('characters.id');`));
      return { settled: counted >= names.length, state: counted };
    },
  });
}

async function addWebhook(tab, scope, url) {
  await tab.evaluate(`(() => {
    const form = document.querySelector("#discord-${scope}");
    const input = form.querySelector("input[type=text]");
    input.value = ${JSON.stringify(url)};
    input.dispatchEvent(new Event("input", { bubbles: true }));
    form.querySelectorAll("input[type=checkbox]").forEach((box) => { if (!box.checked) box.click(); });
    form.requestSubmit();
  })()`);
  await tab.until(`document.querySelector("#discord-${scope}")?.textContent.includes("Saved.")`, 10_000, `the ${scope} webhook was not saved`);
}

const press = (tab, scope, label) => tab.evaluate(`[...document.querySelectorAll("#discord-${scope} button")].find((button) => button.textContent.trim() === ${JSON.stringify(label)}).click()`);

async function main() {
  inTools("rm", "-f", CAPTURE);
  const server = spawn("bash", ["bin/run", "node", "e2e/discord-capture.mjs", String(PORT), CAPTURE], { cwd: path.resolve(import.meta.dirname, ".."), stdio: "ignore", windowsHide: true });
  const scratch = fs.mkdtempSync(path.join(os.tmpdir(), "scarlet-web-e2e-discord-"));
  let browser = null;
  try {
    await sleep(2000);
    const http = new Http(BASE);
    const jar = new Jar();
    const client = new InstallClient(BASE, "scarlet-web e2e discord install", http.fetch);
    expectStatus(await client.register(), 201, "register");
    await signIn(http, jar);
    await linkToAccount(http, jar, client);

    browser = await Browser.start(scratch, browserCommand(args.browser));
    const tab = await browser.open(`${BASE}/account`, { width: 1280, height: 1800, cookies: jar.entries() });
    await tab.until(`document.querySelector("#discord-personal") !== null`, 10_000, "/account has no Discord section");

    await addWebhook(tab, "personal", PERSONAL_URL);
    tinker(`DB::table('discord_webhooks')->where('scope', 'personal')->update(['created_at' => now()->subHour()]);`);
    const shown = await tab.evaluate(`document.querySelector("#discord-personal").textContent`);
    check("the saved address is shown with its token hidden", shown.includes(`/api/webhooks/${ID}/`) && !shown.includes(PERSONAL_TOKEN), shown.replace(/\s+/g, " ").slice(0, 200));
    const page = await tab.evaluate("document.documentElement.outerHTML");
    check("the page never carries the token", !page.includes(PERSONAL_TOKEN));
    const stored = tinker(`echo DB::table('discord_webhooks')->value('url');`);
    check("the stored address is encrypted", stored !== "" && !stored.includes(PERSONAL_TOKEN) && !stored.includes(ORIGIN), stored.slice(0, 80));

    await press(tab, "personal", "Send test");
    await settled(1, "the test post");
    const test = received()[0];
    check("Send test posts one embed with the Scarlet colour and no mentions", test.status === 204 && embedOf(test).color === 0xff2d55 && JSON.stringify(test.body.allowed_mentions) === JSON.stringify({ parse: [] }), JSON.stringify(test.body));

    await upload(client, "Hidden-Veil", CHARACTERS["Hidden-Veil"].filter((session) => !session.later));
    await decoded(client, ["Hidden-Veil"]);
    console.log(`private: ${tinker(`echo DB::table('characters')->where('name','Hidden-Veil')->update(['is_public'=>false]);`)} character`);
    const names = ["Hidden-Veil", "Ember-Keeper", "Ash-Walker", "Cinder-Vow", ...BEFORE_OPT_IN];
    for (const name of names) await upload(client, name, CHARACTERS[name]);
    await decoded(client, names);
    await settled(6, "level 40, level 50, Summit, dungeon best and hardcore death");
    await legendaryCounted(BEFORE_OPT_IN);
    await sleep(8000);

    const posts = received().slice(1);
    const titled = (name) => posts.filter((post) => embedOf(post).title.includes(name));
    console.log(JSON.stringify(posts.map((post) => post.body), null, 1));
    check("5 facts posted, one each, and nothing for the private character", posts.length === 5 && titled("Hidden-Veil").length === 0, posts.map((post) => embedOf(post).title).join(" | "));
    const level40 = titled("Ember-Keeper").find((post) => /40/.test(embedOf(post).title) && !/Deadmines/.test(embedOf(post).title));
    const dungeon = titled("Ember-Keeper").find((post) => /Deadmines/.test(embedOf(post).title));
    check("Ember-Keeper posts level 40 and a Deadmines best that beat 840 s with 270 s", level40 !== undefined && dungeon !== undefined && fieldsOf(dungeon).Time !== undefined, JSON.stringify(dungeon?.body));
    check("Ash-Walker posts level 50 and a Legendary Summit", titled("Ash-Walker").length === 2 && titled("Ash-Walker").some((post) => /Legendary/.test(JSON.stringify(post.body))), JSON.stringify(titled("Ash-Walker").map((post) => post.body)));
    check("Cinder-Vow posts a hardcore death", titled("Cinder-Vow").length === 1 && /died|death/i.test(embedOf(titled("Cinder-Vow")[0]).title), JSON.stringify(titled("Cinder-Vow").map((post) => post.body)));
    check("Old-Echo played before the webhook was added: its level 50 and Legendary tier post nothing", titled("Old-Echo").length === 0, JSON.stringify(titled("Old-Echo").map((post) => post.body)));
    check("Dusk-Warden's first sync holds a Legendary tier earned five days ago: no feat posts", titled("Dusk-Warden").length === 0, JSON.stringify(titled("Dusk-Warden").map((post) => post.body)));
    check("every embed links to the public page of its character", posts.every((post) => embedOf(post).url.includes(`/c/${embedOf(post).title.match(/[A-Z][a-z]+-[A-Z][a-z]+/)?.[0]}`)), posts.map((post) => embedOf(post).url).join(" "));

    const before = received().length;
    console.log(tinker(`foreach (['Ember-Keeper' => 'level 40 session', 'Ash-Walker' => 'level 50 session'] as $name => $what) { $c = App\\Models\\Character::where('name', $name)->firstOrFail(); $s = DB::table('sessions')->where('character_id', $c->id)->orderByDesc('session_start')->value('session_start'); app(App\\Actions\\Ingest\\DecodeSession::class)->handle($c->id, (int) $s); echo $name.' decoded again'.PHP_EOL; }`));
    await sleep(10_000);
    check("decoding the sessions again posts nothing more", received().length === before, `${received().length} posts, expected ${before}`);
    check("the ledger holds one posted row for each fact", tinker(`echo DB::table('discord_posts')->whereNotNull('posted_at')->count().'/'.DB::table('discord_posts')->count();`) === "5/5", tinker(`echo DB::table('discord_posts')->count();`));

    await addWebhook(tab, "guild", GUILD_URL);
    await press(tab, "guild", "Send test");
    await tab.until(`document.querySelector("#discord-guild")?.textContent.includes("Disabled")`, 10_000, "the guild webhook did not show Disabled");
    const guild = await tab.evaluate(`document.querySelector("#discord-guild").textContent.replace(/\\s+/g, " ")`);
    check("a 404 from Discord disables the webhook and /account says so", /Disabled: Discord no longer accepts this webhook \(404\)/.test(guild), guild);
    await tab.navigate(`${BASE}/account`);
    check("the disabled webhook stays disabled after a reload", await tab.evaluate(`document.querySelector("#discord-guild").textContent.includes("Disabled")`));
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload");
  } finally {
    await browser?.stop();
    server.kill();
    inTools("pkill", "-f", "discord-capture.mjs");
    fs.rmSync(scratch, { recursive: true, force: true });
  }
}

try {
  await main();
} catch (error) {
  check("the lane ran", false, error.stack ?? String(error));
}
console.log(`discord: ${results.length} checks, ${results.filter((ok) => !ok).length} failed`);
process.exit(results.every(Boolean) ? 0 : 1);
