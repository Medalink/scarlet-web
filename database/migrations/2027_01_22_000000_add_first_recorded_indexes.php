<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes on `(item_id, at)` of `loot_drops`, `item_flows` and `crafts` and on `(quest_id, at)` of `quest_events`. `/atlas`
 * reads the earliest counted row of an item or a quest with one ordered index scan and `limit 1` for each id; with only
 * the `(character_id, at)` indexes each of those read every chunk in full. The four are hypertables, which take no
 * `concurrently`, so each chunk's index is built in its own transaction (`timescaledb.transaction_per_chunk`) and an
 * insert waits for one chunk at most (docs/HOSTING.md, The migration rule).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('create index if not exists loot_drops_item_id_at_index on loot_drops (item_id, at) with (timescaledb.transaction_per_chunk)');
        DB::statement('create index if not exists item_flows_item_id_at_index on item_flows (item_id, at) with (timescaledb.transaction_per_chunk)');
        DB::statement('create index if not exists crafts_item_id_at_index on crafts (item_id, at) with (timescaledb.transaction_per_chunk)');
        DB::statement('create index if not exists quest_events_quest_id_at_index on quest_events (quest_id, at) with (timescaledb.transaction_per_chunk)');
    }
};
