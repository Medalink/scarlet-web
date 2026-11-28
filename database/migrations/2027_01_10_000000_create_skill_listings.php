<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a session's skills list showed, from the `KN` and `SV` lines of docs/ROWS.md: the category of each skill line and
 * the header rows of the list, with whether each was collapsed. The character page reads them to tell a skill that was
 * unlearned from one that only sat under a collapsed header. The table fills when the scheduler decodes the stored
 * sessions again for the new decoder version (docs/DESIGN.md, Re-decode), so no upload format changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_listings', function (Blueprint $table): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $table->string('kind', 2);
            $table->integer('skill_id')->nullable();
            $table->string('name', 255)->nullable();
            $table->integer('category_id')->nullable();
            $table->boolean('collapsed')->nullable();
            $table->text('category_ids')->nullable();
            $table->index(['character_id', 'session_start']);
        });
        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', ['skill_listings', '7 days']);
    }
};
