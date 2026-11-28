// Builds the companion CLI of each app ref, and a probe for the routes only the app's screens call, from a copy of the
// ref's `companion/` folder. The app repo is only read. The probe keeps the calls its Session has.
//
//   node e2e/old-apps/build-clis.mjs --app-repo <path> --out <folder> [--force] <label=ref | ref>...
//
// Writes <out>/<label>/{scarlet.exe,probe.exe,build.json}. Labels that name one commit share one build.
// CARGO_TARGET_DIR defaults to <out>/target.
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const argv = process.argv.slice(2);
const value = (name) => {
  const at = argv.indexOf(name);
  return at === -1 ? null : argv.splice(at, 2)[1];
};
const force = argv.includes("--force");
if (force) argv.splice(argv.indexOf("--force"), 1);
const repo = value("--app-repo");
const out = value("--out");
if (!repo || !out || argv.length === 0) {
  console.error("usage: node e2e/old-apps/build-clis.mjs --app-repo <path> --out <folder> [--force] <label=ref | ref>...");
  process.exit(2);
}
const root = path.resolve(out);
const target = process.env.CARGO_TARGET_DIR ?? path.join(root, "target");
const template = fs.readFileSync(path.join(import.meta.dirname, "probe.rs"), "utf8");
const FILES = ["scarlet.exe", "probe.exe"];

function git(args) {
  const run = spawnSync("git", ["-C", repo, ...args], { maxBuffer: 256 << 20 });
  if (run.status !== 0) throw new Error(`git ${args.join(" ")}: ${run.stderr}`);
  return run.stdout;
}

function touch(folder, now) {
  for (const entry of fs.readdirSync(folder, { withFileTypes: true })) {
    const file = path.join(folder, entry.name);
    if (entry.isDirectory()) touch(file, now);
    else fs.utimesSync(file, now, now);
  }
}

function extract(sha, into) {
  fs.mkdirSync(into, { recursive: true });
  const run = spawnSync("tar", ["-x"], { cwd: into, input: git(["archive", sha, "companion"]) });
  if (run.status !== 0) throw new Error(`tar: ${run.stderr}`);
  touch(into, new Date());
}

function probeSource(session) {
  return template
    .split("\n")
    .filter((line) => {
      const call = /session\.(\w+)\(/.exec(line);
      return !call || new RegExp(`pub fn ${call[1]}\\(`).test(session);
    })
    .join("\n");
}

function build(sha, label) {
  const source = path.join(root, "src", sha);
  fs.rmSync(source, { recursive: true, force: true });
  extract(sha, source);
  const session = fs.readFileSync(path.join(source, "companion", "src", "upload", "session.rs"), "utf8");
  fs.mkdirSync(path.join(source, "companion", "examples"), { recursive: true });
  fs.writeFileSync(path.join(source, "companion", "examples", "probe.rs"), probeSource(session));
  const began = Date.now();
  const run = spawnSync("cargo", ["build", "--locked", "--bin", "scarlet", "--example", "probe"], { cwd: path.join(source, "companion"), env: { ...process.env, CARGO_TARGET_DIR: target }, stdio: "inherit" });
  if (run.status !== 0) throw new Error(`${label}: cargo build failed`);
  for (const file of [path.join(target, "debug", "scarlet.exe"), path.join(target, "debug", "examples", "probe.exe")]) {
    if (fs.statSync(file).mtimeMs < began) throw new Error(`${label}: ${file} was not rebuilt, so it is another version's binary`);
  }
  const folder = path.join(root, label);
  fs.mkdirSync(folder, { recursive: true });
  fs.copyFileSync(path.join(target, "debug", "scarlet.exe"), path.join(folder, "scarlet.exe"));
  fs.copyFileSync(path.join(target, "debug", "examples", "probe.exe"), path.join(folder, "probe.exe"));
  fs.rmSync(source, { recursive: true, force: true });
  return folder;
}

const folders = new Map();
argv.forEach((word, order) => {
  const [label, ref] = word.includes("=") ? word.split("=") : [word.replaceAll("/", "_"), word];
  const sha = git(["rev-parse", `${ref}^{commit}`]).toString().trim();
  const folder = path.join(root, label);
  const marker = path.join(folder, "build.json");
  const current = fs.existsSync(marker) && JSON.parse(fs.readFileSync(marker, "utf8")).sha === sha;
  if (!folders.has(sha)) {
    folders.set(sha, current && !force ? folder : build(sha, label));
    console.log(`${label}: ${sha.slice(0, 8)} ${current && !force ? "already built" : "built"}`);
  } else if (folders.get(sha) !== folder) {
    fs.mkdirSync(folder, { recursive: true });
    for (const file of FILES) fs.copyFileSync(path.join(folders.get(sha), file), path.join(folder, file));
    console.log(`${label}: ${sha.slice(0, 8)} is the build of ${path.basename(folders.get(sha))}`);
  }
  fs.writeFileSync(marker, JSON.stringify({ label, ref, sha, order }, null, 1));
});
