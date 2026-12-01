<?php

namespace App\Actions\Runs;

use App\Support\MergedRuns;
use Carbon\CarbonImmutable;

/** The dungeon and raid runs of a character that began inside a session, as the links its page offers. */
class ListSessionRuns
{
    /**
     * @return list<array{at: int, name: string, seconds: float, bosses: int, deaths: int}> oldest first
     */
    public function handle(int $characterId, int $from, int $to): array
    {
        $runs = MergedRuns::query(null, null, null, $characterId)
            ->havingRaw('min(at) between ? and ?', [CarbonImmutable::createFromTimestampUTC($from), CarbonImmutable::createFromTimestampUTC($to)])
            ->orderByRaw('min(at)')
            ->get();

        return array_values($runs->map(fn (object $run): array => [
            'at' => CarbonImmutable::parse((string) $run->at, 'UTC')->getTimestamp(),
            'name' => (string) ($run->name ?? 'Instance '.$run->instance_id),
            'seconds' => (float) $run->inside,
            'bosses' => (int) $run->bosses,
            'deaths' => (int) $run->deaths,
        ])->all());
    }
}
