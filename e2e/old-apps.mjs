// Drives the real companion CLIs of released app versions against the site, one run for each pairing of an app build
// with the recording of an addon era (e2e/old-apps/eras.json), and checks what the site did with each.
//
//   node e2e/old-apps/build-clis.mjs --app-repo <path> --out <clis> v1.0.0 v1.0.3 beta-head=<ref> ...
//   node e2e/old-apps.mjs --url http://127.0.0.1:<port> --clis <clis> --app-repo <path>
//        [--apps a,b] [--eras x,y] [--matched] [--concurrency 4] [--report <file>] [--scenario-ref <ref>]
//
// The recording is e2e/scenario.mjs of the app build labelled beta-head, or of --scenario-ref.
//
// The site must be one fresh database of its own with Horizon running (DEV.md, Old app versions). The database is read
// through E2E_PSQL, a JSON array of the command that runs psql against it (unaligned output), or psql with the DB_ settings.
// Each run uses an install identity of its own in the Windows credential store, deleted at the end of the run, and
// invented names made of random letters. Exits 1 when a run fails.
import { execFileSync, spawn } from "node:child_process";
import crypto from "node:crypto";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import zlib from "node:zlib";
import { InstallClient } from "./client.mjs";

const repo = path.resolve(import.meta.dirname, "..");
const MATCHED = { "v0.4.0-beta.3": "0.4.0-beta.3", "v0.4.0-beta.4": "0.4.0-beta.4", "v1.0.0": "1.0.0", "v1.0.1": "1.0.1", "v1.0.2": "1.0.3", "v1.0.3": "1.0.3", "beta-head": "beta-head", main: "beta-head" };
const FORBIDDEN_PORTS = ["8471", "8493"];
const DECODE_MS = 150_000;
const PAGE_MS = 60_000;
const COMMAND_MS = 240_000;
const GROUP_REMOVED = "loot";
const CHARACTERS = 3;

class Abort extends Error {}

function usage(message) {
  console.error(`${message}\nusage: node e2e/old-apps.mjs --url http://127.0.0.1:<port> --clis <folder> --app-repo <path> [--apps a,b] [--eras x,y] [--matched] [--concurrency 4] [--report <file>]`);
  process.exit(2);
}

const options = {};
for (let i = 2; i < process.argv.length; i += 1) {
  const word = process.argv[i];
  if (!word.startsWith("--")) usage(`unexpected ${word}`);
  const next = process.argv[i + 1];
  options[word.slice(2)] = next === undefined || next.startsWith("--") ? true : (i += 1, next);
}
if (process.platform !== "win32") usage("the old command lines keep their install key in the Windows credential store, so this runs on Windows only");
const base = new URL(options.url ?? process.env.E2E_URL ?? usage("no --url"));
if (!["127.0.0.1", "localhost", "[::1]"].includes(base.hostname)) usage(`${base.host} is not a local address`);
if (FORBIDDEN_PORTS.includes(base.port)) usage(`port ${base.port} belongs to someone else's review`);
if (!options.clis || !options["app-repo"]) usage("--clis and --app-repo are required");

const runTag = crypto.randomBytes(3).toString("hex");
const scratch = path.join(os.tmpdir(), `old-apps-${runTag}`);
if (/^c:/i.test(scratch)) usage(`${scratch} is on C:; set TEMP to a folder on E:`);
const credentialPrefix = `oldapps-e2e-${runTag}-`;
const eras = JSON.parse(fs.readFileSync(path.join(import.meta.dirname, "old-apps", "eras.json"), "utf8")).eras;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const letters = (n) => Array.from(crypto.randomBytes(n), (byte) => "abcdefghijklmnopqrstuvwxyz"[byte % 26]).join("");
const capital = (word) => word[0].toUpperCase() + word.slice(1);
const quote = (text) => text.replaceAll("'", "''");

function database() {
  const given = process.env.E2E_PSQL ? JSON.parse(process.env.E2E_PSQL) : ["psql", "-h", process.env.DB_HOST, "-p", process.env.DB_PORT, "-U", process.env.DB_USERNAME, "-d", process.env.DB_DATABASE, "-At"];
  const run = (statement) => execFileSync(given[0], [...given.slice(1), "-v", "ON_ERROR_STOP=1", "-c", statement], { encoding: "utf8", maxBuffer: 64 << 20 });
  const read = (query) => JSON.parse(run(`select coalesce(jsonb_agg(t), '[]'::jsonb) from (${query}) t`).trim());
  read.write = run;
  return read;
}

