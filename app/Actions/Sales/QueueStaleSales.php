<?php

namespace App\Actions\Sales;

use App\Jobs\RebuildCharacterSales;
use App\Support\SalesInputs;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class QueueStaleSales
{
    private const string CURSOR = 'sales:rebuild-after';

    /**
     * Queue a rebuild of the next characters whose sales rows are missing or were built from other parts than the
     * ones they have now (docs/DESIGN.md, Sales and holdings): a character with parts of `loot`, `economy`, `imports`
     * or `names` and no summary, or a summary whose `source_at` is not the time of its newest such part, whose
     * `source_parts` is not their number or whose `source_digest` is not the digest of their ids (part times have a
     * precision of one second, so other parts can have the same newest time and number). At most
     * `scarlet.sales.backfill_limit` characters are queued, on the backfill queue, whatever else that queue holds: a job
     * is unique per character, so a character already waiting is not queued twice. A cursor in the durable cache walks
     * the characters in id order, so a character that keeps failing is tried once a pass and cannot hold the others
     * back. A tick aggregates the parts of the next `scarlet.sales.scan_limit` characters after the cursor and no
     * others, so its cost does not grow with the table; the cursor stops at the last character queued when the queue
     * limit was reached, otherwise at the last character looked at, and is dropped after the last character so the
     * next tick starts the next pass from the start.
     * The query names its `having` in raw SQL because it compares the stored summary with an aggregate of the parts,
     * which the query builder cannot express; it binds no values (the digest is `SalesInputs::PARTS_DIGEST`).
     *
     * @return int characters queued
     */
    public function handle(): int
    {
        $cache = Cache::store('durable');
        $stored = $cache->get(self::CURSOR);
        $after = is_numeric($stored) ? (int) $stored : null;
        $scan = (int) config('scarlet.sales.scan_limit');
        $limit = (int) config('scarlet.sales.backfill_limit');

        $window = DB::table('characters')
            ->when($after !== null, fn ($query) => $query->where('id', '>', $after))
            ->orderBy('id')
            ->limit($scan)
            ->pluck('id');
        if ($window->isEmpty()) {
            $cache->forget(self::CURSOR);

            return 0;
        }

        $characters = DB::table('parts')
            ->leftJoin('character_sale_summaries as summaries', 'summaries.character_id', '=', 'parts.character_id')
            ->whereIn('parts.group_key', SalesInputs::GROUPS)
            ->when($after !== null, fn ($query) => $query->where('parts.character_id', '>', $after))
            ->where('parts.character_id', '<=', (int) $window->last())
            ->groupBy('parts.character_id', 'summaries.character_id', 'summaries.source_at', 'summaries.source_parts', 'summaries.source_digest')
            ->havingRaw('summaries.character_id is null or summaries.source_at is distinct from max(parts.created_at) or summaries.source_parts <> count(*) or summaries.source_digest is distinct from '.SalesInputs::PARTS_DIGEST)
            ->orderBy('parts.character_id')
            ->limit($limit)
            ->pluck('parts.character_id');

        foreach ($characters as $characterId) {
            RebuildCharacterSales::dispatch((int) $characterId, true);
        }
        $this->moveCursor($cache, $characters->count() >= $limit ? (int) $characters->last() : (int) $window->last(), $window->count() < $scan && $characters->count() < $limit);

        return $characters->count();
    }

    private function moveCursor(Repository $cache, int $to, bool $passDone): void
    {
        if ($passDone) {
            $cache->forget(self::CURSOR);

            return;
        }
        $cache->forever(self::CURSOR, $to);
    }
}
