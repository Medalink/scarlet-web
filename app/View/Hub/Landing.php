<?php

namespace App\View\Hub;

use App\Support\Feat;

/** The showcase content of / (the feature-showcase landing page): invented examples that follow the site's naming rule, shown beside the live hub data. */
final class Landing
{
    /**
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        return [
            'featCount' => count(Feat::cases()),
            'facts' => ['100% free & open source', 'No account required', 'Installs & updates the addon for you', 'Uploading off by default'],
            'feats' => self::feats(),
            'impact' => self::impact(),
            'planner' => self::planner(),
            'race' => self::race(),
            'ledger' => self::ledger(),
            'xp' => self::xp(),
            'alsoInApp' => ['Dark survey zone maps', 'Dungeon floor kill maps', 'Legacy talent impact', 'Account Treasury & FIFO auction sales', 'Cross-alt item search', 'Year activity heatmap', 'Weekly Digest & shareable PNG cards'],
            'farming' => self::farming(),
            'deathReplay' => self::deathReplay(),
            'directory' => self::directory(),
            'loop' => self::loop(),
            'privacy' => self::privacy(),
        ];
    }

    /**
     * @return list<array{key: string, name: string, glyph: string, tier: int, tierName: string, sub: string}>
     */
    private static function feats(): array
    {
        return [
            ['key' => 'trailblazer', 'name' => 'Trailblazer', 'glyph' => 'distance', 'tier' => 1, 'tierName' => 'Uncommon', 'sub' => '1 mi in one session'],
            ['key' => 'summit', 'name' => 'Summit', 'glyph' => 'level', 'tier' => 2, 'tierName' => 'Rare', 'sub' => 'Level 20 reached'],
            ['key' => 'unbroken', 'name' => 'Unbroken', 'glyph' => 'shield', 'tier' => 3, 'tierName' => 'Epic', 'sub' => '35 levels, 0 deaths'],
            ['key' => 'slayer', 'name' => 'Slayer', 'glyph' => 'kills', 'tier' => 4, 'tierName' => 'Legendary', 'sub' => '30,000 kills'],
            ['key' => 'veteran', 'name' => 'Veteran', 'glyph' => 'hours', 'tier' => 5, 'tierName' => 'Scarlet', 'sub' => '1,500 hours played'],
        ];
    }

