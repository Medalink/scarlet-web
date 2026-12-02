<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blizzard's guilds and their rosters (docs/DESIGN.md, Battle.net game data, Guilds). Membership lives only in
 * `bnet_guild_members`. The guild columns of `bnet_characters` stop being written and are dropped by a later
 * migration; the guilds those columns name are copied here once, so a character whose profile has not changed since
 * is a member without being read again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnet_guilds', function (Blueprint $table): void {
            $table->id();
            $table->string('region', 8);
            $table->unsignedBigInteger('battlenet_id');
            $table->string('slug', 96);
            $table->string('name', 96);
            $table->string('faction', 16)->nullable();
            $table->smallInteger('ruleset_id')->nullable();
            $table->integer('member_count')->nullable();
            $table->timestampTz('created_ts')->nullable();
            $table->string('last_modified', 64)->nullable();
            $table->timestampTz('roster_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('next_at')->useCurrent();
            $table->smallInteger('misses')->default(0);
            $table->timestampsTz();
            $table->unique(['region', 'battlenet_id']);
            $table->index(['region', 'slug']);
            $table->index('next_at');
        });

        Schema::create('bnet_guild_members', function (Blueprint $table): void {
            $table->unsignedBigInteger('guild_id');
            $table->string('name_key', 64);
            $table->string('name', 64);
            $table->unsignedBigInteger('battlenet_id')->nullable();
            $table->smallInteger('level');
            $table->smallInteger('class_id');
            $table->smallInteger('race_id');
            $table->smallInteger('rank')->nullable();
            $table->primary(['guild_id', 'name_key']);
            $table->index('name_key');
            $table->foreign('guild_id')->references('id')->on('bnet_guilds')->cascadeOnDelete();
        });

        DB::statement(<<<'SQL'
            insert into bnet_guilds (region, battlenet_id, slug, name, created_at, updated_at)
            select distinct on (region, guild_id) region, guild_id, guild_slug, guild_name, now(), now()
            from bnet_characters
            where guild_id is not null and guild_slug is not null and guild_name is not null
            order by region, guild_id, updated_at desc
        SQL);
        DB::statement(<<<'SQL'
            insert into bnet_guild_members (guild_id, name_key, name, battlenet_id, level, class_id, race_id)
            select g.id, c.name_key, c.name, c.battlenet_id, c.level, c.class_id, c.race_id
            from bnet_characters c
            join bnet_guilds g on g.battlenet_id = c.guild_id and g.region = c.region
            where c.level is not null and c.class_id is not null and c.race_id is not null
        SQL);
    }
};
