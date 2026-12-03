<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A market now says whose prices it holds (`source`, AHledger until a Blizzard market exists) and whether its importer
 * fetches it (`pulled`, taken from the old `enabled`). `enabled` becomes "readers use this market", and the partial
 * unique index lets the database refuse two active markets for one cell (docs/DESIGN.md, Imported market prices). The
 * index is built concurrently, so the running site keeps reading and writing `markets` while it builds; an index a
 * failed run left invalid is dropped first.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('markets', 'source')) {
            Schema::table('markets', function (Blueprint $table): void {
                $table->string('source', 16)->default('ahledger');
                $table->boolean('pulled')->default(false);
            });
        }
        DB::statement("update markets set pulled = enabled where source = 'ahledger' and pulled is distinct from enabled and not exists (select 1 from markets b where b.source <> 'ahledger')");
        DB::statement('drop index concurrently if exists markets_one_active_per_cell');
        DB::statement('create unique index concurrently markets_one_active_per_cell on markets (ruleset, faction, region) where enabled');
    }
};
