/**
 * Checks before a ship: the Scarlet website and API driven over HTTP, and a headless browser for the pages, in under
 * 30 seconds. It uploads the invented characters of e2e/fixture, reads them back through the API, the pages and the
 * browser, and removes them again.
 *
 *   node e2e/run.mjs [--url http://127.0.0.1:8557] [--only upload|api|pages|browser|owner|renames|pulse|bnet] [--keep <dir>] [--browser <path>]
 *
 * --leave skips the removal at the end, so a dev instance keeps the uploaded characters to look at.
 * Without --url it reads E2E_URL. Only a local address is accepted. The upload lane always runs first, because the
 * other lanes read what it uploaded. The owner lane runs after them, because it links the uploading install to an
 * account, and the removal always runs last. Its checks run three at a time. The ones marked serial conflict with
 * the other members of their group (the upload ages, the account's economy switches, the remember-cookie chain), so
 * only one of a group runs at a time, and one check among them runs while the lane is quiet. Exit 0 when every
 * check passes, 1 when one fails, 2 on a usage error.
 */

import os from "node:os";
import path from "node:path";
import { InstallClient } from "./client.mjs";
import { Gate } from "./gate.mjs";
import { CLASS_CHARACTERS, ECHO, Http, INSTALL_CHARACTERS, Jar, LOCAL_HOSTS, STRANGER_CHARACTERS, WARLOCK, Skip } from "./support.mjs";
import * as upload from "./checks/upload.mjs";
import * as api from "./checks/api.mjs";
import * as pages from "./checks/pages.mjs";
import * as classPage from "./checks/class-page.mjs";
import * as professions from "./checks/professions.mjs";
import * as browser from "./checks/browser.mjs";
import * as feats from "./checks/feats.mjs";
import * as classPageApi from "./checks/class-page-api.mjs";
import * as levellingApi from "./checks/levelling-api.mjs";
import * as owner from "./checks/owner.mjs";
import * as account from "./checks/account.mjs";
import * as map from "./checks/map.mjs";
import * as own from "./checks/own.mjs";
import * as earnings from "./checks/earnings.mjs";
import * as mapPlaces from "./checks/map-places.mjs";
import * as mapLive from "./checks/map-live.mjs";
import * as earningsPrices from "./checks/earnings-prices.mjs";
import * as itemValuesApi from "./checks/item-values-api.mjs";
import * as intelApi from "./checks/intel-api.mjs";
import * as market from "./checks/market.mjs";
import * as crafting from "./checks/crafting.mjs";
import * as installs from "./checks/installs.mjs";
import * as removal from "./checks/removal.mjs";
import * as admin from "./checks/admin.mjs";
import * as session from "./checks/session.mjs";
import * as gear from "./checks/gear.mjs";
import * as goals from "./checks/goals.mjs";
import * as hardcore from "./checks/hardcore.mjs";
import * as unlearned from "./checks/unlearned.mjs";
import * as talents from "./checks/talents.mjs";
import * as keys from "./checks/keys.mjs";
import * as errors from "./checks/errors.mjs";
import * as remember from "./checks/remember.mjs";
import * as figures from "./checks/figures.mjs";
import * as renames from "./checks/renames.mjs";
import * as pulse from "./checks/pulse.mjs";
import * as runs from "./checks/runs.mjs";
import * as runPage from "./checks/run-page.mjs";
import * as fights from "./checks/fights.mjs";
import * as claims from "./checks/claims.mjs";
import * as signin from "./checks/signin.mjs";
import * as runShared from "./checks/run-shared.mjs";
import * as dungeonPlans from "./checks/dungeon-plans.mjs";
import * as bands from "./checks/bands.mjs";
import * as plausibility from "./checks/plausibility.mjs";
import * as bnet from "./checks/bnet.mjs";
import * as itemIcons from "./checks/item-icons.mjs";
import * as auctions from "./checks/auctions.mjs";

const LANES = ["upload", "api", "pages", "browser", "owner", "renames", "pulse", "bnet"];
const SERVER_CONNECTIONS = 3;
const INSTALL_LABEL = "scarlet-web e2e install";
const STRANGER_LABEL = "scarlet-web e2e stranger install";

