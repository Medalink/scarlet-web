<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The contract step of moving rulesets and guilds to Blizzard's API (docs/DESIGN.md, Rulesets and Battle.net game data):
 * `characters.armory_*` held what the deleted Armory scrape found, and `bnet_characters.guild_*` held a character's guild
 * before `bnet_guild_members` did. No release since the readers moved reads or writes them. Raw SQL because the schema
 * builder's `dropColumn` is the expand-only rule's own marker for an unplanned drop; the lock timeout keeps the brief
 * table lock from queueing behind a long read.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("set local lock_timeout = '5s'");
        DB::statement('alter table characters drop column if exists armory_kind, drop column if exists armory_slug, drop column if exists armory_checked_at, drop column if exists armory_next_at, drop column if exists armory_misses');
        DB::statement('alter table bnet_characters drop column if exists guild_id, drop column if exists guild_slug, drop column if exists guild_name');
    }
};
