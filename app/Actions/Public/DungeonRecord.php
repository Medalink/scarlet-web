<?php

namespace App\Actions\Public;

use App\Actions\Rollups\DungeonRuns;
use App\Actions\Rollups\LootItems;
use App\Support\DungeonMaps;
use App\Support\KillerKind;
use App\Support\KillerRows;
use App\Support\LootFilter;
use App\Support\LootView;
use App\Support\NameKind;
use App\Support\Rollup;
use App\Support\RollupRead;
use App\Support\Server;
use Illuminate\Support\Facades\DB;

class DungeonRecord
{
    /** The items of the dungeon-wide loot table. */
    public const int LOOT = 12;

    public function __construct(
        private readonly RollupRead $read,
        private readonly ResolveScope $resolveScope,
        private readonly ListRulesets $rulesets,
        private readonly DungeonRuns $runs,
        private readonly DungeonRunSeries $series,
        private readonly DungeonBosses $bosses,
        private readonly DungeonKillPlaces $places,
        private readonly LootItems $loot,
    ) {}

    /**
     * Everything the dungeon page and `/public/dungeons/{instance}` show: the runs (null while fewer than
     * `scarlet.min_characters` characters ran it), clear times and runs by day, the bosses with their drops, the
     * dungeon-wide loot, the creatures met, what killed characters, the floor maps and the creatures with kill places.
     * `{instance}` is the instance map id; its zone is `-{instance}`, and any zone row with that instance id. Null when
     * the ruleset is unknown or neither the catalog, the zones nor the runs know the instance.
     *
     * @return array<string, mixed>|null
     */
    public function handle(int $instance, ?string $ruleset, Server $server): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, $server);
        $facts = DungeonMaps::instance($instance);
        $zones = $this->zoneIds($instance);
        if ($scope === null || ($facts === null && ! $this->recorded($instance, $zones))) {
            return null;
        }
        $ids = $scope->ids;
        $runs = $this->runs->handle($ids, $instance)[0] ?? null;
        $name = $facts['name'] ?? $runs['name'] ?? DB::table('zones')->where('instance_id', $instance)->orderBy('id')->value('name') ?? 'Instance '.$instance;

        return [
            'scope' => $scope,
            'rulesets' => $this->rulesets->handle(),
            'instance' => $instance,
            'name' => (string) $name,
            'raid' => $facts['raid'] ?? false,
            'levels' => $facts['levels'] ?? null,
            'wings' => $facts['wings'] ?? [],
            'runs' => $runs,
            'series' => $runs === null ? null : $this->series->handle($ids, $instance, $facts['raid'] ?? false),
            'bosses' => $this->bosses->handle($instance, $facts['bosses'] ?? [], $ids),
            'deaths' => $this->read->rows($this->read->shown(
                $this->read->from(Rollup::DeathsDailyRuleset, $ids)->selectRaw('sum(deaths) as deaths, distinct_count(rollup(characters)) as characters')->whereIn('zone_id', $zones),
            ))[0] ?? null,
            'killers' => $this->killers($zones, $ids),
            'creatures' => $this->creatures($zones, $ids),
            'loot' => $this->loot->handle(new LootFilter(LootView::Items, -$instance), 0, self::LOOT)['rows'],
            'floors' => $this->floors($instance, $zones),
            'places' => $this->places->handle($instance),
        ];
    }

    /** @param  list<int>  $zones */
    private function recorded(int $instance, array $zones): bool
    {
        return DB::table('zones')->whereIn('id', $zones)->exists() || DB::table('dungeon_runs')->where('instance_id', $instance)->exists();
    }

    /** @return non-empty-list<int> the negative instance id and the ids of the zones recorded under the instance */
    private function zoneIds(int $instance): array
    {
        $own = DB::table('zones')->where('instance_id', $instance)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return array_values(array_unique([-$instance, ...$own]));
    }

    /**
     * The floor maps (DungeonMaps), each boss with the id of the creature of that name when one is known: the one met in
     * this dungeon, else the one with the most votes for the name.
     *
     * @param  list<int>  $zones
     * @return list<array<string, mixed>> name, credit, yards, src, width, height, bosses (name, x, y, npc_id)
     */
    private function floors(int $instance, array $zones): array
    {
        $floors = DungeonMaps::floors($instance);
        $names = array_values(array_unique(array_column(array_merge([], ...array_column($floors, 'bosses')), 'name')));
        $named = $names === [] ? [] : DB::table('names')->where('kind', NameKind::Npc->value)->whereIn('name', $names)->orderBy('votes')->orderByDesc('id')->get(['id', 'name'])->all();
        $met = $named === [] ? [] : array_column($this->read->rows(
            $this->read->from(Rollup::CreatureFactsDaily, null)->select('npc_id')->whereIn('zone_id', $zones)->whereIn('npc_id', array_column($named, 'id'))->groupBy('npc_id'),
        ), 'npc_id');
        $known = [];
        foreach ([$named, array_filter($named, fn (object $row): bool => in_array($row->id, $met))] as $rows) {
            foreach ($rows as $row) {
                $known[$row->name] = (int) $row->id;
            }
        }

        return array_map(fn (array $floor): array => [...$floor, 'bosses' => array_map(
            fn (array $boss): array => [...$boss, 'npc_id' => $known[$boss['name']] ?? null],
            $floor['bosses'],
        )], $floors);
    }

    /**
     * @param  list<int>  $zones
     * @param  int|list<int>|null  $ids
     * @return list<array<string, mixed>> kind, killer, deaths, npc_id
     */
    private function killers(array $zones, int|array|null $ids): array
    {
        return KillerRows::shown($this->read->rows($this->read->shown(
            $this->read->from(Rollup::DeathsDailyRuleset, $ids)
                ->selectRaw('killer_kind as kind, killer, sum(deaths) as deaths, distinct_count(rollup(characters)) as characters')
                ->selectRaw('(select n.id from names n where n.kind = ? and killer_kind is distinct from ? and n.name = killer order by n.votes desc limit 1) as npc_id', [NameKind::Npc->value, KillerKind::Player->value])
                ->whereIn('zone_id', $zones)->whereNotNull('killer')->groupBy('killer_kind', 'killer')->orderByRaw('sum(deaths) desc')->orderBy('killer')->limit(8),
        )));
    }

    /**
     * The creatures met most in the dungeon with the kills of each over the same rulesets.
     *
     * @param  list<int>  $zones
     * @param  int|list<int>|null  $ids
     * @return list<array<string, mixed>> npc_id, name, sightings, level_min, level_max, classification, kills
     */
    private function creatures(array $zones, int|array|null $ids): array
    {
        $rows = $this->read->rows($this->read->shown(
            $this->read->from(Rollup::CreatureFactsDaily, $ids)
                ->selectRaw("npc_id, (select n.name from names n where n.kind = 'npc' and n.id = npc_id order by n.votes desc, n.name limit 1) as name")
                ->selectRaw('sum(sightings) as sightings, min(npc_level) as level_min, max(npc_level) as level_max, max(classification) as classification, distinct_count(rollup(characters)) as characters')
                ->whereIn('zone_id', $zones)->groupBy('npc_id')->orderByRaw('sum(sightings) desc')->orderBy('npc_id')->limit(15),
        ));
        if ($rows === []) {
            return [];
        }
        $kills = array_column($this->read->rows($this->read->shown(
            $this->read->from(Rollup::KillsDailyRuleset, $ids)->selectRaw('npc_id, sum(kills) as kills, distinct_count(rollup(characters)) as characters')->whereIn('npc_id', array_column($rows, 'npc_id'))->groupBy('npc_id'),
        )), 'kills', 'npc_id');

        return array_map(fn (array $row): array => [...$row, 'kills' => (int) ($kills[$row['npc_id']] ?? 0)], $rows);
    }
}