const REGISTRY = [
  { lane: "keys", name: "a signed-in account that is not the admin gets the answer /admin gives it from /admin/errors too", run: errors.aSignedInNonAdminGetsTheAnswerAdminGivesIt },
  { lane: "keys", name: "an account without Battle.net sees one line that links it, and a key it asks for is refused", run: keys.noBattlenetMakesNoKey },
  { lane: "keys", name: "an account with Battle.net makes keys of 30 days by default, 60 and 90, and the expiry is stored and shown, and 91 days or more is refused", run: keys.expiryChoiceIsStoredAndShown },
  { lane: "keys", name: "a key of an account that lost its Battle.net sign-in is refused like an unknown key, and reads again once Battle.net is linked", run: keys.keyOfAccountWithoutBattlenetIsRefused },
  { lane: "upload", name: "/up answers 200", run: upload.healthy },
  { lane: "upload", name: "an install registers", run: upload.register },
  { lane: "upload", name: "installs/me answers a signed request", run: upload.meSigned },
  { lane: "upload", name: "installs/me refuses an unsigned request", run: upload.meUnsigned },
  { lane: "upload", name: "installs/me refuses a wrong signature", run: upload.meWrongSignature },
  { lane: "upload", name: "what an earlier run left is removed", run: upload.leftoversRemoved },
  { lane: "upload", name: `${INSTALL_CHARACTERS.join(", ")} upload side by side, and ${STRANGER_CHARACTERS.join(", ")} from another install: sync, manifest, parts, sync`, run: upload.bothUpload },
  { lane: "upload", name: "the same manifest needs nothing", run: upload.sameManifestNeedsNothing },
  { lane: "upload", name: "the upload is decoded", run: upload.decoded },
  { lane: "api", name: "the public API answers 401 missing_key with no key, 401 invalid_token with a wrong, expired or query-string key", run: keys.publicApiNeedsAKey },
  { lane: "api", name: "every public API answer is private, carries its tag and limit, and a preflight for the Authorization header is answered", run: keys.answersArePrivateAndPreflightIsAnswered },
  { lane: "api", name: "every public endpoint answers data and meta", run: api.everyEndpointAnswers },
  { lane: "api", name: "the uploaded character is served with the fixture's facts", run: api.characterIsServed },
  { lane: "api", name: "the records of the fixture are served", run: api.recordsAreServed },
  { lane: "api", name: "search finds the character", run: api.searchFindsTheCharacter },
  { lane: "api", name: "the session list and a session recap are served with the fixture's figures, in pages, and an unknown session is 404", run: api.sessionEndpointsAreServed },
  { lane: "api", name: "an unknown character is 404 not_found", run: api.unknownCharacterIs404 },
  { lane: "api", name: "a bad parameter is 422 invalid_request", run: api.badParameterIs422 },
  { lane: "api", name: "the app reads a character's new feats, and one it showed is not new again", run: feats.shownFeatIsNotNewAgain },
  { lane: "api", name: "the feats requests refuse an unsigned read, another character, an unknown feat and a sixth tier", run: feats.featsRefuseWhatIsNotTheInstalls },
  { lane: "api", name: `the app reads the class page of ${WARLOCK} as data with the fixture's figures`, run: classPageApi.installReadsItsClassPage },
  { lane: "owner", name: "the app reads what items are worth with AHledger's credit and the vendor price as the floor", run: itemValuesApi.installReadsItemValues },
  { lane: "owner", name: "the app reads the vendor asking price beside an item's value", run: itemValuesApi.installReadsVendorAsks },
  { lane: "owner", name: "the app reads the thirty day price series of an item, oldest day first", run: itemValuesApi.installReadsAnItemsPriceDays },
  { lane: "owner", name: "the app reads what items were worth on each past UTC day: the median of each market's newest row of the 7 days, the vendor price as floor, no days before the first price on record", serial: true, run: itemValuesApi.installReadsItemDayValues },
  { lane: "owner", name: "the app reads the market table: every item with a figure, the market price by the item value rule, units sold summed over the markets, the vendor prices and every recipe with an output, with a 304 for the same ETag", serial: true, run: intelApi.installReadsTheMarketTable },
  { lane: "owner", name: "the app reads the lethality of its level brackets: counted creature deaths of the last 7 UTC days by zone, cell and killer over the minimums, with no player named", serial: true, run: intelApi.installReadsTheWorld },
  { lane: "api", name: "the farming board ranks the seeded sources by gold an hour under the value rule, caps an item at what the market sells a day, counts an item with no sold figure at the vendor price, leaves out a source under 10 windows, 10 minutes or 3 sessions and every group window, and credits AHledger", run: market.farmingBoardRanksTheSeededSources },
  { lane: "api", name: "the farming board narrows by kind, faction, level and ruleset, orders by rate, windows and hours, pages by cursor and refuses an unknown ruleset, sort and level", run: market.farmingFiltersAndSortsFollowTheAddress },
  { lane: "api", name: "the farming answers follow faction, limit and kind: two factions in a row answer their own rows and meta.faction, a bad faction is 422 every time, the totals are those of the kind and omitted without a window, first_at and last_at are UTC days and every strike of a vein counts", run: market.farmingAnswersFollowFactionLimitAndKind },
  { lane: "api", name: "the farming page answers its own faction and limit in a row and leaves out its totals when no window is behind them", run: market.farmingPageFollowsFactionAndLimit },
  { lane: "api", name: "the farming page links every ranked source, marks a capped one, states the minimums, credits AHledger and follows its filters", run: market.farmingPageShowsTheBoard },
  { lane: "api", name: "the crafting matrix prices each recipe by the value rule with a vendor ask under the market, leaves a recipe with an unpriced reagent, an unpriced output or no reagents uncosted after every costed one, and credits AHledger", run: crafting.craftingMatrixPricesTheSeededRecipes },
  { lane: "api", name: "the crafting matrix orders by profit, margin and volume, pages by cursor and refuses an unknown sort and a limit over 100", run: crafting.craftingSortsAndPagesFollowTheAddress },
  { lane: "api", name: "the crafting page links each recipe, shows – for an uncosted figure, draws the 7 day line and credits AHledger", run: crafting.craftingPageShowsTheMatrix },
  { lane: "owner", name: "the crafting page of a signed in account narrows to the recipes its characters crafted as a private noindex page that keeps the scope in its links, and a visitor gets the public page", serial: true, run: crafting.craftingPageNarrowsToTheOwnRecipes },
  { lane: "api", name: "the market and world requests refuse an unsigned read and a levels that is missing, empty, repeated, off the 10 steps or more than 7 brackets", run: intelApi.intelRefusesWhatIsNotValid },
  { lane: "api", name: "the item price requests refuse an unsigned read, more than 500 ids and an id that is not a positive whole number", run: itemValuesApi.itemValuesRefuseWhatIsNotValid },
  { lane: "api", name: "the item day value request refuses an unsigned read, a from that is not a date, more than 200 ids and an id that is not a positive whole number", run: itemValuesApi.itemDayValuesRefuseWhatIsNotValid },
  { lane: "api", name: "the class page request refuses an unsigned read, another install's character and a name that is not Name-Surname", run: classPageApi.classPageRefusesWhatIsNotTheInstalls },
  { lane: "api", name: `the app reads the levelling comparisons of ${WARLOCK} with its head, every section a list, rates, peers, zones and boards empty under the 20 character floor and a 304 for the same ETag`, run: levellingApi.installReadsItsLevelling },
  { lane: "api", name: "the levelling request refuses an unsigned read, another install's character and a name that is not Name-Surname, and reads a lower case name", run: levellingApi.levellingRefusesWhatIsNotTheInstalls },
  { lane: "api", name: "the rogue fixture's class, tree and role feats are counted, and no other class's or role's", run: feats.specFeatsAreCounted },
  { lane: "api", name: "the feat-score board lists the fixtures by tiers held, highest first", run: feats.featScoreBoardListsTheFixtures },
  { lane: "api", name: "the app reads the catalog version, the score, the spec and the newest session, and every card carries its place, count, thresholds, progress, share, spell and live flag", run: feats.featsAnswerHasTheNewFields },
  { lane: "api", name: "the app reads the account crests of its characters against the catalog's account thresholds, and an account feat it showed is not new again", run: feats.accountCrestsAreServed },
  { lane: "api", name: "the public feats are the 241 catalog feats with their shares, and one feat lists its top characters and its latest earners, and an unknown feat is 404", run: feats.publicFeatsAreServed },
  { lane: "api", name: "the six professions with recorded lines are served with their numbers", run: professions.apiShowsTheUpload },
  { lane: "pages", name: "every public page answers and shows its own content", run: pages.everyPageShowsItself },
  { lane: "pages", name: "the Runs figure of a dungeon page carries its count", run: pages.dungeonRunsFigureCarriesItsCount },
  { lane: "pages", name: "the addresses that moved answer a permanent redirect with the query kept", run: pages.oldAddressesRedirect },
  { lane: "pages", name: "a match's scoreboard names its players", run: pages.scoreboardIsShownWithNames },
  { lane: "pages", name: "a recipe, a spell and a boss encounter show what the uploads recorded", run: pages.recipeSpellAndBossLootAreShown },
  { lane: "pages", name: "the art answers set no cookie", independent: true, run: pages.artAnswersSetNoCookie },
  { lane: "pages", name: "a missing character is a 404 page", independent: true, run: pages.missingPageIs404("/c/Nobody-Here") },
  { lane: "pages", name: "a profession without a page is a 404 page", independent: true, run: pages.missingPageIs404("/professions/lockpicking") },
  { lane: "pages", name: "a missing creature is a 404 page", independent: true, run: pages.missingPageIs404("/creatures/999999999") },
  { lane: "pages", name: "an id past what the database stores is a 404 page, not an error", independent: true, run: pages.missingPageIs404("/creatures/2147483648") },
  { lane: "pages", name: "an object id past what the database stores is a 404 page", independent: true, run: pages.missingPageIs404("/objects/3000000000") },
  { lane: "pages", name: "the public profession and camps pages stay public: canonical, indexed, edge cacheable, no cookie, no own-page words", run: pages.publicPagesStayPublic },
  { lane: "pages", name: "the account pages are closed to visitors", independent: true, run: pages.accountIsClosedToVisitors },
  { lane: "pages", name: "the account's own world map and its trails are closed to visitors", independent: true, run: map.ownMapIsClosedToVisitors },
  { lane: "pages", name: `${WARLOCK}'s world map shows its walk, its ride and its flight, and the map on its character page links it`, run: map.characterMapShowsItsTrails },
  { lane: "pages", name: "the admin pages are a 404 to visitors", independent: true, run: admin.adminIsHiddenFromVisitors },
  { lane: "pages", name: "the app links to an account", independent: true, run: pages.appLinksToAccount },
  { lane: "pages", name: "the twelve profession pages show what the upload recorded", run: professions.pagesShowTheUpload },
  ...classPage.PAGES.map((page) => ({ lane: "pages", name: `${CLASS_CHARACTERS[page.slug]}'s class page shows the figures worked out from its lines and no comparison under twenty ${page.slug}s, and its character page links it and shows the band`, run: (ctx) => classPage.pageShowsItsFigures(ctx, page) })),
  { lane: "pages", name: "a character's page links its class page and draws its band from the stored row, and a class with no page has neither", run: classPage.characterPageLinksItsClassPage },
  { lane: "pages", name: "a character with no class rows has no band and no link to a class page", run: classPage.characterWithNoClassRowsHasNoBand },
  { lane: "pages", name: "another class's slug, an unknown slug and an unknown character are 404 pages", run: classPage.otherAddressesAre404 },
  { lane: "pages", name: "a session page shows the recap of its fixture session and answers 404 for a session, a character or a start that is not there", run: session.sessionPageShowsTheUpload },
  { lane: "pages", name: "the first piece of a run shows the whole run, and its earlier and later links step between runs", run: runs.aRunsPageShowsTheWholeRun },
  { lane: "pages", name: "a piece inside a run redirects to the run's first piece, and a number that is no piece is a 404", run: runs.aPieceInsideARunRedirectsToItsFirst },
  { lane: "pages", name: "a run page says where the clear time stands among the runs of its level bracket, and hides the strip when there are none to compare", run: runPage.aRunPageSaysWhereTheClearTimeStands },
  { lane: "pages", name: "a run page splits its bosses as the time from entering against the median and the fastest tenth of the other runs", run: runPage.aRunPageSplitsItsBossesAgainstTheServer },
  { lane: "pages", name: "a run page lists its deaths with their time, killer and the boss they came before, and says so when it had none", run: runPage.aRunPageListsItsDeaths },
  { lane: "pages", name: "a run page needs a run of the character that began at that second", run: runPage.aRunPageNeedsARunOfTheCharacter },
  { lane: "pages", name: "the character page and the session page link the runs they list", run: runPage.characterAndSessionPagesLinkTheirRuns },
  { lane: "pages", name: "a dungeon drawn from plans splits kill places by level, so three kills at one spot three levels apart land on three plans", run: dungeonPlans.dungeonPlacesSplitByLevel },
  { lane: "pages", name: "a dungeon drawn from plans places a kill place by where each plan has floor, with no height too, and by the frames where none has", run: dungeonPlans.dungeonPlacesFollowTheFloor },
  { lane: "pages", name: "a dungeon page drawn from plans credits the plans' terrain, pins a boss on its plan and lists the bosses no kill reached", run: dungeonPlans.dungeonPagePinsBossesOnTheirPlans },
  { lane: "pages", name: "a dungeon with no plans keeps its floor pictures and their credit", run: dungeonPlans.dungeonWithoutPlansKeepsItsCredit },
  { lane: "pages", name: "a run page in a dungeon drawn from plans pins each kill on the plan its height chooses", run: dungeonPlans.runPagePutsKillsOnTheirPlans },
  { lane: "pages", name: "a shared run joins the uploads of one run by its token or by boss kills within 15 seconds, links the players' run pages and shows the earliest kill of each boss", run: runShared.aSharedRunJoinsTheUploadsOfOneRun },
  { lane: "pages", name: "runs whose tokens differ are not one run however close their boss kills are, and a run with no other upload says so", run: runShared.runsWithDifferentTokensAreNotOneRun },
  { lane: "api", name: "the session list holds a run once, and the show of a piece inside it answers with the run", run: runs.theApiListsRunsNotPieces },
  { lane: "pages", name: "the talent page of a spec draws each tree in the game layout with the pick rate of every talent, a dimmed 0% for one nobody took and one choice node", run: talents.specDrawsItsTrees },
  { lane: "pages", name: "the talents list leads each spec with its most common tree split", run: talents.talentsListLeadsWithTheSplit },
  { lane: "browser", name: "the browser has no window", independent: true, run: browser.hasNoWindow },
  { lane: "browser", name: "the map art is installed", independent: true, run: browser.mapArtIsServed },
  { lane: "browser", name: "a session page draws the zone's map tiles behind its route", run: session.sessionRouteDrawsMapArt },
  { lane: "browser", name: "a character page draws the world's map tiles behind its route", run: session.characterHeadDrawsMapArt },
  { lane: "browser", name: "the map page draws density without a key, from /map/density, and sends nothing to the public API", run: keys.mapDensityNeedsNoKey },
  { lane: "browser", name: "the map page draws live land from a detail file after a deep zoom in the Survey look only, and asks for no detail file in the Game look or before the zoom", run: mapLive.deepZoomDrawsLiveLandInSurveyOnly },
  { lane: "browser", name: "an absent detail manifest, a detail file that answers 500 and one of the wrong size leave the map's tiles and throw nothing", run: mapLive.liveLandFailuresLeaveTheTiles },
  { lane: "browser", name: "a detail Worker that will not load makes the live land give up after its first file and keeps the tiles", run: mapLive.liveLandGivesUpWhenItsWorkerWillNotLoad },
  { lane: "browser", name: "the key pages run clean at 1280", run: browser.pagesRunClean },
  { lane: "browser", name: "the narrow pages fit at 390", run: browser.narrowPagesFit },
  { lane: "browser", name: "every code block of the developer docs has a copy button that copies its text, and the endpoints show example responses", run: talents.copyButtonsCopyTheirBlock },
  { lane: "browser", name: "search suggests while typing", run: browser.searchSuggestsWhileTyping },
  { lane: "browser", name: "the personal map's and the character page's trail sliders open at Full history, trim the trail a step left and draw it whole again at the right end", run: browser.trailSlidersTrimTheTrail },
  { lane: "browser", name: "every date on a character page and a session page is rewritten into the contract's form with an exact hover text", run: browser.datesReadInTheBrowser },
  { lane: "browser", name: "a character's head counts its figures up to their full values while the walked cells draw in, and shows the finished head at once under reduced motion", run: figures.characterPlaysItsHistoryBack },
  { lane: "owner", name: `a character page shows the Skills, Reputation and Records of the app from the lines uploaded, drops each with its sharing group and shows it again once the group is back`, run: goals.goalsPageShowsSkillsReputationAndRecords },
  { lane: "owner", name: "a character page shows the Gear it wears in 19 slots with quality, enchant and gem line and tooltips, from a session read alone and then with a newer one, the character's latest stats in the centre, and the same gear and stats when the newer session is decoded first", run: gear.gearShowsWhatTheCharacterWears },
  { lane: "owner", name: "a character with gear and no stat lines shows its Gear with no stat groups", run: gear.characterWithGearAndNoStatsShowsNoStatGroups },
  { lane: "owner", name: "a character whose sessions read no gear has no Gear section or link, and its overview still shows", run: gear.characterWithoutGearHasNoGearSection },
  { lane: "owner", name: "three sessions of one character, stored newest first or oldest first, show the same gear: the newest reading of a slot whole, and a tooltip read just before its enchant line kept", run: gear.gearOfSessionsDoesNotDependOnTheirOrder },
  { lane: "owner", name: "a session with item, enchant and gem ids too large for their columns still stores: the page answers 200, drops those lines and shows four gems", run: gear.oversizedIdsAndGemListsStoreAndThePageAnswers },
  { lane: "owner", name: "an item's icon by id answers the game's art or a 404, both with a public five-minute cache, and a non-numeric or eight-digit id is a 404", run: gear.itemIconByIdAnswersArtOr404 },
  { lane: "owner", name: "a skill a character unlearned shows under Unlearned with its rank and last-held day, one under an empty expanded header too, and one under a collapsed header or renamed between reads stays learned", run: unlearned.unlearnedSkillsShowWhereAndWhenTheyWereHeld },
  { lane: "owner", name: "the owner sees a toast for a new feat once, and a visitor sees none", run: owner.ownerSeesNewFeatOnce },
  { lane: "owner", name: "the admin ingest chart paints the stacked bars it draws and every key swatch in a colour, and its thin lines hold their width", serial: "aging", run: figures.adminStacksAndKeysArePainted },
  { lane: "owner", name: "the admin opens the admin pages privately, /admin/api counts the upload and a character asked for by name, /admin/clients shows the install clients, and /admin/characters finds the characters", run: admin.adminSeesTheApiCalls },
  { lane: "owner", name: "a character the owner made private has no class page, world map or trails for a visitor, and has them again once public", run: classPage.hiddenCharacterHidesItsClassPage },
  { lane: "pages", name: "a boss fight three players logged is one fight with every player they saw, their figures, creatures and what each did", run: fights.aFightLoggedByThreePlayersIsOneFightWithEveryPlayer },
  { lane: "pages", name: "a fight page names who landed the last hits of a death through the players of the upload that saw them", run: fights.aFightPageNamesWhoLandedTheLastHitsOfADeath },
  { lane: "pages", name: "a player nobody uploaded has a page with the gear, talents and stats others logged, and no character page", run: fights.aPlayerNobodyUploadedHasAPage },
  { lane: "pages", name: "a player with a character links its page and the character page links back", run: fights.aPlayerWithACharacterLinksItsPage },
  { lane: "pages", name: "a player's fights come newest first in pages of 25 by cursor", run: fights.aPlayersFightsPageByCursor },
  { lane: "pages", name: "the encounter page lists the fight with its top damage player and the run page links the fights of the run", run: fights.theEncounterAndRunPagesLinkTheFight },
  { lane: "owner", name: "a character the owner made private has no run page for a visitor, and keeps it for its owner", run: runPage.aPrivateCharactersRunPageIsHidden },
  { lane: "owner", name: "a shared run lists the loot of the public players that show their economy with AHledger values, and each roll once with its winner named only when public", serial: true, run: runShared.aSharedRunListsLootAndRollsOfPublicPlayers },
  { lane: "owner", name: "a private player of a shared run is named without a link to everyone, gives no loot, and still gives its boss kill times", serial: true, run: runShared.aPrivatePlayerOfASharedRunGivesOnlyBossTimes },
  { lane: "owner", name: "the owner turns the session pages off and a visitor gets a 404 while the owner keeps the page", run: session.sessionSwitchHidesThePage },
  { lane: "owner", name: "the four account pages load under one section nav and the old settings address redirects", run: account.accountPagesLoadUnderOneNav },
  { lane: "owner", name: "a character's privacy modal opens, closes with Escape, gives focus back, and its Show economy switch changes the public page", serial: "economy", run: account.privacyModalOpensClosesAndSaves },
  { lane: "owner", name: "the storage page lists only the uploads of the last 24 hours and its history lists the older ones too", serial: "aging", run: account.storageListsOnlyTheLastDay },
  { lane: "owner", name: "the storage totals match the parts, size and sessions the install's status reports", run: account.storageTotalsMatchTheUpload },
  { lane: "owner", name: "the upload history, served one upload to a page, lists every upload once in both directions, across a tie of one minute, and answers an old ?page and an address past the end", serial: "aging", run: account.historyKeysetPagesThroughEveryUploadOnce },
  { lane: "owner", name: "the sessions page needs a sign-in", run: bands.bandsNeedASignIn },
  { lane: "owner", name: "the Sessions tab follows Account in the section nav and the page is headed Sessions with the map credit", run: bands.bandsPageHasItsTabAndCredit },
  { lane: "owner", name: "the sessions page lists runs newest first, 12 to a page with the hero on the first band only, and Show more repeats none and leaves no zero in a totals line", run: bands.bandsListNewestFirstAndPage },
  { lane: "owner", name: "a run of two characters lists the main one first with its level range and the other with its own rate, a tie keeps the character that started first, and the figure is XP an hour", run: bands.bandsShowTheCastAndTheRate },
  { lane: "owner", name: "a run at level 60 shows gold an hour, a gain with no sign, and ends its totals with what was earned and spent", run: bands.bandsShowGoldAtTheCap },
  { lane: "owner", name: "a run under 900 seconds of play draws no rate", run: bands.bandsLeaveOutTheRateOfAShortRun },
  { lane: "owner", name: "a grouped run ends with a With row of five other players, friends and guild first, then the most seconds, with +1 more for the rest, leaves out the account's own characters, and a run with no group has no row", run: bands.bandsNameTheOtherPlayersOfARun },
  { lane: "owner", name: "the sessions page picker narrows to one character's runs and answers 404 for a character of another install", run: bands.bandsPickerNarrowsAndRefusesStrangers },
  { lane: "owner", name: "the account home and a character's session list keep their session cards", run: bands.bandsLeaveTheOldCardsAlone },
  { lane: "owner", name: "a band of a run with no path points draws the sheet of its zone with no route marks, and a band with a route still draws its route", run: bands.bandsWithNoRouteDrawTheSheetOfTheirZone },
  { lane: "owner", name: "a privacy switch sends and gets back one component, the changed character's, and scans no part", serial: true, run: account.privacySwitchRerendersOnlyItsCharacter },
  { lane: "owner", name: "an old /account anchor (#keys, #uploads, #delete, #sharing) lands on the page that holds its section", run: account.oldAnchorsLandOnTheirPages },
  { lane: "owner", name: "a click in the privacy modal's side margin and a drag out of it leave it open, and a backdrop click closes it", run: account.modalClosesOnlyOnABackdropClick },
  { lane: "owner", name: "the feats page shows the catalog to a visitor and one character on compare and mine, and a feat has its own page", serial: "economy", run: feats.featsHubFollowsTheScope },
  { lane: "owner", name: "the account's own profession pages show its characters and stay private", run: own.ownProfessionPagesShowTheAccount },
  { lane: "owner", name: "the account's own Tailoring page holds nothing of a character from another install, which everyone's page shows", run: own.ownPagesLeaveOutOtherInstalls },
  { lane: "owner", name: "the account's own earnings page shows the figures of its gathers and crafts at vendor prices, with reagent cost and profit, places and the map link, and stays private", run: earnings.ownEarningsPageShowsTheAccount },
  { lane: "owner", name: "the earnings page's item search and sorts follow the address and fall back on unknown values", run: earnings.ownEarningsItemsSearchAndSort },
  { lane: "owner", name: "an item opened on the earnings page shows where it comes from, or its reagents with quantity, price and cost", run: earnings.ownEarningsItemDetail },
  { lane: "owner", name: "the earnings page ranks a profession's places over two pages by rate, total gold or time spent, puts places under five minutes last, and leaves a craft with an unpriced reagent out of cost and profit", run: earnings.ownEarningsRanksPlacesAndLeavesUncostedCraftsOut },
  { lane: "owner", name: "the earnings page prices each haul at the value of its own day or at today's, with the chip, the other figure, the copy and the switch of each basis, and links keep the basis", serial: true, run: earningsPrices.earningsPricesAtTheTimeAndCurrent },
  { lane: "owner", name: "the earnings items table sorts by price change at either basis and puts an item with no value last", serial: true, run: earningsPrices.earningsItemsSortByPriceChange },
  { lane: "owner", name: "a place that ranks differently at the time and at current prices shows the rank move on the earnings page and the map list, and Open in map keeps the basis", serial: true, run: earningsPrices.placesShowTheirRankMoveAtBothBases },
  { lane: "owner", name: "an item's detail pairs the two prices with at the time first, and money from sales is the same at both bases while what is held follows the basis", serial: true, run: earningsPrices.itemDetailPairsTheBasesAndKeepsSoldMoney },
  { lane: "owner", name: "hauls before the first price on record use the first price and the page says where the record starts, only for a period that holds such hauls", serial: true, run: earningsPrices.pricesBeforeTheRecordUseTheFirstOne },
  { lane: "owner", name: "the map ranks the same places as the earnings page, one numbered pin for each row of the page shown, and stays private", run: mapPlaces.mapRanksTheSamePlacesAsTheEarningsPage },
  { lane: "owner", name: "the map keeps the profession, period, sort and page in its links, opens on the zone of the best place and links a place in another zone", run: mapPlaces.mapKeepsTheChoicesAndOpensOnTheBestZone },
  { lane: "owner", name: "the map without a profession is unchanged, a visitor sees the world map, a character with no gathers gets a plain note and a character of another install is a 404", run: mapPlaces.mapWithoutPlacesIsUnchanged },
  { lane: "owner", name: "the earnings page narrows to one character, refuses a character of another install with 404 and says so for an empty period", run: earnings.ownEarningsFollowsTheCharacterAndPeriod },
  { lane: "owner", name: "the account's own camps page shows its campfire visit and sits among its thirteen own pages", run: own.ownCampsPageShowsTheAccount },
  { lane: "owner", name: "the account's own world map shows its characters' rides and flights and stays private", run: map.ownMapShowsTheAccount },
  { lane: "owner", name: "an upload with a session outside the accepted window is refused, and forged or overlapping sessions are flagged, never counted and never on a board, a feat's top or the shared items", run: plausibility.forgedUploadsAreRefusedOrFlaggedAndNeverRank },
  { lane: "owner", name: "the development sign-in sets an HttpOnly remember cookie that lasts 30 days", serial: "remember", run: remember.signInSetsRememberCookie },
  { lane: "owner", name: "the remember cookie alone, without the session cookie, still opens /account", serial: "remember", run: remember.rememberCookieAloneSignsIn },
  { lane: "owner", name: "signing out clears the remember cookie, and the old cookie no longer signs in", serial: "remember", run: remember.signOutEndsTheRememberedSignIn },
  { lane: "owner", name: "a fight a private character logged stays public while the character's own page is hidden", serial: true, run: fights.aPrivateUploadersFightStaysPublic },
  { lane: "owner", name: "a claimed name its player hides leaves the player page and the fight page for \"a player\" with its figures kept, a claim with another id hides it too, and showing it brings it back", serial: true, run: claims.aHiddenClaimedNameLeavesTheFightAndThePlayerPage },
  { lane: "owner", name: "a second account's claim of a claimed name moves it, and an empty claim list of the first leaves it there", serial: true, run: claims.aSecondAccountsClaimMovesTheName },
  { lane: "owner", name: "an install of another account is refused a claimed name with 409 name_held, an install of the claimant's account is not", serial: true, run: claims.anInstallOfAnotherAccountCannotUploadAClaimedName },
  { lane: "owner", name: "a claim at sign-in takes a name from its player's unlinked install, and the install holds it again after it links and sends its manifest", serial: true, run: claims.anUnlinkedInstallGetsItsClaimedNameBackOnceLinked },
  { lane: "owner", name: "the login page offers Battle.net and no Google, the Google redirect and callback are 404, and the account page has no Google row or Unlink button", serial: true, run: signin.loginOffersBattlenetAlone },
  { lane: "owner", name: "an install of an account with no Battle.net links again to an account that has one and its characters move; an install of an account with Battle.net stays", serial: true, run: signin.aLinkMovesAnInstallOfAnAccountWithoutBattlenet },
  { lane: "owner", name: "Battle.net sign-in and the claim button ask for openid wow.profile, or the Battle.net button is disabled where no client id is set", run: signin.battlenetSignInAsksForTheCharacterList },
  { lane: "owner", name: "a visitor with no cookies still gets the public pages with the edge cache headers and no cookie", independent: true, run: remember.visitorKeepsTheEdgeCache },
  { lane: "renames", name: "a character sent under a new name with its GUID keeps its history, its old addresses answer 301, and another install's GUID, a malformed GUID and a manifest without one rename nothing", independent: true, run: renames.aRenamedCharacterKeepsItsHistory },
  { lane: "bnet", name: "the Battle.net commands enroll uploaders and combat log players, read their profile and sections from a stand-in for Blizzard, keep the trimmed sections and the catalog names, ask with If-Modified-Since, count misses, leave them alone on a slow-down, restart a name another character took, refuse a body that lacks its keys and do nothing without a client id, and the guild page lists, sorts, pages and filters a roster, leaves hidden names out, redirects a stale slug and answers 404 for an unknown guild", independent: true, run: bnet.commandsReadTheProfilesAndSections },
  { lane: "bnet", name: "AHledger's import is unchanged, a market cell reads one source at a time (Blizzard's once it is fresh and has 7 of 8 days, AHledger's again when it goes stale), a second read market in a cell is refused by the index, an unmapped house writes no prices, and the item page credits AHledger only on AHledger rows", independent: true, serial: true, run: auctions.blizzardPricesServeACellOnlyWhenFreshAndWarm },
  { lane: "bnet", name: "item icons the art map lacks are learned from Blizzard's item media, served from the site's own copy or the art's own file, a 404 item is marked and not asked again until due, a lost copy is fetched again, and nothing is asked without a client id", independent: true, serial: true, run: itemIcons.learnedItemIconsAreServedAndMissesWait },
  { lane: "pulse", name: "a session two hours ago lights Azeroth today on the front page (counts only for a hardcore death) and the 24-hour traffic of /map/traffic, and the world map, not a character's own, carries the Timelapse control", independent: true, run: pulse.theWorldLooksLive },
  { lane: "removal", name: `${ECHO} on two installs of one account: a sync of one keeps the other's parts, and a part only one lists goes when it drops it`, run: installs.twoInstallsKeepEachOthersParts },
  { lane: "removal", name: "removal answers and empties the status", run: removal.removalAnswersAndEmptiesStatus },
  { lane: "removal", name: "the stranger install's upload is removed too", run: removal.strangerIsRemoved },
  { lane: "removal", name: "the character is no longer served", run: removal.characterIsNoLongerServed },
  { lane: "removal", name: "an install that unlinks from its account loses sight of the account's characters, which stay on the account, unlinking twice changes nothing, and it can link again", run: installs.unlinkKeepsTheAccountsCharactersAndAllowsLinkingAgain },
  { lane: "removal", name: "removing one character removes only it and frees its name, a name nobody holds or another install holds removes nothing", run: installs.removingOneCharacterKeepsTheRest },
  { lane: "removal", name: "the owner of a character sees its Highest balance until the economy group is removed, though the opening balance rows stay stored", run: goals.ownerHighestBalanceFollowsEconomy },
  { lane: "removal", name: "the Hardcore memorial shows the Danger Cliff, the odds form, the newest public fallen and a Death Replay, and a private fallen character's replay is a 404", run: hardcore.hardcoreMemorialShowsTheCliffTheOddsAndTheFallen },
  { lane: "removal", name: "an account with no character sees its profession page in the plain state", run: own.accountWithNoCharacterSeesThePlainState },
  { lane: "removal", name: "an account with no character sees its camps page in the plain state", run: own.accountWithNoCharacterSeesTheCampsPlainState },
  { lane: "removal", name: "the admin reads the errors an upload held on /admin/errors, with their totals, versions and last stack, and no character page, public API answer or account page shows any of their text", run: errors.adminReadsTheErrorsAndNoOneElseDoes },
  { lane: "removal", name: "the lane's API keys are deleted again", run: keys.keysAreDeleted },
];

