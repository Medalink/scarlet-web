<?php

namespace App\Actions\Public;

use App\Support\Rollup;
use App\Support\RollupRead;
use App\Support\Server;
use Illuminate\Support\Carbon;

class WorldTraffic
{
    public const int HOURS = 24;

    public function __construct(private readonly ResolveScope $resolveScope, private readonly RollupRead $read) {}

    /**
     * Seconds played in each zone in each of the last 24 whole UTC hours, for the map's timelapse: `hours` are the
     * hours' start times in epoch seconds, oldest first, and each zone's `seconds` follows them. A zone is listed only
     * when `min_characters` distinct characters played in it over the 24 hours, and an hour fewer played in is 0. Null when
     * the ruleset is not known.
     *
     * @return array{hours: list<int>, zones: list<array{id: int, seconds: list<float>}>}|null
     */
    public function handle(?string $ruleset): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, Server::All);
        if ($scope === null) {
            return null;
        }
        $end = now()->startOfHour();
        $start = $end->copy()->subHours(self::HOURS);
        $hours = [];
        for ($at = $start->copy(); $at->lt($end); $at->addHour()) {
            $hours[] = $at->getTimestamp();
        }

        $shown = $this->read->shown(
            $this->read->from(Rollup::PlayHourlyRuleset, $scope->ids)
                ->selectRaw('zone_id')
                ->where('bucket', '>=', $start)
                ->where('bucket', '<', $end)
                ->whereNotNull('zone_id')
                ->groupBy('zone_id'),
            $scope->ids,
        );
        $zones = array_map(fn (array $row): int => (int) $row['zone_id'], $this->read->rows($shown));
        if ($zones === []) {
            return ['hours' => $hours, 'zones' => []];
        }

        $rows = $this->read->rows($this->read->shown(
            $this->read->from(Rollup::PlayHourlyRuleset, $scope->ids)
                ->selectRaw('zone_id, bucket, (sum(ms) / 1000.0)::float as seconds')
                ->where('bucket', '>=', $start)
                ->where('bucket', '<', $end)
                ->whereIn('zone_id', $zones)
                ->groupBy('zone_id', 'bucket'),
            $scope->ids,
        ));
        $slot = array_flip($hours);
        $seconds = array_fill_keys($zones, array_fill(0, self::HOURS, 0.0));
        foreach ($rows as $row) {
            $index = $slot[Carbon::parse((string) $row['bucket'])->getTimestamp()] ?? null;
            if ($index !== null) {
                $seconds[(int) $row['zone_id']][$index] = round((float) $row['seconds'], 1);
            }
        }
        ksort($seconds);

        return ['hours' => $hours, 'zones' => array_map(fn (int $id): array => ['id' => $id, 'seconds' => array_values($seconds[$id])], array_keys($seconds))];
    }
}
