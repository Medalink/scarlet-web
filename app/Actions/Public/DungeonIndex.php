<?php

namespace App\Actions\Public;

use App\Actions\Rollups\DungeonRuns;
use App\Support\DungeonMaps;
use App\Support\PageScope;
use App\Support\Server;

class DungeonIndex
{
    public function __construct(
        private readonly ResolveScope $resolveScope,
        private readonly ListRulesets $rulesets,
        private readonly DungeonRuns $runs,
    ) {}

    /**
     * Every dungeon and raid of the catalog and every instance with counted runs that the catalog lacks, as the dungeons
     * page lists them: its facts, the runs read for the scope (null under `scarlet.min_characters` characters) and the
     * picture of its first floor. Lowest level first, then by name, then by id. Null when the ruleset is unknown.
     *
     * @return array{scope: PageScope, rulesets: list<array<string, mixed>>, instances: list<array<string, mixed>>}|null
     */
    public function handle(?string $ruleset, Server $server): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, $server);
        if ($scope === null) {
            return null;
        }
        $runs = [];
        foreach ($this->runs->handle($scope->ids) as $row) {
            $runs[(int) $row['instance_id']] = $row;
        }
        $instances = [];
        foreach (DungeonMaps::catalog() as $id => $facts) {
            $instances[$id] = ['instance' => $id, 'name' => $facts['name'] ?? (string) ($runs[$id]['name'] ?? 'Instance '.$id), 'raid' => $facts['raid'], 'levels' => $facts['levels'], 'wings' => $facts['wings']];
        }
        foreach ($runs as $id => $row) {
            $instances[$id] ??= ['instance' => $id, 'name' => (string) ($row['name'] ?? 'Instance '.$id), 'raid' => false, 'levels' => null, 'wings' => []];
        }
        $list = array_map(fn (array $instance): array => [
            ...$instance,
            'runs' => $runs[$instance['instance']] ?? null,
            'floor' => DungeonMaps::floors($instance['instance'])[0]['src'] ?? null,
        ], array_values($instances));
        usort($list, fn (array $a, array $b): int => [$a['levels'][0] ?? PHP_INT_MAX, $a['name'], $a['instance']] <=> [$b['levels'][0] ?? PHP_INT_MAX, $b['name'], $b['instance']]);

        return ['scope' => $scope, 'rulesets' => $this->rulesets->handle(), 'instances' => $list];
    }
}
