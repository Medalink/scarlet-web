<?php

namespace App\Actions\Public;

use App\Support\Bounty;
use App\Support\Cursor;
use App\Support\DungeonMaps;
use App\Support\LootCounted;
use App\Support\LootListing;
use App\Support\LootRead;
use App\Support\LootSourceKind;
use App\Support\NameKind;
use App\Support\Rollup;
use App\Support\RollupRead;
use App\View\Format;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What the database still lacks, one tab of `/bounties` at a time: the records a sighting, a kill or a kill place would complete. */
class ListBounties
{
    public const int PAGE = 25;

    public function __construct(private readonly RollupRead $read) {}

    /**
     * One page of a tab, nearest to complete first, then by name. A row carries the record's own facts only: no character is counted or named.
     *
     * @return array{rows: list<array{id: int, name: string, need: string, level: string|null, zone: string|null}>, next: string|null}
     */
    public function handle(Bounty $view, int $offset): array
    {
        $records = match ($view) {
            Bounty::Creatures => $this->creatures($offset),
            Bounty::Objects => $this->objects($offset),
            Bounty::Quests => $this->quests($offset),
            Bounty::Dungeons => $this->dungeons($offset),
        };
        [$page, $next] = Cursor::page($records, $offset, self::PAGE);
        $facts = match ($view) {
            Bounty::Creatures => $this->creatureFacts(array_column($page, 'id')),
            Bounty::Objects => $this->objectZones(array_column($page, 'id')),
            Bounty::Quests, Bounty::Dungeons => [],
        };

        return [
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'need' => $view->need($row['killed'], $row['have']),
                'level' => $row['level'] ?? ($facts[$row['id']]['level'] ?? null),
                'zone' => $facts[$row['id']]['zone'] ?? null,
            ], $page),
            'next' => $next,
        ];
    }

    /**
     * Creatures with a name that were killed and never looted, then those seen and never killed.
     *
     * @return list<array{id: int, name: string, killed: bool, have: int, level: string|null}>
     */
    private function creatures(int $offset): array
    {
        $looted = fn (): Builder => LootRead::Loot->within(DB::table(LootCounted::Windows->value.' as lw'))
            ->where('lw.source_kind', LootSourceKind::Creature->value)->whereColumn('lw.source_id', 'k.npc_id')->select(DB::raw('1'));
        $killed = $this->read->shown(DB::table(Rollup::KillsDailyRuleset->value.' as k')->whereNotExists($looted())
            ->groupBy('k.npc_id')->havingRaw('sum(k.kills) > 0')->selectRaw('k.npc_id, true as killed'));
        $unkilled = $this->read->shown(DB::table(Rollup::CreatureFactsDaily->value.' as f')
            ->whereNotExists(DB::table(Rollup::KillsDailyRuleset->value.' as k')->whereColumn('k.npc_id', 'f.npc_id')->select(DB::raw('1')))
            ->groupBy('f.npc_id')->selectRaw('f.npc_id, false as killed'));
        $rows = $this->read->rows(DB::query()->fromSub($killed->unionAll($unkilled), 'b')
            ->joinLateral(NameKind::Npc->topName('b.npc_id'), 'nm')
            ->orderByDesc('b.killed')->orderBy('nm.name')->orderBy('b.npc_id')
            ->offset($offset)->limit(self::PAGE + 1)->select('b.npc_id', 'b.killed', 'nm.name'));

        return array_map(fn (array $row): array => ['id' => (int) $row['npc_id'], 'name' => (string) $row['name'], 'killed' => (bool) $row['killed'], 'have' => 0, 'level' => null], $rows);
    }

    /**
     * Objects with a name and fewer than `Bounty::OBJECT_WINDOWS` loot windows, the ones with most first.
     *
     * @return list<array{id: int, name: string, killed: bool, have: int, level: string|null}>
     */
    private function objects(int $offset): array
    {
        $windows = $this->read->shown(LootListing::ofObjects($this->read->table(LootCounted::Windows->value, null))
            ->where('source_kind', LootSourceKind::Object->value)->groupBy('source_id')->selectRaw('source_id, sum(windows) as windows'));
        $rows = $this->read->rows(DB::query()->fromSub(DB::table('names')->where('kind', NameKind::Object->value)->select('id')->distinct(), 'o')
            ->leftJoinSub($windows, 'w', 'w.source_id', '=', 'o.id')
            ->joinLateral(NameKind::Object->topName('o.id'), 'nm')
            ->whereRaw('coalesce(w.windows, 0) < ?', [Bounty::OBJECT_WINDOWS])
            ->orderByRaw('coalesce(w.windows, 0) desc')->orderBy('nm.name')->orderBy('o.id')
            ->offset($offset)->limit(self::PAGE + 1)->selectRaw('o.id, nm.name, coalesce(w.windows, 0) as windows'));

        return array_map(fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'killed' => false, 'have' => (int) $row['windows'], 'level' => null], $rows);
    }

    /**
     * Quests with a name that were accepted and never turned in.
     *
     * @return list<array{id: int, name: string, killed: bool, have: int, level: string|null}>
     */
    private function quests(int $offset): array
    {
        $open = $this->read->shown(DB::table(Rollup::QuestsDailyRuleset->value)->groupBy('quest_id')->havingRaw('sum(accepts) > 0 and sum(turn_ins) = 0')->select('quest_id'));
        $rows = $this->read->rows(DB::query()->fromSub($open, 'q')->joinLateral(NameKind::Quest->topName('q.quest_id'), 'nm')
            ->orderBy('nm.name')->orderBy('q.quest_id')->offset($offset)->limit(self::PAGE + 1)->select('q.quest_id', 'nm.name'));

        return array_map(fn (array $row): array => ['id' => (int) $row['quest_id'], 'name' => (string) $row['name'], 'killed' => false, 'have' => 0, 'level' => null], $rows);
    }

    /**
     * Instances of the catalog with fewer than `Bounty::INSTANCE_PLACES` counted kill places, the ones with most first.
     *
     * @return list<array{id: int, name: string, killed: bool, have: int, level: string|null}>
     */
    private function dungeons(int $offset): array
    {
        $catalog = DungeonMaps::catalog();
        if ($catalog === []) {
            return [];
        }
        $have = $this->read->rows(DB::table('kill_places')->where('counted', true)->whereIn('instance_id', array_keys($catalog))
            ->groupBy('instance_id')->havingRaw('count(distinct character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->selectRaw('instance_id, count(*) as places'));
        $places = array_column($have, 'places', 'instance_id');
        $records = [];
        foreach ($catalog as $id => $facts) {
            $count = (int) ($places[$id] ?? 0);
            if ($count < Bounty::INSTANCE_PLACES) {
                $records[] = ['id' => $id, 'name' => $facts['name'] ?? 'Instance '.$id, 'killed' => false, 'have' => $count, 'level' => $facts['levels'] === null ? null : Format::creatureLevel($facts['levels'][0], $facts['levels'][1])];
            }
        }
        usort($records, fn (array $a, array $b): int => [-$a['have'], $a['name'], $a['id']] <=> [-$b['have'], $b['name'], $b['id']]);

        return array_slice($records, $offset, self::PAGE + 1);
    }

    /**
     * The level range and the zone most sightings of each creature were in.
     *
     * @param  list<int>  $ids
     * @return array<int, array{level: string|null, zone: string|null}>
     */
    private function creatureFacts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->read->rows(DB::table(Rollup::CreatureFactsDaily->value)->whereIn('npc_id', $ids)->whereNotNull('npc_level')->groupBy('npc_id', 'zone_id')
            ->selectRaw('npc_id, zone_id, min(npc_level) as low, max(npc_level) as high, sum(sightings) as seen'));
        $facts = [];
        foreach ($rows as $row) {
            $id = (int) $row['npc_id'];
            $facts[$id]['low'] = min($facts[$id]['low'] ?? PHP_INT_MAX, (int) $row['low']);
            $facts[$id]['high'] = max($facts[$id]['high'] ?? PHP_INT_MIN, (int) $row['high']);
            if ($row['zone_id'] !== null && (int) $row['seen'] > ($facts[$id]['most'] ?? 0)) {
                $facts[$id]['most'] = (int) $row['seen'];
                $facts[$id]['zone_id'] = (int) $row['zone_id'];
            }
        }
        $zones = $this->zoneNames(array_values(array_filter(array_column($facts, 'zone_id'))));

        return array_map(fn (array $fact): array => ['level' => Format::creatureLevel($fact['low'], $fact['high']) ?: null, 'zone' => $zones[$fact['zone_id'] ?? 0] ?? null], $facts);
    }

    /**
     * The zone most loot windows of each object were opened in.
     *
     * @param  list<int>  $ids
     * @return array<int, array{level: null, zone: string|null}>
     */
    private function objectZones(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->read->rows(LootListing::ofObjects($this->read->table(LootCounted::Windows->value, null))
            ->where('source_kind', LootSourceKind::Object->value)->whereIn('source_id', $ids)->whereNotNull('zone_id')
            ->groupBy('source_id', 'zone_id')->orderByRaw('sum(windows) desc')->selectRaw('source_id, zone_id'));
        $top = [];
        foreach ($rows as $row) {
            $top[(int) $row['source_id']] ??= (int) $row['zone_id'];
        }
        $zones = $this->zoneNames(array_values($top));

        return array_map(fn (int $zone): array => ['level' => null, 'zone' => $zones[$zone] ?? null], $top);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function zoneNames(array $ids): array
    {
        return $ids === [] ? [] : DB::table('zones')->whereIn('id', $ids)->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all();
    }
}
