// Writes a World of Warcraft folder with the invented recording of the app repo's e2e/scenario.mjs, cut down to what
// one addon era wrote: lines of codes that era's FORMAT.md does not list are dropped, and lines longer than its field
// list are cut. Prints what the recording holds as JSON.
//
//   node e2e/old-apps/record.mjs --scenario <scenario.mjs> --era <id> --out <folder> --names First-Last,First-Last,First-Last [--token <letters>]
//
// Three `ER` lines (docs/FORMAT.md of the addon, Scarlet's own errors) carrying the token are written into the first
// character's last session, and stay in the recording only for an era whose FORMAT.md lists `ER`.
import fs from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";

const options = Object.fromEntries(process.argv.slice(2).reduce((pairs, word, index, all) => (word.startsWith("--") ? [...pairs, [word.slice(2), all[index + 1]]] : pairs), []));
for (const name of ["scenario", "era", "out", "names"]) {
  if (!options[name]) {
    console.error("usage: node e2e/old-apps/record.mjs --scenario <scenario.mjs> --era <id> --out <folder> --names First-Last,First-Last,First-Last");
    process.exit(2);
  }
}

const scenario = await import(pathToFileURL(path.resolve(options.scenario)).href);
const era = JSON.parse(fs.readFileSync(path.join(import.meta.dirname, "eras.json"), "utf8")).eras.find((candidate) => candidate.id === options.era);
if (!era) throw new Error(`no era ${options.era}`);

scenario.CHARACTERS.push(scenario.dropped(Date.now()));
const token = options.token ?? "erprobe";
const errorLines = [
  ["e", "Core.lua:120", 1, `attempt to index a nil value (field '${token}')`, "Core.lua:120<Events.lua:44<Main.lua:9"],
  ["b", "Util.lua:30", 1, `ForbiddenCall ${token}`, "Util.lua:30"],
  ["e", "Core.lua:120", 2, `attempt to index a nil value (field '${token}')`, "Core.lua:120<Events.lua:44"],
];
const [errorSession] = scenario.CHARACTERS[0].sessions.slice(-1);
const ending = errorSession.lines.findIndex((line) => line[1] === "ES");
errorSession.lines.splice(ending, 0, ...errorLines.map((fields, index) => [errorSession.lines[ending - 1][0] + index, "ER", ...fields]));
const names = options.names.split(",");
if (names.length !== scenario.CHARACTERS.length) throw new Error(`${scenario.CHARACTERS.length} characters need ${scenario.CHARACTERS.length} names`);
const renamed = new Map(scenario.CHARACTERS.map((character, index) => [character.name, names[index]]));
const fishingFrom = scenario.FISHING.character;
scenario.FISHING.character = renamed.get(fishingFrom);
scenario.FISHING.account = scenario.FISHING.account.replaceAll(fishingFrom, renamed.get(fishingFrom));
scenario.LATER.character = renamed.get(scenario.LATER.character);

const dropped = {};
const characters = [];
for (const character of scenario.CHARACTERS) {
  character.name = renamed.get(character.name);
  let level = 0;
  let race = "";
  let className = "";
  let lines = 0;
  for (const session of character.sessions) {
    session.lines = session.lines.flatMap(([at, code, ...fields]) => {
      const most = era.codes[code];
      if (most === undefined) {
        dropped[code] = (dropped[code] ?? 0) + 1;
        return [];
      }
      if (code === "S") {
        fields[5] = era.id;
        level = Math.max(level, fields[3]);
        [className, race] = [fields[1], fields[2]];
      }
      if (code === "L") level = Math.max(level, fields[0]);
      lines += 1;
      return [[at, code, ...fields.slice(0, most)]];
    });
  }
  const title = (word) => word[0] + word.slice(1).toLowerCase();
  characters.push({ name: character.name, level, race: title(race), class: title(className), sessions: character.sessions.length, lines });
}

scenario.writeWow(path.resolve(options.out));
console.log(JSON.stringify({ era: era.id, commit: era.commit, characters, dropped, errorToken: token, errorLinesKept: era.codes.ER === undefined ? 0 : errorLines.length }));
