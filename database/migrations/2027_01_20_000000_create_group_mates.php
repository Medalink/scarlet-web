<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The other players a character was grouped with in a session (docs/ROWS.md, decoder version 25): `group_mates`, one row
 * per session and player (social). The rows fill when the scheduler decodes the stored sessions again for the new decoder
 * version (docs/DESIGN.md, Re-decode), so no upload format changes and a session not yet decoded again has no row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_mates', function (Blueprint $table): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $table->string('who', 64);
            $table->string('class_file', 32)->nullable();
            $table->boolean('friend');
            $table->boolean('guild_mate');
            $table->unsignedInteger('seconds');
            $table->index(['character_id', 'session_start']);
            $table->index(['character_id', 'at']);
        });

        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', ['group_mates', '7 days']);
    }
};
