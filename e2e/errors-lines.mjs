/**
 * The two sessions of the invented Warrior Fault-Reader that make the errors check (e2e/checks/errors.mjs): `ER` lines
 * as the addon writes them (Scarlet's FORMAT.md). Every error text carries MARKER, so the check can search any page for it.
 *
 * Bags.lua:12 is written at counts 1, 2 and 4 in the first session (addon 0.9.0) and once in the second (0.9.1): its total is
 * 4 + 1 = 5 over two sessions, and its last stack is the second session's. Quest.lua:88 is written at counts 1 and 2 in the
 * first session, each time with another stack, and its text holds a tag the page must print as text. Util.lua:30 is a blocked
 * call with no stack.
 */

export const FAULT_READER = "Fault-Reader";
export const MARKER = "Zq7";
export const FIRST_SESSION = 1795600000;
export const SECOND_SESSION = 1795700000;
export const FIRST_VERSION = "0.9.0";
export const SECOND_VERSION = "0.9.1";

const BAGS = "attempt to index a nil value (field " + MARKER + "Slot)";
const QUEST = "bad argument #1 to " + MARKER + "Sort (table expected, got nil) <i>" + MARKER + "tag</i>";

export const ERRORS = {
  bags: { kind: "e", place: "Bags.lua:12", message: BAGS },
  quest: { kind: "e", place: "Quest.lua:88", message: QUEST },
  call: { kind: "b", place: "Util.lua:30", message: "UnitName" },
};

const session = (version, extra) => [
  [0, "S", "1.15.8", "WARRIOR", "Human", 20, "Alliance", version, 1, "Forever", 1, 11508, 300, 1400, 120, 60],
  [1000, "Z", 1429, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
  ...extra,
  [60_000, "ES"],
];

const error = (at, one, count, stack) => [at, "ER", one.kind, one.place, count, one.message, stack];

export const ERROR_SESSIONS = [
  {
    session: FIRST_SESSION,
    lines: session(FIRST_VERSION, [
      error(2000, ERRORS.bags, 1, `Bags.lua:12<${MARKER}Frame.lua:40<Core.lua:7`),
      error(3000, ERRORS.bags, 2, `Bags.lua:12<${MARKER}Frame.lua:41<Core.lua:7`),
      error(4000, ERRORS.bags, 4, `Bags.lua:12<${MARKER}Frame.lua:42<Core.lua:7`),
      error(5000, ERRORS.call, 1, ""),
      error(6000, ERRORS.quest, 1, `Quest.lua:88<${MARKER}Frame.lua:9`),
      error(7000, ERRORS.quest, 2, `Quest.lua:88<${MARKER}Frame.lua:10`),
    ]),
  },
  {
    session: SECOND_SESSION,
    lines: session(SECOND_VERSION, [error(2000, ERRORS.bags, 1, `Bags.lua:12<${MARKER}Frame.lua:99<Core.lua:7`)]),
  },
];

/** What /admin/errors lists for each error, with the stack as the page prints it. */
export const EXPECTED = [
  { ...ERRORS.bags, kindLabel: "Lua error", times: 5, sessions: 2, versions: `${FIRST_VERSION}, ${SECOND_VERSION}`, stack: `Bags.lua:12 < ${MARKER}Frame.lua:99 < Core.lua:7` },
  { ...ERRORS.quest, kindLabel: "Lua error", times: 2, sessions: 1, versions: FIRST_VERSION, stack: `Quest.lua:88 < ${MARKER}Frame.lua:10` },
  { ...ERRORS.call, kindLabel: "Blocked call", times: 1, sessions: 1, versions: FIRST_VERSION, stack: "No frames" },
];
