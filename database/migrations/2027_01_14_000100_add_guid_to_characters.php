<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The game's GUID of a character (`Player-<realm>-<hex>`), which a rename keeps. Nullable, so every character that exists
 * and every upload without one stays valid; the unique index is built concurrently, so a running site keeps reading and
 * writing `characters` while it builds.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('alter table characters add column if not exists guid varchar(40)');
        DB::statement('create unique index concurrently if not exists characters_guid_unique on characters (guid)');
    }
};