function usage(message) {
  console.error(`${message}\nusage: node e2e/run.mjs [--url http://127.0.0.1:<port>] [--only ${LANES.join("|")}] [--keep <dir>] [--browser <path>]\n(without --url the lane reads E2E_URL)`);
  process.exit(2);
}

function parseArguments(argv) {
  const options = {};
  for (let at = 0; at < argv.length; at += 2) {
    const flag = argv[at];
    if (flag === "--leave") {
      options.leave = true;
      at -= 1;
      continue;
    }
    if (!["--url", "--only", "--keep", "--browser"].includes(flag) || argv[at + 1] === undefined) usage(`unknown or incomplete argument ${flag}`);
    options[flag.slice(2)] = argv[at + 1];
  }
  return options;
}

const options = parseArguments(process.argv.slice(2));
const target = options.url ?? process.env.E2E_URL;
if (!target) usage("no server given");
let base;
try {
  base = new URL(target);
} catch {
  usage(`${target} is not a URL`);
}
if (!LOCAL_HOSTS.includes(base.hostname)) {
  console.error(`the lane only runs against a local server: ${base.hostname} is refused, because the lane deletes what it uploads`);
  process.exit(2);
}
const only = options.only ? options.only.split(",") : LANES;
for (const lane of only) if (!LANES.includes(lane)) usage(`unknown lane ${lane}`);

