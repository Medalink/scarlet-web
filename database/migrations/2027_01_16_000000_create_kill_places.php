<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the player stood when a creature died inside an instance (docs/ROWS.md, `kill_places`, the `KP` line): the
 * creature, the instance and the world position in tenths of yards. The table fills when a session with `KP` lines
 * is decoded, which is every session of an addon that writes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kill_places', function (Blueprint $table): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $table->integer('npc_id');
            $table->integer('instance_id');
            $table->integer('x');
            $table->integer('y');
            $table->integer('z')->nullable();
            $table->index(['character_id', 'session_start']);
            $table->index(['character_id', 'at']);
            $table->index(['instance_id', 'npc_id']);
        });
        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', ['kill_places', '7 days']);
    }
};
