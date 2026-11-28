import { sessionStart } from "./lines-kit.mjs";

const DAY = 86_400;
export const FIRST_SESSION = 1794300000;
const SESSIONS = [FIRST_SESSION, FIRST_SESSION + 2 * DAY, FIRST_SESSION + 4 * DAY];

const SWORDS = 43;
const ALCHEMY = 9171;
const ALCHEMY_TWIN = 9937;
const HERBALISM = 9182;
const MINING = 9186;
const WEAPON_CATEGORY = 6;
const PROFESSION_CATEGORY = 11;

/** `[session, name]` of each invented character the unlearned-skills check uploads, with the lines of each of its sessions. */
export const DROPPED = "Reed-Sifter";
export const ONLY_PROFESSION_DROPPED = "Moss-Sifter";
export const ONLY_PROFESSION_COLLAPSED = "Dust-Sifter";
export const UNLEARNED_CHARACTERS = [DROPPED, ONLY_PROFESSION_DROPPED, ONLY_PROFESSION_COLLAPSED];

const session = (extra) => [...sessionStart("WARRIOR", "Human", 20), ...extra, [60_000, "ES"]];

const headers = (professions) => [
  [550, "SV", "Professions", ...professions],
  [551, "SV", "Weapons", 0, WEAPON_CATEGORY],
];

const dropped = (rank, miningName, miningRank, alchemy) =>
  session([
    [200, "KN", SWORDS, "Swords", WEAPON_CATEGORY],
    ...(alchemy
      ? [
          [201, "KN", ALCHEMY, "Alchemy", PROFESSION_CATEGORY],
          [202, "KN", ALCHEMY_TWIN, "Alchemy", PROFESSION_CATEGORY],
        ]
      : []),
    [203, "KN", HERBALISM, "Herbalism", PROFESSION_CATEGORY],
    [204, "KN", MINING, miningName, PROFESSION_CATEGORY],
    [500, "SL", SWORDS, rank, 200, 0, "s"],
    ...(alchemy
      ? [
          [510, "SL", ALCHEMY, 225, 225, 0, "s"],
          [520, "SL", ALCHEMY_TWIN, 225, 225, 0, "s"],
        ]
      : []),
    [530, "SL", HERBALISM, miningRank - 80, 225, 0, "s"],
    [540, "SL", MINING, miningRank, 225, 0, "s"],
    ...headers([0, PROFESSION_CATEGORY]),
  ]);

const alone = (swordsRank, alchemy, professions) =>
  session([
    [200, "KN", SWORDS, "Swords", WEAPON_CATEGORY],
    ...(alchemy ? [[201, "KN", ALCHEMY, "Alchemy", PROFESSION_CATEGORY]] : []),
    [500, "SL", SWORDS, swordsRank, 200, 0, "s"],
    ...(alchemy ? [[510, "SL", ALCHEMY, 225, 225, 0, "s"]] : []),
    ...headers(professions),
  ]);

export const UNLEARNED_SESSIONS = {
  [DROPPED]: [
    { session: SESSIONS[0], lines: dropped(90, "Bergbau", 150, true) },
    { session: SESSIONS[1], lines: dropped(95, "Mining", 170, false) },
    { session: SESSIONS[2], lines: dropped(95, "Mining", 190, false) },
  ],
  [ONLY_PROFESSION_DROPPED]: [
    { session: SESSIONS[0], lines: alone(90, true, [0, PROFESSION_CATEGORY]) },
    { session: SESSIONS[1], lines: alone(95, false, [0, ""]) },
  ],
  [ONLY_PROFESSION_COLLAPSED]: [
    { session: SESSIONS[0], lines: alone(90, true, [0, PROFESSION_CATEGORY]) },
    { session: SESSIONS[1], lines: alone(95, false, [1, ""]) },
  ],
};