const gate = await Gate.start(base.origin, SERVER_CONNECTIONS);
const http = new Http(gate.origin);
const ctx = {
  http,
  base: gate.origin,
  client: new InstallClient(gate.origin, INSTALL_LABEL, http.fetch),
  stranger: new InstallClient(gate.origin, STRANGER_LABEL, http.fetch),
  jar: new Jar(),
  keyJar: new Jar(),
  keepDir: options.keep ?? path.join(os.tmpdir(), "scarlet-web-e2e-shots"),
  browserPath: options.browser ?? null,
  browser: null,
};

const EOL = "\n";
const indented = (message) => String(message).split(EOL).map((line) => `  ${line}`).join(EOL);
const STAGES = [["keys"], ["upload", "api", "pages", "browser", "renames", "pulse", "bnet"], ["owner"], ["removal"]];
const AT_ONCE = { owner: 3 };
const uploaded = Promise.withResolvers();
let failed = 0;
let skipped = 0;
let total = 0;

async function runLane(lane) {
  const lines = [];
  const checks = REGISTRY.filter((entry) => entry.lane === lane);
  const run = async (check) => {
    let at = performance.now();
    const took = () => `${(performance.now() - at).toFixed(0).padStart(5)}ms`;
    total += 1;
    try {
      if (lane !== "keys" && lane !== "upload" && lane !== "removal" && !check.independent) {
        const ready = await uploaded.promise;
        if (!ready) throw new Skip("the upload lane did not finish cleanly");
        at = performance.now();
      }
      await check.run(ctx);
      lines.push(`ok   ${took()}  ${check.lane}  ${check.name}`);
    } catch (error) {
      if (error instanceof Skip) {
        skipped += 1;
        lines.push(`skip ${check.lane} ${check.name}: ${error.message}`);
        return;
      }
      failed += 1;
      lines.push(`FAIL ${took()}  ${check.lane}  ${check.name}`, indented(error.message));
    }
  };
  const atOnce = AT_ONCE[lane] ?? 1;
  if (atOnce === 1 || !checks.some((check) => check.serial)) {
    for (const check of checks) await run(check);
  } else {
    let next = 0;
    let running = 0;
    let exclusive = false;
    const busy = new Set();
    await new Promise((done) => {
      const settled = (check) => {
        running -= 1;
        if (check.serial === true) exclusive = false;
        busy.delete(check.serial);
        if (running === 0 && next >= checks.length) done();
        else start();
      };
      const start = () => {
        while (next < checks.length) {
          const check = checks[next];
          const admitted = check.serial === true ? running === 0 : !exclusive && running < atOnce && (check.serial === undefined || !busy.has(check.serial));
          if (!admitted) return;
          next += 1;
          running += 1;
          if (check.serial === true) exclusive = true;
          if (check.serial !== undefined) busy.add(check.serial);
          run(check).then(() => settled(check), () => settled(check));
          if (check.serial === true) return;
        }
      };
      start();
    });
  }
  if (lane === "upload") uploaded.resolve(!lines.some((line) => line.startsWith("FAIL")));
  return lines;
}

process.on("SIGINT", () => process.exit(130));
process.on("SIGTERM", () => process.exit(143));
const started = performance.now();
const stageWalls = [];
try {
  for (const stage of STAGES) {
    const lanes = stage.filter((lane) => lane === "keys" || lane === "upload" || (lane === "removal" && !options.leave) || only.includes(lane));
    const at = performance.now();
    for (const lines of await Promise.all(lanes.map(runLane))) console.log(lines.join(EOL));
    stageWalls.push(`${stage.join("+")}: ${((performance.now() - at) / 1000).toFixed(1)}s`);
  }
} finally {
  ctx.browser?.stopNow();
  gate.close();
}
const counts = [...http.counts].map(([limiter, count]) => `${limiter} ${count}`).join(", ");
console.log(`requests by limiter: ${counts}; repeated after a server reset: ${gate.retried}`);
console.log(stageWalls.join(", "));
console.log(`e2e: ${total} checks, ${failed} failed, ${skipped} skipped, ${((performance.now() - started) / 1000).toFixed(1)}s`);
process.exit(failed > 0 ? 1 : 0);
