<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Legacy tree ranks of docs/ROWS.md, read from the `LN` lines: one row per line, which the client writes when a
 * node's committed rank changes and, with why `s`, for every ranked node at login. The latest row of a node is the
 * character's rank of it. The table fills when the scheduler decodes the stored sessions again for the new decoder
 * version (docs/DESIGN.md, Re-decode), so no upload format changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_ranks', function (Blueprint $table): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $table->integer('tree_id');
            $table->integer('node_id');
            $table->integer('entry_id');
            $table->integer('rank');
            $table->integer('old_rank')->nullable();
            $table->integer('ranks_purchased')->nullable();
            $table->integer('max_ranks')->nullable();
            $table->integer('spell_id')->nullable();
            $table->string('name')->nullable();
            $table->string('why');
            $table->index(['character_id', 'session_start']);
            $table->index(['character_id', 'tree_id', 'node_id', 'at']);
        });
        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', ['legacy_ranks', '7 days']);
    }
};