function command(file, args, { env = process.env, cwd = scratch, timeout = COMMAND_MS } = {}) {
  return new Promise((resolve) => {
    const child = spawn(file, args, { env, cwd, stdio: ["ignore", "pipe", "pipe"] });
    let out = "";
    child.stdout.on("data", (chunk) => (out += chunk));
    child.stderr.on("data", (chunk) => (out += chunk));
    const timer = setTimeout(() => child.kill(), timeout);
    child.once("error", (error) => resolve({ code: -1, out: String(error) }));
    child.once("close", (code) => {
      clearTimeout(timer);
      resolve({ code, out });
    });
  });
}

const HIT = /^\s+(GET|POST|PUT|DELETE)\s+(\S+)\s+(\d{3})\s/;

function hitsOf(out) {
  return out.split("\n").flatMap((line) => {
    const match = HIT.exec(line);
    return match ? [{ method: match[1], path: match[2], status: Number(match[3]) }] : [];
  });
}

function refusals(hits) {
  return hits.filter((hit, index) => {
    if (hit.status < 400) return false;
    const again = hits.slice(index + 1).find((next) => next.method === hit.method && next.path === hit.path);
    return !(hit.status === 401 && again && again.status < 300);
  });
}

const describe = (hits) => hits.map((hit) => `${hit.method} ${hit.path} ${hit.status}`).join(", ");

async function waitFor(read, ms) {
  const end = Date.now() + ms;
  let last;
  for (;;) {
    last = await read();
    if (last.ok || Date.now() > end) return last;
    await sleep(1000);
  }
}

async function precheck(sql) {
  const name = sql("select current_database() as name")[0].name;
  if (!/^scarlet_(e2e|oldapps)/.test(name)) throw new Abort(`${name} is not a database made for this run; it must start with scarlet_e2e or scarlet_oldapps`);
  const keys = fs.readFileSync(path.join(repo, "docs", "groups.tsv"), "utf8").split("\n").map((line) => line.split("\t")[0]).filter((key) => key && key !== "key" && key !== "none" && !key.startsWith("#"));
  const client = new InstallClient(base.origin, `old-apps-precheck-${runTag}`);
  await client.register();
  const answer = await client.sync(`${capital(letters(5))}-${capital(letters(6))}`, keys, 0, "0".repeat(64));
  await client.remove();
  if (answer.json?.error?.code === "unknown_group") throw new Abort(`the site does not know the group ${answer.json.error.group}: the decoder it runs is older than docs/groups.tsv, so rebuild part/ and restart the site`);
  if (answer.status >= 400) throw new Abort(`sync answered ${answer.status} for the precheck: ${answer.text.slice(0, 200)}`);
  return { name, keys };
}

function distinctBuilds(clis, wantedApps) {
  const builds = fs.readdirSync(clis).flatMap((label) => {
    const file = path.join(clis, label, "build.json");
    return fs.existsSync(file) ? [{ ...JSON.parse(fs.readFileSync(file, "utf8")), dir: path.join(clis, label) }] : [];
  });
  builds.sort((a, b) => a.order - b.order);
  const bySha = new Map();
  for (const build of builds) {
    if (wantedApps && !wantedApps.includes(build.label)) continue;
    const known = bySha.get(build.sha);
    if (known) known.labels.push(build.label);
    else bySha.set(build.sha, { ...build, labels: [build.label] });
  }
  return [...bySha.values()];
}

