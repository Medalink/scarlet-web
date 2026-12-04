<?php

namespace App\Actions\Public\Character;

use Illuminate\Support\Facades\DB;

/** The XP an hour the characters of one class and ruleset made in each zone, per ten-level bracket (`zone_rates_bracket`). */
class LevellingZones
{
    /**
     * Every zone of every bracket from the lowest up to `$bracket` that at least `$min` characters played and earned experience in, bracket by bracket,
     * the fastest zone of each first. A zone whose median is no experience (a city, the cap) is left out.
     *
     * @return list<array{zoneId: int, zone: string, bracket: array{0: int, 1: int}, characters: int, q1: int, median: int, q3: int}>
     */
    public function handle(string $class, int $rulesetId, int $bracket, int $min): array
    {
        return array_values(DB::table('zone_rates_bracket as z')->join('zones', 'zones.id', '=', 'z.zone_id')
            ->where('z.ruleset_id', $rulesetId)->where('z.class', $class)->where('z.bracket', '<=', $bracket)->where('z.n', '>=', $min)
            ->where('z.median', '>', 0)
            ->orderBy('z.bracket')->orderByDesc('z.median')->orderBy('z.zone_id')
            ->get(['z.zone_id', 'zones.name', 'z.bracket', 'z.n', 'z.q1', 'z.median', 'z.q3'])
            ->map(fn (object $row): array => [
                'zoneId' => (int) $row->zone_id,
                'zone' => (string) $row->name,
                'bracket' => [max(1, (int) $row->bracket), (int) $row->bracket + 9],
                'characters' => (int) $row->n,
                'q1' => (int) round((float) $row->q1),
                'median' => (int) round((float) $row->median),
                'q3' => (int) round((float) $row->q3),
            ])->all());
    }
}
