<?php

namespace App\Actions\Market;

use App\Actions\Public\ItemValues;
use App\Actions\Public\ResolveNames;
use App\Support\FarmingFilter;
use App\Support\FarmingKind;
use App\Support\FarmingSort;
use App\Support\FarmingWorth;
use App\Support\NameKind;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type Totals array{windows: int, seconds: float, characters: int, first_at: string, last_at: string}
 * @phpstan-type Board array{rows: list<array<string, mixed>>, totals: array<string, Totals|null>, scanned_at: string|null}
 */
class FarmingBoard
{
    private const int CHUNK = 5000;

    private const int LOCK_SECONDS = 120;

    private const int WAIT_SECONDS = 60;

    public function __construct(
        private readonly FarmingSources $sources,
        private readonly ItemValues $values,
        private readonly MarketVolumes $volumes,
        private readonly ResolveNames $names,
    ) {}

    /**
     * One page of the farming board (docs/DESIGN.md, Market Atlas): the sources whose players' solo loot made the most gold an
     * hour over the last 30 UTC days, each valued by `ItemValues` and capped by what the market sells, with the names of the page
     * and the totals of the windows of the kind asked for, null under the character minimum. The ranked rows of a filter, every kind
     * of them, are kept for `scarlet.farming_cache_seconds` (10 minutes), whatever the kind, the order or the page, and a cold
     * filter is built by one request while the others wait for it.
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

    /** @return Board */
    private function kept(FarmingFilter $filter): array
    {
        $key = self::key($filter);

        return self::stored($key) ?? Cache::lock(self::lockKey($filter), self::LOCK_SECONDS)->block(self::WAIT_SECONDS, function () use ($key, $filter): array {
            $kept = self::stored($key);
            if ($kept !== null) {
                return $kept;
            }
            $board = $this->capped(fn (): array => $this->rank($filter));
            Cache::put($key, $board, (int) config('scarlet.farming_cache_seconds'));

            return $board;
        });
    }

    /**
     * Runs a build under `scarlet.farming_build_seconds` instead of the page's statement cap, which the 30 day scan of the
     * windows outgrew, and puts the cap it found back.
     *
     * @param  callable(): Board  $build
     * @return Board
     */
    private function capped(callable $build): array
    {
        $page = (string) DB::scalar("select current_setting('statement_timeout')");
        DB::statement('select set_config(?, ?, false)', ['statement_timeout', (string) ((int) config('scarlet.farming_build_seconds') * 1000)]);

        try {
            return $build();
        } finally {
            DB::statement('select set_config(?, ?, false)', ['statement_timeout', $page]);
        }
    }

    /** @return Board|null */
    private static function stored(string $key): ?array
    {
        /** @var Board|null $board */
        $board = Cache::get($key);

        return $board;
    }

    private static function key(FarmingFilter $filter): string
    {
        return 'market-farming:'.$filter->reading();
    }

    private static function lockKey(FarmingFilter $filter): string
    {
        return 'market-farming-build:'.$filter->reading();
    }

    /** @return Board */
    private function rank(FarmingFilter $filter): array
    {
        $read = $this->sources->handle($filter);
        $ids = [];
        foreach ($read['sources'] as $source) {
            foreach (array_keys($source['items']) as $id) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        $worth = $this->values->handle($ids);
        $sold = $this->volumes->handle($ids);
        $vendor = $this->vendor($ids);

        $rows = [];
        foreach ($read['sources'] as $source) {
            $hours = $source['seconds'] / 3600;
            $rate = FarmingWorth::perHour($source['items'], $hours, $worth['values'], $vendor, $sold);
            $rows[] = [
                'kind' => $source['kind'], 'id' => $source['id'], 'windows' => $source['windows'], 'hours' => $hours,
                'sessions' => $source['sessions'], 'characters' => $source['characters'],
                'level_min' => $source['level_min'], 'level_max' => $source['level_max'], 'zone_id' => $source['zone_id'],
                'copper' => $rate['copper'], 'capped' => $rate['capped'], 'top' => $rate['top'],
            ];
        }

        return ['rows' => $rows, 'totals' => $read['totals'], 'scanned_at' => $worth['scanned_at']];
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

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function vendor(array $ids): array
    {
        $vendor = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (DB::table('items')->whereIn('item_id', $chunk)->where('sell_price', '>', 0)->get(['item_id', 'sell_price']) as $row) {
                $vendor[(int) $row->item_id] = (int) $row->sell_price;
            }
        }

        return $vendor;
    }
}
