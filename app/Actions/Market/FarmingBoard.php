<?php

namespace App\Actions\Market;

use App\Actions\Public\ResolveNames;
use App\Jobs\RefreshFarmingBoard;
use App\Support\FarmingBoardKept;
use App\Support\FarmingFilter;
use App\Support\FarmingKind;
use App\Support\FarmingSort;
use App\Support\NameKind;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Totals from FarmingBoardKept
 * @phpstan-import-type Ranked from FarmingBoardKept
 */
class FarmingBoard
{
    public function __construct(
        private readonly BuildFarmingBoard $build,
        private readonly ResolveNames $names,
    ) {}

    /**
     * One page of the farming board (docs/DESIGN.md, Market Atlas): the sources whose players' solo loot made the most gold an
     * hour over the last 30 UTC days, each valued by `ItemValues` and capped by what the market sells, with the names of the page
     * and the totals of the windows of the kind asked for, null under the character minimum. The ranked rows of a filter, every kind
     * of them, are kept for `scarlet.farming_cache_seconds` (10 minutes), whatever the kind, the order or the page. A board past that age
     * is still served, for six times as long, while `RefreshFarmingBoard` ranks it again off the request, and the schedule keeps the unfiltered board
     * warm. Only a filter nobody has read for that long is built by the request that asks, while the others wait for it.
     *
     * @return array{rows: list<array<string, mixed>>, more: bool, ranked: int, totals: Totals|null, scanned_at: string|null}
     */
    public function handle(FarmingFilter $filter, int $offset, int $limit): array
    {
        $board = $this->kept($filter);
        $kind = $filter->kind?->value;
        $rows = array_values(array_filter($board['rows'], fn (array $row): bool => $kind === null || $row['kind'] === $kind));
        $rows = self::sorted($rows, $filter->sort);
        $page = array_slice($rows, $offset, $limit + 1);

        return [
            'rows' => $this->named(array_slice($page, 0, $limit)),
            'more' => count($page) > $limit,
            'ranked' => count($rows),
            'totals' => $board['totals'][$kind ?? FarmingSources::ALL] ?? null,
            'scanned_at' => $board['scanned_at'],
        ];
    }

    /** @return Ranked */
    private function kept(FarmingFilter $filter): array
    {
        $kept = FarmingBoardKept::get($filter);
        if ($kept === null) {
            return $this->build->handle($filter);
        }
        if (time() - $kept['at'] >= (int) config('scarlet.farming_cache_seconds')) {
            RefreshFarmingBoard::dispatch($filter->reading());
        }

        return $kept['board'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sorted(array $rows, FarmingSort $sort): array
    {
        $column = match ($sort) {
            FarmingSort::Rate => 'copper',
            FarmingSort::Windows => 'windows',
            FarmingSort::Hours => 'hours',
        };
        usort($rows, fn (array $a, array $b): int => [$b[$column], $a['kind'], $a['id']] <=> [$a[$column], $b['kind'], $b['id']]);

        return $rows;
    }

    /**
     * The page's rows with the names of their sources, zones and top items, and the page each links to.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function named(array $rows): array
    {
        $names = $this->names;
        $of = fn (FarmingKind $kind): array => array_values(array_map(fn (array $row): int => (int) $row['id'], array_filter($rows, fn (array $row): bool => $row['kind'] === $kind->value)));
        $creatures = $names->handle(NameKind::Npc, $of(FarmingKind::Creature));
        $objects = $names->handle(NameKind::Object, $of(FarmingKind::Object));
        $items = $names->handle(NameKind::Item, array_values(array_filter(array_column($rows, 'top'), fn (mixed $id): bool => $id !== null)));
        $zoneIds = array_values(array_unique(array_filter([...array_column($rows, 'zone_id'), ...array_map(fn (array $row): ?int => in_array($row['kind'], [FarmingKind::Zone->value, FarmingKind::Fishing->value], true) ? $row['id'] : null, $rows)], fn (mixed $id): bool => $id !== null)));
        $zones = $zoneIds === [] ? [] : DB::table('zones')->whereIn('id', $zoneIds)->pluck('name', 'id')->all();

        return array_map(function (array $row) use ($creatures, $objects, $items, $zones): array {
            $kind = FarmingKind::from((string) $row['kind']);
            $id = (int) $row['id'];
            $zoneId = $row['zone_id'] === null || in_array($kind, [FarmingKind::Zone, FarmingKind::Fishing], true) ? null : (int) $row['zone_id'];
            $name = match ($kind) {
                FarmingKind::Creature => $creatures[$id] ?? 'Creature '.$id,
                FarmingKind::Object => $objects[$id] ?? 'Object '.$id,
                FarmingKind::Zone, FarmingKind::Fishing => $zones[$id] ?? 'Zone '.$id,
            };

            return [
                ...$row,
                'name' => $name,
                'path' => $kind->page($id),
                'zone' => $zoneId === null ? null : ['id' => $zoneId, 'name' => $zones[$zoneId] ?? 'Zone '.$zoneId, 'path' => FarmingKind::Zone->page($zoneId)],
                'top_name' => $row['top'] === null ? null : ($items[(int) $row['top']] ?? 'Item '.$row['top']),
            ];
        }, $rows);
    }
}