    /**
     * @return array{item: string, level: int, fights: int, rows: list<array{label: string, from: string, to: string, change: string, good: bool}>}
     */
    private static function impact(): array
    {
        return [
            'item' => 'Two-handed axe upgrade + weapon enchant',
            'level' => 36,
            'fights' => 48,
            'rows' => [
                ['label' => 'Damage per second', 'from' => '84.2', 'to' => '102.6', 'change' => '+21.8%', 'good' => true],
                ['label' => 'Time to kill', 'from' => '14.8s', 'to' => '11.9s', 'change' => '-2.9s', 'good' => true],
                ['label' => 'Downtime', 'from' => '6.4s', 'to' => '4.1s', 'change' => '-36%', 'good' => true],
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string, rows: list<array{activity: string, zone: string, xp: string, risk: string, gold: string}>}>
     */
    private static function planner(): array
    {
        return [
            ['key' => 'xp', 'label' => 'Best XP', 'rows' => [
                ['activity' => 'Dungeon run', 'zone' => 'Scarlet Monastery', 'xp' => '48,200 XP', 'risk' => 'Medium', 'gold' => '6g 80s'],
                ['activity' => 'Quest chain', 'zone' => 'Stranglethorn Vale', 'xp' => '41,900 XP', 'risk' => 'Medium', 'gold' => '5g 80s'],
                ['activity' => 'Kill grind', 'zone' => 'Duskwood', 'xp' => '34,400 XP', 'risk' => 'Low', 'gold' => '3g 40s'],
            ]],
            ['key' => 'safe', 'label' => 'Safest', 'rows' => [
                ['activity' => 'Quest chain', 'zone' => 'Redridge Mountains', 'xp' => '31,200 XP', 'risk' => 'Low', 'gold' => '4g 20s'],
                ['activity' => 'Kill grind', 'zone' => 'Westfall', 'xp' => '24,700 XP', 'risk' => 'Low', 'gold' => '2g 40s'],
                ['activity' => 'Gather route', 'zone' => 'Elwynn Forest', 'xp' => '12,300 XP', 'risk' => 'Very low', 'gold' => '4g 15s'],
            ]],
            ['key' => 'gold', 'label' => 'Best Gold', 'rows' => [
                ['activity' => 'Dungeon run', 'zone' => 'Scarlet Monastery', 'xp' => '48,200 XP', 'risk' => 'Medium', 'gold' => '6g 80s'],
                ['activity' => 'Gather route', 'zone' => 'Stranglethorn Vale', 'xp' => '16,400 XP', 'risk' => 'Medium', 'gold' => '6g 40s'],
                ['activity' => 'Dungeon run', 'zone' => 'The Deadmines', 'xp' => '22,100 XP', 'risk' => 'Low', 'gold' => '5g 90s'],
            ]],
        ];
    }

    /**
     * @return array{levels: int, series: list<array{name: string, color: string, points: list<int>}>}
     */
    private static function race(): array
    {
        return [
            'levels' => 40,
            'series' => [
                ['name' => 'Sable Thorne', 'color' => '#ff2d55', 'points' => [0, 2, 5, 9, 14, 20, 26, 31, 35, 38, 40]],
                ['name' => 'Tovin Greywake', 'color' => '#2f9ec4', 'points' => [0, 1, 4, 7, 11, 15, 20, 25, 30, 34, 37]],
                ['name' => 'Maren Ashlow', 'color' => '#9a7df2', 'points' => [0, 1, 3, 5, 8, 12, 16, 21, 26, 31, 34]],
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string, query: string, columns: list<string>, rows: list<list<string>>}>
     */
    private static function ledger(): array
    {
        return [
            ['key' => 'epics', 'label' => 'Every epic looted', 'query' => 'quality = epic, sort by time', 'columns' => ['Slot', 'Source', 'Level'], 'rows' => [
                ['Two-handed weapon', 'Scarlet Monastery', '38'],
                ['Helm drop', 'Stormwind Stockade', '29'],
                ['Ring drop', 'Stranglethorn Vale', '36'],
            ]],
            ['key' => 'falls', 'label' => 'Fall-damage deaths', 'query' => 'death cause = fall, sort by level', 'columns' => ['Level', 'Zone', 'Fall'], 'rows' => [
                ['22', 'Redridge Mountains', '38 yd'],
                ['31', 'Duskwood', '52 yd'],
                ['38', 'Stranglethorn Vale', '44 yd'],
            ]],
            ['key' => 'dps', 'label' => 'Top fights by DPS', 'query' => 'fights, sort by damage per second', 'columns' => ['Target', 'DPS', 'Length'], 'rows' => [
                ['Boss in Scarlet Monastery', '121.4', '31s'],
                ['Pack in Stranglethorn Vale', '109.8', '22s'],
                ['Boss in Stormwind Stockade', '102.6', '47s'],
            ]],
        ];
    }

    /**
     * @return list<list<int>>
     */
    private static function xp(): array
    {
        $levels = [];
        for ($level = 1; $level <= 40; $level++) {
            $total = 900 + $level * 520 + intdiv($level * $level * 38, 3);
            $quests = intdiv($total * (36 + $level % 7), 100);
            $kills = intdiv($total * (44 - $level % 5), 100);
            $levels[] = [$kills, $quests, max(0, $total - $kills - $quests)];
        }

        return $levels;
    }

    /**
     * @return list<array{source: string, kind: string, gold: string, windows: string, hours: string}>
     */
    private static function farming(): array
    {
        return [
            ['source' => 'Scarlet Monastery', 'kind' => 'Dungeon', 'gold' => '9.4g', 'windows' => '212', 'hours' => '96'],
            ['source' => 'Stranglethorn Vale', 'kind' => 'Zone', 'gold' => '6.8g', 'windows' => '388', 'hours' => '241'],
            ['source' => 'The Deadmines', 'kind' => 'Dungeon', 'gold' => '5.9g', 'windows' => '274', 'hours' => '167'],
        ];
    }

    /**
     * @return array{who: string, rows: list<array{at: string, source: string, hit: string, hp: string}>}
     */
    private static function deathReplay(): array
    {
        return [
            'who' => 'Bram Kettle · Lv 44 Paladin',
            'rows' => [
                ['at' => '-0:09', 'source' => 'Pack leader, melee', 'hit' => '312', 'hp' => '71%'],
                ['at' => '-0:06', 'source' => 'Pack member, melee', 'hit' => '188', 'hp' => '52%'],
                ['at' => '-0:04', 'source' => 'Pack leader, bleed', 'hit' => '240', 'hp' => '31%'],
                ['at' => '-0:01', 'source' => 'Pack leader, melee', 'hit' => '405', 'hp' => '0%'],
            ],
        ];
    }

    /**
     * @return list<array{name: string, fact: string, href: string}>
     */
    private static function directory(): array
    {
        return [
            ['name' => 'Camps', 'fact' => 'Where and how long players rest at the campfire.', 'href' => '/camps'],
            ['name' => 'Dungeons', 'fact' => 'Runs, clear times, bosses and loot.', 'href' => '/dungeons'],
            ['name' => 'Talents', 'fact' => 'What each talent choice does to levelling and deaths.', 'href' => '/talents'],
            ['name' => 'Atlas', 'fact' => 'Newest custom items, creatures and quests and who recorded each first.', 'href' => '/atlas'],
            ['name' => 'Bounties', 'fact' => 'Creatures, objects, quests and dungeons the database still needs.', 'href' => '/bounties'],
            ['name' => 'Leaderboards', 'fact' => 'Fastest, deepest and most-decorated characters.', 'href' => '/leaderboards'],
            ['name' => 'Compare', 'fact' => 'Two characters, classes or rulesets side by side.', 'href' => '/compare'],
            ['name' => 'Developers', 'fact' => 'The public API behind every page.', 'href' => '/developers'],
        ];
    }

    /**
     * @return list<array{n: string, title: string, text: string}>
     */
    private static function loop(): array
    {
        return [
            ['n' => '1', 'title' => 'In-game addon (Scarlet)', 'text' => 'Writes a timestamped line for each step, cast, kill, death and coin. The lines stay in your game folder.'],
            ['n' => '2', 'title' => 'Windows app + ScarletData', 'text' => 'Reads those lines on your PC and draws your characters, sessions, feats, maps and loot tables.'],
            ['n' => '3', 'title' => 'Scarlet Web (opt-in)', 'text' => 'Shows what players chose to upload. Uploading is off until you turn it on.'],
        ];
    }

    /**
     * @return list<array{title: string, text: string}>
     */
    private static function privacy(): array
    {
        return [
            ['title' => 'Zero free text stored', 'text' => 'Chat and mail become counts, names and prices.'],
            ['title' => 'No account or BattleTag', 'text' => 'Uploading works without signing in.'],
            ['title' => 'Pseudonyms for others', 'text' => 'Players you meet are never named on the site.'],
        ];
    }
}
