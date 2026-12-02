<?php

namespace App\Actions\Public;

use App\Actions\Rollups\DungeonRuns;
use App\Actions\Rollups\LootItems;
use App\Support\DungeonMaps;
use App\Support\DungeonZones;
use App\Support\KillerKind;
use App\Support\KillerRows;
use App\Support\LootCounted;
use App\Support\LootFilter;
use App\Support\LootRead;
use App\Support\LootSourceKind;
use App\Support\LootView;
use App\Support\MergedRuns;
use App\Support\NameKind;
use App\Support\Rollup;
use App\Support\RollupRead;
use App\Support\Server;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DungeonRecord
{
    /** The items of the dungeon-wide loot table. */
    public const int LOOT = 12;

    /** The creatures of the dungeon's creature table. */
    public const int CREATURES = 15;

    public function __construct(
        private readonly ResolveNames $names,
        private readonly RollupRead $read,
        private readonly ResolveScope $resolveScope,
        private readonly ListRulesets $rulesets,
        private readonly DungeonRuns $runs,
        private readonly DungeonRunSeries $series,
        private readonly DungeonBosses $bosses,
        private readonly DungeonKillPlaces $places,
        private readonly DungeonBossPins $pins,
        private readonly LootItems $loot,
        private readonly ResolvePlayerName $players,
    ) {}

    /**
     * Everything the dungeon page and `/public/dungeons/{instance}` show: the runs (null while fewer than
     * `scarlet.min_characters` characters ran it), clear times and runs by day, the bosses with their drops, the
     * dungeon-wide loot, the runs by wing, the creatures met, what killed characters, the floor maps (with `unplaced`,
     * the catalog bosses a plan has no pin for, which the page lists and the API leaves out) and the creatures with kill
     * places.
     * `{instance}` is the instance map id; its zone is `-{instance}`, and any zone row with that instance id. Null when
     * the ruleset is unknown or neither the catalog, the zones nor the runs know the instance.
     *
     * @return array<string, mixed>|null
     */
    public function handle(int $instance, ?string $ruleset, Server $server): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, $server);
        $facts = DungeonMaps::instance($instance);
        $zones = DungeonZones::ids($instance);
        if ($scope === null || ! DungeonZones::known($instance, $zones)) {
            return null;
        }
        $ids = $scope->ids;
        $runs = $this->runs->handle($ids, $instance)[0] ?? null;
        $name = DungeonZones::name($instance, $facts, $runs);
        $places = $this->places->handle($instance);
        $drawn = $this->floors($instance, $zones, $facts['bosses'] ?? [], $places);

        return [
            'scope' => $scope,
            'rulesets' => $this->rulesets->handle(),
            'instance' => $instance,
            'name' => $name,
            'raid' => $facts['raid'] ?? false,
            'levels' => $facts['levels'] ?? null,
            'wings' => $facts['wings'] ?? [],
            'runs' => $runs,
            'series' => $runs === null ? null : $this->series->handle($ids, $instance, $facts['raid'] ?? false),
            'bosses' => $this->bosses->handle($instance, $facts['bosses'] ?? [], $ids),
            'wingRuns' => $this->wingRuns($instance, $ids),
            'deaths' => $this->read->rows($this->read->shown(
                $this->read->from(Rollup::DeathsDailyRuleset, $ids)->selectRaw('sum(deaths) as deaths, distinct_count(rollup(characters)) as characters')->whereIn('zone_id', $zones),
            ))[0] ?? null,
            'killers' => $this->killers($zones, $ids),
            'creatures' => $this->creatures($zones, $ids),
            'loot' => $this->loot->handle(new LootFilter(LootView::Items, -$instance), 0, self::LOOT)['rows'],
            'floors' => $drawn['floors'],
            'unplaced' => $drawn['unplaced'],
            'places' => $places,
        ];
    }

    /**
     * The floor maps (DungeonMaps), each boss with the id of the creature of that name when one is known: the one met in
     * this dungeon, else the one with the most votes for the name. On an instance drawn from plans the floors hold the
     * catalog's bosses that {@see DungeonBossPins} placed, else the ones the floor's journal places hold, in game
     * order, and `unplaced` the ones neither placed.
     *
     * @param  list<int>  $zones
     * @param  list<string>  $catalog  the catalog's bosses in game order
     * @param  array{cell: int, cells: list<array{0: int, 1: int, 2: int, 3: int, 4?: int|null}>}  $places
     * @return array{floors: list<array<string, mixed>>, unplaced: list<array{name: string, npc_id: int|null}>} floors: name, credit, plan, yards, src, width, height, bosses (name, x, y, npc_id)
     */
    private function floors(int $instance, array $zones, array $catalog, array $places): array
    {
        $floors = DungeonMaps::floors($instance);
        $plans = array_any($floors, fn (array $floor): bool => $floor['plan']);
        $names = array_values(array_unique([...array_column(array_merge([], ...array_column($floors, 'bosses')), 'name'), ...($plans ? $catalog : [])]));
        $named = $names === [] ? [] : DB::table('names')->where('kind', NameKind::Npc->value)->whereIn('name', $names)->orderBy('votes')->orderByDesc('id')->get(['id', 'name'])->all();
        $met = $named === [] ? [] : array_column($this->read->rows(
            $this->read->from(Rollup::CreatureFactsDaily, null)->select('npc_id')->whereIn('zone_id', $zones)->whereIn('npc_id', array_column($named, 'id'))->groupBy('npc_id'),
        ), 'npc_id');
        $known = [];
        $creatures = [];
        foreach ([$named, array_filter($named, fn (object $row): bool => in_array($row->id, $met))] as $rows) {
            foreach ($rows as $row) {
                $known[$row->name] = (int) $row->id;
            }
        }
        foreach ($named as $row) {
            $creatures[$row->name][] = (int) $row->id;
        }
        $pins = $plans ? $this->pins->handle($instance, array_intersect_key($creatures, array_flip($catalog)), $places) + $this->journalPins($floors) : [];
        $unplaced = $plans ? array_values(array_map(fn (string $name): array => ['name' => $name, 'npc_id' => $known[$name] ?? null], array_filter($catalog, fn (string $name): bool => ! isset($pins[$name])))) : [];

        return [
            'floors' => array_map(fn (array $floor, int $n): array => [...array_diff_key($floor, ['mask' => true]), 'bosses' => array_map(
                fn (array $boss): array => [...$boss, 'npc_id' => $known[$boss['name']] ?? null],
                $plans ? array_values(array_map(fn (string $name): array => ['name' => $name, 'x' => $pins[$name]['x'], 'y' => $pins[$name]['y']], array_filter($catalog, fn (string $name): bool => ($pins[$name]['floor'] ?? null) === $n))) : $floor['bosses'],
            )], $floors, array_keys($floors)),
            'unplaced' => $unplaced,
        ];
    }

    /**
     * The boss places a plan floor carries from the game's encounter journal (docs/DESIGN.md, Bosses on plans), by name.
     *
     * @param  list<array{bosses: list<array{name: string, x: float, y: float}>}>  $floors
     * @return array<string, array{floor: int, x: float, y: float}>
     */
    private function journalPins(array $floors): array
    {
        $pins = [];
        foreach ($floors as $n => $floor) {
            foreach ($floor['bosses'] as $boss) {
                $pins[$boss['name']] ??= ['floor' => $n, 'x' => $boss['x'], 'y' => $boss['y']];
            }
        }

        return $pins;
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
        )), $this->players);
    }

    /**
     * The runs of the dungeon by wing (`dungeon_runs.wing`, from the bosses killed and the subzones walked), over the
     * merged runs ({@see MergedRuns}) so a run in several sessions is one, with a boss killed, a run shared by a group
     * counted once by its token. A wing is kept when `scarlet.min_characters` characters ran it.
     *
     * @param  int|list<int>|null  $ids
     * @return list<array{wing: string, runs: int, characters: int, median: float|null}> most run first
     */
    private function wingRuns(int $instance, int|array|null $ids): array
    {
        $rows = DB::query()->fromSub(MergedRuns::query($ids, $instance, span: true), 'r')
            ->whereNotNull('wing')->where('wing', '<>', '')->where('bosses', '>', 0)
            ->selectRaw("wing, count(distinct coalesce(run_token, character_id::text || ':' || at::text)) as runs, count(distinct character_id) as characters, percentile_cont(0.5) within group (order by inside) as median")
            ->groupBy('wing')
            ->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->orderByRaw('count(distinct character_id) desc')->orderBy('wing')
            ->get();

        return array_values($rows->map(fn (object $row): array => [
            'wing' => (string) $row->wing,
            'runs' => (int) $row->runs,
            'characters' => (int) $row->characters,
            'median' => $row->median === null ? null : (float) $row->median,
        ])->all());
    }

    /**
     * The creatures met most in the dungeon with the kills of each over the same rulesets, and `looted`, the corpses
     * of each opened for loot (every ruleset). The slots the creatures met leave free up to `CREATURES` go to the
     * creatures whose corpses were looted most, with no level, kind or sightings.
     *
     * @param  list<int>  $zones
     * @param  int|list<int>|null  $ids
     * @return list<array<string, mixed>> npc_id, name, sightings, level_min, level_max, classification, kills, looted
     */
    private function creatures(array $zones, int|array|null $ids): array
    {
        $rows = $this->read->rows($this->read->shown(
            $this->read->from(Rollup::CreatureFactsDaily, $ids)
                ->selectRaw("npc_id, (select n.name from names n where n.kind = 'npc' and n.id = npc_id order by n.votes desc, n.name limit 1) as name")
                ->selectRaw('sum(sightings) as sightings, min(npc_level) as level_min, max(npc_level) as level_max, max(classification) as classification, distinct_count(rollup(characters)) as characters')
                ->whereIn('zone_id', $zones)->groupBy('npc_id')->orderByRaw('sum(sightings) desc')->orderBy('npc_id')->limit(self::CREATURES),
        ));
        $met = array_map('intval', array_column($rows, 'npc_id'));
        $looted = $this->looted($zones, null);
        $extra = array_slice(array_values(array_diff(array_map('intval', array_keys($looted)), $met)), 0, max(0, self::CREATURES - count($rows)));
        $metLooted = array_diff($met, array_map('intval', array_keys($looted)));
        $looted += $metLooted === [] ? [] : $this->looted($zones, array_values($metLooted));
        $names = $extra === [] ? [] : $this->names->handle(NameKind::Npc, $extra);
        $rows = [...$rows, ...array_map(fn (int $npc): array => ['npc_id' => $npc, 'name' => $names[$npc] ?? null, 'sightings' => null, 'level_min' => null, 'level_max' => null, 'classification' => null], $extra)];
        $kills = $rows === [] ? [] : array_column($this->read->rows($this->read->shown(
            $this->read->from(Rollup::KillsDailyRuleset, $ids)->selectRaw('npc_id, sum(kills) as kills, distinct_count(rollup(characters)) as characters')->whereIn('npc_id', array_column($rows, 'npc_id'))->groupBy('npc_id'),
        )), 'kills', 'npc_id');

        return array_map(fn (array $row): array => [...$row, 'kills' => (int) ($kills[$row['npc_id']] ?? 0), 'looted' => (int) ($looted[$row['npc_id']] ?? 0)], $rows);
    }

    /**
     * The corpses opened for loot in the zones, most first, by creature: the most looted ones, or only `$npcs`.
     *
     * @param  list<int>  $zones
     * @param  list<int>|null  $npcs
     * @return array<int|string, mixed> looted by npc_id
     */
    private function looted(array $zones, ?array $npcs): array
    {
        return array_column($this->read->rows($this->read->shown(
            $this->read->table(LootCounted::Windows->value, null)
                ->selectRaw('source_id as npc_id, sum(windows) as looted, distinct_count(rollup(characters)) as characters')
                ->where('read', LootRead::Loot->value)->where('source_kind', LootSourceKind::Creature->value)->whereIn('zone_id', $zones)
                ->when($npcs !== null, fn (Builder $query): Builder => $query->whereIn('source_id', $npcs ?? []))
                ->groupBy('source_id')->orderByRaw('sum(windows) desc')->orderBy('source_id')->limit(self::CREATURES),
        )), 'looted', 'npc_id');
    }
}
