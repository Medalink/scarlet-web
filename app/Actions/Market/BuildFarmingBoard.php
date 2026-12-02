<?php

namespace App\Actions\Market;

use App\Actions\Public\ItemValues;
use App\Support\FarmingBoardKept;
use App\Support\FarmingFilter;
use App\Support\FarmingWorth;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Ranked from FarmingBoardKept
 */
class BuildFarmingBoard
{
    private const int CHUNK = 5000;

    private const int LOCK_SECONDS = 120;

    private const int WAIT_SECONDS = 60;

    /** A board ranked this recently is the answer: the build that made it ran while this one waited for the lock. */
    private const int JUST_BUILT_SECONDS = 60;

    public function __construct(
        private readonly FarmingSources $sources,
        private readonly ItemValues $values,
        private readonly MarketVolumes $volumes,
    ) {}

    /**
     * The ranked board of a filter, every kind of source, ranked and kept unless one request ranked it a moment ago. With
     * `scarlet.farming_cache_seconds` at 0 nothing is kept, so every build ranks. One build of a reading runs at a time, and a
     * waiter blocks for longer than `scarlet.farming_build_seconds`.
     *
     * @return Ranked
     */
    public function handle(FarmingFilter $filter): array
    {
        return FarmingBoardKept::lock($filter, self::LOCK_SECONDS)->block(self::WAIT_SECONDS, function () use ($filter): array {
            $kept = FarmingBoardKept::get($filter);
            if ($kept !== null && time() - $kept['at'] < self::JUST_BUILT_SECONDS) {
                return $kept['board'];
            }
            $board = $this->capped(fn (): array => $this->rank($filter));
            FarmingBoardKept::put($filter, $board);

            return $board;
        });
    }

    /**
     * Runs a build under `scarlet.farming_build_seconds` instead of the page's statement cap, which the 30 day scan of the
     * windows outgrew, and puts the cap it found back.
     *
     * @param  callable(): Ranked  $build
     * @return Ranked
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

    /** @return Ranked */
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
