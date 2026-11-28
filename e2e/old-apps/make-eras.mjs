// Writes e2e/old-apps/eras.json from the addon repo: for each addon era, the codes its docs/FORMAT.md lists and the
// most fields each takes. The addon repo has no tags, so an era is the commit that was current when an app release
// was cut, or a commit named here.
//
//   node e2e/old-apps/make-eras.mjs <addon repo>
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";

const ANCHORS = [
  { id: "0.3.0", commit: "c693672" },
  { id: "0.4.0", commit: "9d8a842" },
  { id: "0.4.0-beta.3", before: "2026-11-21T10:46:45-06:00" },
  { id: "0.4.0-beta.4", before: "2026-11-21T12:33:56-06:00" },
  { id: "1.0.0", before: "2026-11-21T17:32:12-06:00" },
  { id: "1.0.1", before: "2026-11-21T20:24:59-06:00" },
  { id: "1.0.3", before: "2026-11-22T13:03:54-06:00" },
  { id: "beta-head", commit: "612df70" },
];

const repo = process.argv[2];
if (!repo) {
  console.error("usage: node e2e/old-apps/make-eras.mjs <addon repo>");
  process.exit(2);
}

const git = (...args) => execFileSync("git", ["-C", repo, ...args], { encoding: "utf8", maxBuffer: 64 << 20 }).trim();

function codeTable(markdown) {
  const from = markdown.indexOf("## Codes");
  const rest = markdown.slice(from + 1);
  const end = rest.indexOf("\n## ");
  const table = {};
  for (const row of (end === -1 ? rest : rest.slice(0, end)).split("\n")) {
    const match = /^\| `([A-Z0-9]+)` \|([^|]*)\|/.exec(row);
    if (!match) continue;
    const fields = match[2].split(",").map((field) => field.trim()).filter(Boolean).length;
    table[match[1]] = Math.max(table[match[1]] ?? 0, fields);
  }
  return table;
}

const eras = ANCHORS.map((anchor) => {
  const commit = anchor.commit ? git("rev-parse", anchor.commit) : git("rev-list", "-1", `--before=${anchor.before}`, "HEAD");
  const codes = codeTable(git("show", `${commit}:docs/FORMAT.md`));
  const date = git("log", "-1", "--format=%cI", commit);
  console.log(`${anchor.id.padEnd(13)} ${commit.slice(0, 8)} ${date} ${Object.keys(codes).length} codes`);
  return { id: anchor.id, commit, date, codes };
});

fs.writeFileSync(path.join(import.meta.dirname, "eras.json"), JSON.stringify({ eras }, null, 1) + "\n");
