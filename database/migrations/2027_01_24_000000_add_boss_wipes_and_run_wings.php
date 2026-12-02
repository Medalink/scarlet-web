<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decoder version 31 (docs/ROWS.md): `boss_wipes`, one row per lost boss fight; `boss_kills.duration_ms`, the fight
 * length; and `dungeon_runs.wing`, `wipes` and `subzones`. Rows stored before it have null until the
 * scheduler decodes their sessions again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boss_kills', function (Blueprint $table): void {
            $table->integer('duration_ms')->nullable();
        });

        Schema::table('dungeon_runs', function (Blueprint $table): void {
            $table->string('wing', 80)->nullable();
            $table->smallInteger('wipes')->nullable();
            $table->jsonb('subzones')->nullable();
        });

        Schema::create('boss_wipes', function (Blueprint $table): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $table->integer('encounter_id');
            $table->string('name', 128)->nullable();
            $table->integer('instance_id')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->decimal('hp_pct', 5, 2)->nullable();
            $table->index(['character_id', 'session_start']);
            $table->index(['character_id', 'at']);
            $table->index(['instance_id', 'encounter_id']);
        });
        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', ['boss_wipes', '7 days']);
    }
};
