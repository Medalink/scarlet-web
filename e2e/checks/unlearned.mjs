import { InstallClient } from "../client.mjs";
import { expectStatus, loadFixture } from "../support.mjs";
import { DROPPED, FIRST_SESSION, ONLY_PROFESSION_COLLAPSED, ONLY_PROFESSION_DROPPED } from "../unlearned-lines.mjs";
import { upload } from "./goals.mjs";
import { textOf } from "./professions.mjs";

const LABEL = "scarlet-web e2e unlearned skills install";
const LAST_HELD = new Date(FIRST_SESSION * 1000 + 520).toLocaleDateString("en-US", { month: "short", day: "numeric", timeZone: "UTC" });
const UNLEARNED_ALCHEMY = new RegExp(`Unlearned Alchemy 225 / 225 Last held ${LAST_HELD}( \\d{4})?$`);

async function skillsOf(ctx, name) {
  const page = expectStatus(await ctx.http.page(`/c/${name}`), 200, `GET /c/${name}`);
  const start = page.text.indexOf('id="goals-skills"');
  if (start < 0) throw new Error(`/c/${name} has no Skills section`);
  const rest = page.text.slice(start);
  const gone = /<div class="sc-gone[^>]*>[\s\S]*?<\/div>\s*<\/div>/.exec(rest);
  const html = gone ? rest.slice(0, gone.index + gone[0].length) : rest.slice(0, rest.search(/id="goals-(reputation|records)"|<\/section>/));
  return { html, text: textOf(html).trim() };
}

function expectIn(skills, name, phrases, what) {
  const missing = phrases.filter((phrase) => !skills.text.includes(phrase));
  if (missing.length > 0) throw new Error(`/c/${name} ${what}: expected ${missing.map((phrase) => JSON.stringify(phrase)).join(", ")}, saw ${skills.text}`);
}

function expectUnlearnedAlchemy(skills, name) {
  const at = skills.text.indexOf("Unlearned");
  if (at < 0 || !UNLEARNED_ALCHEMY.test(skills.text.slice(at))) throw new Error(`/c/${name}: expected "Unlearned Alchemy 225 / 225 Last held ${LAST_HELD}" and nothing after it, saw ${skills.text}`);
  const gone = skills.html.slice(skills.html.indexOf("sc-gone"));
  if (gone.includes("--w:")) throw new Error(`/c/${name}: an unlearned skill should have no bar, saw ${gone.slice(0, 400)}`);
  if (skills.text.slice(0, at).includes("Alchemy")) throw new Error(`/c/${name}: Alchemy is also listed as learned, saw ${skills.text}`);
}

/**
 * Three invented characters of one install whose skills lists change between sessions (e2e/unlearned-lines.mjs). Reed-Sifter
 * drops Alchemy, two skill ids with one name, while Herbalism and Mining stay: it is listed under Unlearned with the rank it had
 * and the day it was last held, no bar, and Mining, which the client named Bergbau in the first read, stays learned and shows once.
 * Moss-Sifter drops its only profession while its Professions header is read expanded and empty: unlearned. Dust-Sifter does the
 * same with the header collapsed: still learned.
 */
export async function unlearnedSkillsShowWhereAndWhenTheyWereHeld(ctx) {
  const client = new InstallClient(ctx.base, LABEL, ctx.http.fetch);
  const registered = await client.register();
  if (registered.status !== 201 && registered.status !== 200) expectStatus(registered, 201, "POST /api/v1/installs for the unlearned skills install");
  try {
    for (const name of [DROPPED, ONLY_PROFESSION_DROPPED, ONLY_PROFESSION_COLLAPSED]) await upload(client, loadFixture(name), `the upload of ${name}`);

    const dropped = await skillsOf(ctx, DROPPED);
    expectIn(dropped, DROPPED, ["Herbalism 110 of 225", "Swords 95 of 200", "190 of 225"], "with Alchemy dropped");
    expectUnlearnedAlchemy(dropped, DROPPED);
    const mining = dropped.text.match(/(Mining|Bergbau) 190 of 225/g) ?? [];
    if (mining.length !== 1 || /\b(Mining|Bergbau)\b/.test(dropped.text.slice(dropped.text.indexOf("Unlearned")))) throw new Error(`/c/${DROPPED}: the renamed skill should show once and stay learned, saw ${dropped.text}`);

    const only = await skillsOf(ctx, ONLY_PROFESSION_DROPPED);
    expectIn(only, ONLY_PROFESSION_DROPPED, ["Weapons and defense Swords 95 of 200"], "with its only profession dropped under an empty expanded header");
    expectUnlearnedAlchemy(only, ONLY_PROFESSION_DROPPED);

    const kept = await skillsOf(ctx, ONLY_PROFESSION_COLLAPSED);
    expectIn(kept, ONLY_PROFESSION_COLLAPSED, ["Professions Alchemy 225 of 225", "Swords 95 of 200"], "with its only profession missing under a collapsed header");
    if (kept.text.includes("Unlearned")) throw new Error(`/c/${ONLY_PROFESSION_COLLAPSED}: a collapsed header hides nothing, so nothing is unlearned, saw ${kept.text}`);
  } finally {
    expectStatus(await client.remove(), 200, "DELETE /api/v1/upload of the unlearned skills install");
  }
}
