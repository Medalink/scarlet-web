<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Which zones an instance is recorded under and whether the site knows the instance at all: the one test the dungeon page and the dungeon card share. */
final class DungeonZones
{
    /** @return non-empty-list<int> the negative instance id and the ids of the zones recorded under the instance */
    public static function ids(int $instance): array
    {
        $own = DB::table('zones')->where('instance_id', $instance)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return array_values(array_unique([-$instance, ...$own]));
    }

    /**
     * @param  array<string, mixed>|null  $facts  `DungeonMaps::instance()`
     * @param  array<string, mixed>|null  $runs  the dungeon's row of `DungeonRuns`
     */
    public static function name(int $instance, ?array $facts, ?array $runs): string
    {
        return (string) ($facts['name'] ?? $runs['name'] ?? DB::table('zones')->where('instance_id', $instance)->orderBy('id')->value('name') ?? 'Instance '.$instance);
    }

    /**
     * Whether the catalog lists the instance, or a zone or a run is recorded for it.
     *
     * @param  non-empty-list<int>  $zones  `ids()` of the instance
     */
    public static function known(int $instance, array $zones): bool
    {
        return DungeonMaps::instance($instance) !== null || DB::table('zones')->whereIn('id', $zones)->exists() || DB::table('dungeon_runs')->where('instance_id', $instance)->exists();
    }
}