async function runPair(app, era, number, context) {
  const { sql, scenario } = context;
  const checks = [];
  const notes = [];
  const check = (group, name, ok, detail = "") => checks.push({ group, name, ok: Boolean(ok), detail: ok ? "" : String(detail) });
  const dir = path.join(scratch, `run-${number}`);
  const wow = path.join(dir, "wow");
  const out = path.join(dir, "out");
  const settings = path.join(dir, "settings.json");
  fs.mkdirSync(dir, { recursive: true });
  const names = Array.from({ length: CHARACTERS }, () => `${capital(letters(5))}-${capital(letters(6))}`);
  const env = { ...process.env, SCARLET_UPLOAD_CRED: `${credentialPrefix}${number}` };
  const cli = (...args) => command(path.join(app.dir, "scarlet.exe"), args, { env });
  const upload = (...args) => cli("upload", ...args, "--settings", settings, "--out", out);
  const url = base.origin;
  let expected;
  let installId = null;
  let deleted = false;

  const partRows = () => sql(`select c.name, count(*)::int as parts, count(p.decoded_at)::int as decoded, count(p.last_error)::int as errors, max(p.failed_attempts)::int as attempts from parts p join characters c on c.id = p.character_id where c.name in ('${names.map(quote).join("','")}') group by c.name order by c.name`);
  const characterRows = () => sql(`select c.name, c.level, c.sessions_decoded, i.id as install, i.client, i.account_id as install_account, i.linked_at, c.account_id as owner from characters c left join install_character ic on ic.character_id = c.id left join installs i on i.id = ic.install_id where c.name in ('${names.map(quote).join("','")}') order by c.name`);
  const retried = new Set();
  const settled = (parts, characters) => {
    const problems = [];
    for (const wanted of expected.characters) {
      const row = characters.find((candidate) => candidate.name === wanted.name);
      const held = parts.find((candidate) => candidate.name === wanted.name);
      if (!row) problems.push(`${wanted.name} has no row`);
      else if (row.level !== wanted.level) problems.push(`${wanted.name} is level ${row.level}, not ${wanted.level}`);
      else if (row.sessions_decoded !== wanted.sessions) problems.push(`${wanted.name} has ${row.sessions_decoded} decoded sessions, not ${wanted.sessions}`);
      if (!held) problems.push(`${wanted.name} has no parts`);
      else if (held.decoded !== held.parts) problems.push(`${wanted.name}: ${held.parts - held.decoded} of ${held.parts} parts are not decoded`);
      else if (held.errors > 0) problems.push(`${wanted.name}: last_error on ${held.errors} parts`);
      else if (held.attempts > 1) retried.add(`${wanted.name} took ${held.attempts} decode attempts`);
    }
    return problems;
  };
  const settle = () => waitFor(async () => {
    const problems = settled(partRows(), characterRows());
    return { ok: problems.length === 0, problems };
  }, DECODE_MS);

  try {
    const made = await command(process.execPath, [path.join(import.meta.dirname, "old-apps", "record.mjs"), "--scenario", scenario, "--era", era.id, "--out", wow, "--names", names.join(","), "--token", `er${letters(8)}`]);
    if (made.code !== 0) throw new Error(`record.mjs: ${made.out}`);
    expected = JSON.parse(made.out.trim().split("\n").at(-1));
    const dropped = Object.entries(expected.dropped).map(([code, count]) => `${code}x${count}`).join(" ");
    if (dropped) notes.push(`era drops ${dropped}`);

    const exported = await cli("export", "--wow", wow, "--out", out);
    const read = Object.fromEntries([...exported.out.matchAll(/^(\S+): \d+ chunks?, (\d+) events/gm)].map((match) => [match[1], Number(match[2])]));
    check("upload", "export reads the recording", exported.code === 0 && names.every((name) => read[name] > 0), `exit ${exported.code}: ${exported.out.trim().split("\n").slice(-3).join(" | ")}`);
    const lost = expected.characters.filter((c) => read[c.name] !== undefined && read[c.name] < c.lines).map((c) => `${c.lines - read[c.name]} of ${c.lines} lines`);
    if (lost.length > 0) notes.push(`export keeps fewer lines: ${lost.join(", ")}`);

    const enabled = await upload("set", "--enable", "--server", url);
    check("upload", "upload set --enable accepts the local address", enabled.code === 0 && /uploading is on/.test(enabled.out), enabled.out.trim());

    const first = await upload("sync");
    const firstHits = hitsOf(first.out);
    const registered = firstHits.find((hit) => hit.method === "POST" && hit.path === "/api/v1/installs");
    check("register", "POST /installs answered 201", registered?.status === 201, describe(firstHits.slice(0, 3)) || first.out.trim());
    const bad = refusals(firstHits);
    check("upload", "no 4xx in the first sync", bad.length === 0, describe(bad));
    check("upload", "manifest and parts accepted", ["/api/v1/upload/manifest", "/api/v1/upload/parts"].every((route) => firstHits.some((hit) => hit.path === route && hit.status === 200)), describe(firstHits));
    const verdicts = [...first.out.matchAll(/^character \d+: .*$/gm)].map((match) => match[0]);
    check("upload", "every character sent its parts", first.code === 0 && verdicts.length === CHARACTERS && verdicts.every((line) => /sent [1-9]\d* parts/.test(line) && !/failed|refused|left out/.test(line)), `exit ${first.code}: ${verdicts.join(" | ") || first.out.trim().split("\n").slice(-3).join(" | ")}`);
    check("upload", "the site dropped no group", !/the server removed|left out/.test(first.out), first.out.match(/.*(?:the server removed|left out).*/)?.[0]);

    const decoded = await settle();
    const rows = characterRows();
    installId = rows[0]?.install ?? null;
    check("register", "one install holds every character", installId !== null && rows.every((row) => row.install === installId), JSON.stringify(rows.map((row) => row.install)));
    check("register", "the install never linked an account and owns its characters alone", rows.length > 0 && rows.every((row) => row.install_account === null && row.linked_at === null && row.owner === null), JSON.stringify(rows.map((row) => [row.install_account, row.linked_at, row.owner])));
    notes.push(`client ${rows[0]?.client ?? "none"}`);
    check("decode", "every part decoded, no last_error, level and sessions right", decoded.ok, decoded.problems.join("; "));

    if (expected.errorLinesKept > 0) {
      const local = fs.existsSync(path.join(out, names[0], "scarlet.txt")) ? fs.readFileSync(path.join(out, names[0], "scarlet.txt"), "utf8") : "";
      const heard = local.split("\n").filter((line) => line.includes(expected.errorToken)).length;
      check("upload", "the app's own export read the ER lines", heard === expected.errorLinesKept, `${heard} of ${expected.errorLinesKept} lines in scarlet.txt`);
      const stored = sql(`select p.group_key, encode(p.body, 'hex') as body from parts p join characters c on c.id = p.character_id where c.name in ('${names.map(quote).join("','")}')`).map((row) => ({ group: row.group_key, text: zlib.zstdDecompressSync(Buffer.from(row.body, "hex")).toString("utf8") }));
      const holders = (code) => stored.filter((part) => new RegExp(`(^|\\n)\\d+\\t${code}\\t`).test(part.text)).length;
      notes.push(`stored parts with SV ${holders("SV")}, LE ${holders("LE")}`);
      const holding = stored.filter((part) => part.text.includes(expected.errorToken) || /(^|\n)\d+\tER\t/.test(part.text));
      check("upload", "no stored part holds an ER line", stored.length > 0 && holding.length === 0, `${holding.length} of ${stored.length} parts hold one (groups ${holding.map((part) => part.group).join(", ")})`);
      check("upload", "the stored parts carry the recording", stored.some((part) => part.group === "core" && part.text.includes(`\tS\t`) && part.text.includes(`\t${era.id}\t`)), `no core part names ${era.id} in its S line`);
    }

    const pages = await waitFor(async () => {
      const problems = [];
      for (const wanted of expected.characters) {
        const answer = await fetch(`${url}/c/${wanted.name}`).then(async (response) => ({ status: response.status, text: await response.text() }), (error) => ({ status: 0, text: String(error) }));
        const line = `Level ${wanted.level} ${wanted.race} ${wanted.class}`;
        if (answer.status !== 200) problems.push(`${wanted.name} page answered ${answer.status}`);
        else if (!answer.text.includes(line)) problems.push(`${wanted.name} page lacks "${line}" (${answer.text.match(/Level \d+ [A-Za-z ]+/)?.[0] ?? "no level"})`);
      }
      return { ok: problems.length === 0, problems };
    }, PAGE_MS);
    check("decode", "the character page shows the level", pages.ok, pages.problems.join("; "));

    const before = partRows();
    if (installId) sql.write(`update installs set origin = null, client = null, site_bound_at = null where id = '${quote(installId)}'`);
    await sleep(2500);
    const second = await upload("sync");
    const secondHits = hitsOf(second.out);
    const again = [...second.out.matchAll(/^character \d+: .*$/gm)].map((match) => match[0]);
    check("resync", "an install with origin, client and site_bound_at empty, as every install from before this release is, matches and sends nothing", second.code === 0 && again.length === CHARACTERS && again.every((line) => /nothing new/.test(line)), `exit ${second.code}: ${again.join(" | ") || second.out.trim()}`);
    check("resync", "no 4xx in the second sync", refusals(secondHits).length === 0, describe(refusals(secondHits)));
    check("resync", "the stored parts did not change", JSON.stringify(partRows()) === JSON.stringify(before), "the part rows differ");

    const status = await upload("status");
    const statusHits = hitsOf(status.out);
    check("routes", "status reads /installs/me and /upload/status", status.code === 0 && ["/api/v1/installs/me", "/api/v1/upload/status"].every((route) => statusHits.some((hit) => hit.path === route && hit.status === 200)) && /linked to an account: no/.test(status.out), `exit ${status.code}: ${describe(statusHits)}`);
    check("routes", "status counts every character on the site", (status.out.match(/server holds character/g) ?? []).length === CHARACTERS, status.out.trim().split("\n").slice(-4).join(" | "));
    const link = await upload("link");
    check("routes", "link-code answered", link.code === 0 && /^code \S+/m.test(link.out), `exit ${link.code}: ${link.out.trim()}`);
    const probe = await command(path.join(app.dir, "probe.exe"), [settings, out, names[0]], { env });
    const probed = probe.out.trim().split("\n").filter(Boolean).map((line) => line.split("\t"));
    check("routes", "the app's own routes answer (me, feats, feats seen, class page)", probe.code === 0 && probed.length > 0 && probed.every((line) => line[1] === "ok"), probed.filter((line) => line[1] !== "ok").map((line) => line.join(" ")).join("; ") || probe.out.trim());
    const feats = probed.find((line) => line[0] === "feats");
    if (feats) check("routes", "feats answer keeps its three keys", ["catalog", "characters", "account"].every((key) => feats[2].split(",").includes(key)), feats[2]);

    const total = (list) => list.reduce((sum, row) => sum + row.parts, 0);
    const held = total(partRows());
    const removed = await upload("remove-group", GROUP_REMOVED);
    check("routes", `remove-group ${GROUP_REMOVED}`, removed.code === 0 && refusals(hitsOf(removed.out)).length === 0, `exit ${removed.code}: ${removed.out.trim()}`);
    const left = total(partRows());
    check("routes", `the ${GROUP_REMOVED} parts are gone`, left <= held, `${left} parts after, ${held} before`);
    const restored = await upload("restore-group", GROUP_REMOVED);
    check("routes", `restore-group ${GROUP_REMOVED}`, restored.code === 0 && refusals(hitsOf(restored.out)).length === 0, `exit ${restored.code}: ${restored.out.trim()}`);
    await sleep(2500);
    const resent = await upload("sync");
    check("routes", "the next sync sends the group again", resent.code === 0 && refusals(hitsOf(resent.out)).length === 0, `exit ${resent.code}: ${resent.out.trim().split("\n").slice(-3).join(" | ")}`);
    const back = await settle();
    check("routes", "every part is back and decoded", back.ok && total(partRows()) === held, `${back.problems.join("; ")} ${total(partRows())} parts, not ${held}`);

    const erased = await upload("delete-all", "--yes");
    check("routes", "delete-all removes every character", erased.code === 0 && erased.out.includes(`removed ${CHARACTERS} characters`) && characterRows().length === 0, `exit ${erased.code}: ${erased.out.trim().split("\n")[0]}`);
    deleted = erased.code === 0;
  } catch (error) {
    check("run", "the run finished", false, error instanceof Error ? error.message : error);
  } finally {
    if (!deleted && fs.existsSync(settings)) await upload("delete-all", "--yes");
    await upload("forget-identity");
  }
  return { app: app.labels.join(" = "), sha: app.sha, era: era.id, checks, notes: [...notes, ...retried] };
}

