<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blizzard's character profiles (docs/DESIGN.md, Battle.net game data): one row per character name and region, one
 * trimmed body per section a tier keeps, and the names the bodies leave out. Nothing reads the tables yet; the
 * scheduler fills them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnet_characters', function (Blueprint $table): void {
            $table->id();
            $table->string('region', 8);
            $table->string('name_key', 64);
            $table->string('name', 64);
            $table->unsignedBigInteger('battlenet_id')->nullable();
            $table->smallInteger('tier');
            $table->unsignedBigInteger('expect_id')->nullable();
            $table->smallInteger('level')->nullable();
            $table->smallInteger('class_id')->nullable();
            $table->smallInteger('race_id')->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('faction', 16)->nullable();
            $table->smallInteger('ruleset_id')->nullable();
            $table->integer('achievement_points')->nullable();
            $table->timestampTz('last_login_at')->nullable();
            $table->string('last_modified', 64)->nullable();
            $table->timestampTz('sections_login_at')->nullable();
            $table->unsignedBigInteger('guild_id')->nullable();
            $table->string('guild_slug', 96)->nullable();
            $table->string('guild_name', 96)->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('next_at')->useCurrent();
            $table->smallInteger('misses')->default(0);
            $table->timestampsTz();
            $table->unique(['region', 'name_key']);
            $table->index('battlenet_id');
        });
        DB::statement('create index bnet_characters_due on bnet_characters (next_at)');

        Schema::create('bnet_character_sections', function (Blueprint $table): void {
            $table->unsignedBigInteger('character_id');
            $table->smallInteger('section');
            $table->jsonb('body');
            $table->timestampTz('fetched_at');
            $table->primary(['character_id', 'section']);
            $table->foreign('character_id')->references('id')->on('bnet_characters')->cascadeOnDelete();
        });

        Schema::create('bnet_catalog', function (Blueprint $table): void {
            $table->string('kind', 16);
            $table->unsignedBigInteger('id');
            $table->string('name', 255);
            $table->primary(['kind', 'id']);
        });
    }
};
