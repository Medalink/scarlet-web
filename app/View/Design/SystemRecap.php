<?php

namespace App\View\Design;

use App\Support\RateKind;
use App\Support\Recap\SessionBand;
use App\View\Sc\RecapView;

/** An invented SessionRecap for /design/system: 2 h 14 min over three zones, two levels, one death, one feat. */
final class SystemRecap
{
    /**
     * @return array<string, mixed>
     */
    public static function recap(): array
    {
        $start = 1_763_920_800;
        $minutes = 134;
        $buckets = (int) ceil($minutes / 5);
        $xp = [];
        $combat = [];
        for ($i = 0; $i < $buckets; $i++) {
            $busy = $i > 3 && ! in_array($i, [12, 13, 20], true);
            $xp[] = $busy ? 900 + (($i * 37) % 11) * 260 : 120;
            $combat[] = $busy ? 150 + (($i * 53) % 9) * 15 : 20;
        }

        return [
            'v' => 1,
            'character' => 'Sable',
            'class' => 'WARLOCK',
            'start' => $start,
            'end' => $start + $minutes * 60,
            'played' => $minutes * 60 - 420,
            'level' => [31, 33],
            'zone' => 'Stranglethorn Vale',
            'title' => ['rule' => 'level', 'text' => 'Two levels in Stranglethorn Vale'],
            'xp' => ['kills' => 41200, 'dungeons' => 0, 'quests' => 9400, 'explore' => 1800, 'other' => 0],
            'runs' => 0,
            'counters' => ['kills' => 212, 'quests' => 9, 'deaths' => 1, 'foot' => 5300, 'mount' => 4200, 'levels' => 2],
            'buckets' => ['secs' => 300, 'xp' => $xp, 'combat' => $combat],
            'zones' => [
                ['name' => 'Duskwood', 'at' => 0, 'secs' => 1380],
                ['name' => 'Stranglethorn Vale', 'at' => 1380, 'secs' => 5400],
                ['name' => 'Booty Bay', 'at' => 6780, 'secs' => 1260],
            ],
            'levels' => [['level' => 32, 'at' => 3000], ['level' => 33, 'at' => 5700]],
            'moments' => [
                ['at' => 2400, 'kind' => 'discovery', 'text' => 'Discovered Nesingwary\'s Expedition'],
                ['at' => 4300, 'kind' => 'death', 'text' => 'Died to a Bloodscalp Warrior'],
                ['at' => 5200, 'kind' => 'feat', 'text' => 'Rampage reached Rare', 'feat' => 'combat.kills', 'tier' => 2],
                ['at' => 6200, 'kind' => 'boss', 'text' => 'Defeated Bhag\'thera'],
            ],
            'route' => ['sheet' => ['aspect' => 1.4, 'points' => self::path(), 'breaks' => [], 'air' => []]],
        ];
    }

    /**
     * @return list<int>
     */
    private static function path(): array
    {
        $points = [];
        for ($i = 0; $i < 60; $i++) {
            $t = $i / 59;
            $points[] = (int) round(80 + $t * 840 + sin($t * 9) * 40);
            $points[] = (int) round(500 + sin($t * 5.5) * 330 * (1 - $t * 0.3));
        }

        return $points;
    }

    /**
     * Two invented session bands over the recap: a row with two characters, and the hero with columns.
     *
     * @return array{row: SessionBand, gold: SessionBand, hero: SessionBand}
     */
    public static function bands(): array
    {
        $recap = self::recap();
        $recap['moments'] = [];
        $recap['levels'] = [['level' => 32, 'at' => 3000], ['level' => 33, 'at' => 6200]];
        $rate = ['kind' => RateKind::Xp, 'perHour' => 28_400];
        $cast = [
            ['name' => 'Sable-Vane', 'class' => 'WARLOCK', 'level' => [31, 33], 'played' => 7620, 'rate' => $rate],
            ['name' => 'Dusk-Seeker', 'class' => 'HUNTER', 'level' => [60, 60], 'played' => 2400, 'rate' => ['kind' => RateKind::Gold, 'perHour' => 314_000]],
        ];
        $row = new SessionBand(
            start: $recap['start'],
            end: $recap['end'],
            played: $recap['played'],
            href: '#',
            title: $recap['title'],
            zone: ['name' => 'Stranglethorn Vale', 'more' => 2],
            map: RecapView::route($recap),
            cast: $cast,
            totals: [[212, 'kills'], [9, 'quests'], [1, 'death']],
        );

        $gold = new SessionBand(
            start: $row->start,
            end: $row->end,
            played: $row->played,
            href: '#',
            title: ['rule' => 'gold', 'text' => '112 gold in Stranglethorn Vale'],
            zone: $row->zone,
            map: $row->map,
            cast: [$cast[1]],
            totals: [[318, 'kills'], [1, 'dungeon run']],
            earned: 1_312_000,
            spent: 192_000,
            columns: [4, 9, 16, 12, 22, 25, 18, 7, 0, 14, 20, 19, 13, 23, 17, 6, 10, 15, 9, 21, 24, 13, 8, 5],
        );

        return ['row' => $row, 'gold' => $gold, 'hero' => new SessionBand(
            start: $row->start,
            end: $row->end,
            played: $row->played,
            href: '#',
            title: $row->title,
            zone: $row->zone,
            map: $row->map,
            cast: array_slice($cast, 0, 1),
            totals: $row->totals,
            columns: [3, 8, 14, 9, 20, 26, 18, 6, 0, 13, 22, 17, 12, 24, 19, 5, 11, 15, 8, 21, 25, 14, 9, 4],
        )];
    }
}