async function removeCredentials() {
  const listed = await command("cmdkey", ["/list"]);
  const found = [...listed.out.matchAll(new RegExp(`target=(${credentialPrefix}\\S+)`, "g"))].map((match) => match[1]);
  for (const target of found) await command("cmdkey", [`/delete:${target}`]);
  return found.length;
}

const GROUPS = ["register", "upload", "decode", "resync", "routes"];

function table(rows) {
  const widths = rows[0].map((_, column) => Math.max(...rows.map((row) => String(row[column]).length)));
  return rows.map((row) => row.map((cell, column) => String(cell).padEnd(widths[column])).join("  ").trimEnd()).join("\n");
}

async function main() {
  fs.mkdirSync(scratch, { recursive: true });
  const sql = database();
  const { name, keys } = await precheck(sql);
  console.log(`site ${base.origin}, database ${name}, ${keys.length} sharing groups, run ${runTag}`);
  const apps = distinctBuilds(path.resolve(options.clis), options.apps ? String(options.apps).split(",") : null);
  const wantedEras = options.eras ? String(options.eras).split(",") : null;
  if (apps.length === 0) throw new Abort("no app builds in --clis (node e2e/old-apps/build-clis.mjs)");
  const scenarioRef = options["scenario-ref"] ?? distinctBuilds(path.resolve(options.clis), null).find((app) => app.labels.includes("beta-head"))?.sha;
  if (!scenarioRef) throw new Abort("no build labelled beta-head to take e2e/scenario.mjs from; build one or pass --scenario-ref <ref>");
  const scenario = path.join(scratch, "scenario.mjs");
  fs.writeFileSync(scenario, execFileSync("git", ["-C", options["app-repo"], "show", `${scenarioRef}:e2e/scenario.mjs`], { maxBuffer: 16 << 20 }));
  const pairs = apps.flatMap((app) => eras.filter((era) => !wantedEras || wantedEras.includes(era.id)).filter((era) => !options.matched || app.labels.some((label) => MATCHED[label] === era.id)).map((era) => ({ app, era })));
  const results = new Array(pairs.length);
  let next = 0;
  const worker = async () => {
    while (next < pairs.length) {
      const at = next++;
      results[at] = await runPair(pairs[at].app, pairs[at].era, at, { sql, scenario });
      const failed = results[at].checks.filter((c) => !c.ok);
      console.log(`${failed.length === 0 ? "ok  " : "FAIL"} ${results[at].app.padEnd(22)} x addon ${results[at].era}${failed.length ? `: ${failed.map((c) => c.name).join("; ")}` : ""}`);
    }
  };
  await Promise.all(Array.from({ length: Math.min(Number(options.concurrency ?? 4), pairs.length) }, worker));

  const usedEras = [...new Set(pairs.map((pair) => pair.era.id))];
  const matrix = [["app \\ addon data", ...usedEras]];
  for (const app of apps) {
    matrix.push([app.labels.join(" = "), ...usedEras.map((id) => {
      const found = results.find((result) => result.sha === app.sha && result.era === id);
      return !found ? "-" : found.checks.every((c) => c.ok) ? "pass" : "FAIL";
    })]);
  }
  console.log(`\n${table(matrix)}`);
  const columns = [["app", "addon", ...GROUPS, "notes"]];
  for (const result of results) {
    columns.push([result.app, result.era, ...GROUPS.map((group) => {
      const own = result.checks.filter((c) => c.group === group || (group === "upload" && c.group === "run"));
      return own.length === 0 ? "-" : own.every((c) => c.ok) ? "ok" : "FAIL";
    }), result.notes.join("; ")]);
  }
  console.log(`\n${table(columns)}`);
  const failing = results.flatMap((result) => result.checks.filter((c) => !c.ok).map((c) => `${result.app} x addon ${result.era}: ${c.group}: ${c.name}: ${c.detail}`));
  if (failing.length > 0) console.log(`\n${failing.join("\n")}`);
  if (options.report) fs.writeFileSync(String(options.report), JSON.stringify({ site: base.origin, database: name, builds: apps.map((app) => ({ labels: app.labels, ref: app.ref, sha: app.sha })), eras: eras.map((era) => ({ id: era.id, commit: era.commit })), results }, null, 1));
  const swept = await removeCredentials();
  if (swept > 0) console.log(`removed ${swept} credential(s) a run left behind`);
  const passed = results.filter((result) => result.checks.every((c) => c.ok)).length;
  console.log(`\n${passed} of ${results.length} runs passed`);
  return failing.length === 0 ? 0 : 1;
}

let code = 1;
try {
  code = await main();
} catch (error) {
  if (!(error instanceof Abort)) throw error;
  console.error(`old-apps: ${error.message}`);
} finally {
  await removeCredentials().catch(() => 0);
  fs.rmSync(scratch, { recursive: true, force: true });
}
process.exit(code);
