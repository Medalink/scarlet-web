<?php

namespace App\Actions\Sales;

use App\Jobs\RebuildCharacterSales;
use App\Support\SalesInputs;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class QueueStaleSales
{
    private const string CURSOR = 'sales:rebuild-after';

    /**
     * Queue a rebuild of the next characters whose sales rows are missing or were built from other parts than the
     * ones they have now (docs/DESIGN.md, Sales and holdings): a character with parts of `loot`, `economy`, `imports`
     * or `names` and no summary, or a summary whose `source_at` is not the time of its newest such part or whose
     * `source_parts` is not their number. At most
     * `scarlet.sales.backfill_limit` characters are queued, on the backfill queue, and nothing while that queue still
     * holds jobs. A cursor in the durable cache walks the characters in id order, so a character that keeps failing is
     * tried once a pass and cannot hold the others back; a pass that finds nothing starts the next one from the start.
     * The query names its `having` in raw SQL because it compares the stored summary with an aggregate of the parts,
     * which the query builder cannot express; it binds no values.
     *
     * @return int characters queued
     */
    public function handle(): int
    {
        if (Queue::size((string) config('scarlet.queues.backfill')) > 0) {
            return 0;
        }
        $after = Cache::store('durable')->get(self::CURSOR);

        $characters = DB::table('parts')
            ->leftJoin('character_sale_summaries as summaries', 'summaries.character_id', '=', 'parts.character_id')
            ->whereIn('parts.group_key', SalesInputs::GROUPS)
            ->when(is_int($after), fn ($query) => $query->where('parts.character_id', '>', $after))
            ->groupBy('parts.character_id', 'summaries.character_id', 'summaries.source_at', 'summaries.source_parts')
            ->havingRaw('summaries.character_id is null or summaries.source_at is distinct from max(parts.created_at) or summaries.source_parts <> count(*)')
            ->orderBy('parts.character_id')
            ->limit((int) config('scarlet.sales.backfill_limit'))
            ->pluck('parts.character_id');

        if ($characters->isEmpty()) {
            Cache::store('durable')->forget(self::CURSOR);

            return 0;
        }
        foreach ($characters as $characterId) {
            RebuildCharacterSales::dispatch((int) $characterId, true);
        }
        Cache::store('durable')->forever(self::CURSOR, (int) $characters->last());

        return $characters->count();
    }
}
