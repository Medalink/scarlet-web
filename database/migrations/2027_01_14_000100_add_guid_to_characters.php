<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The game's GUID of a character (`Player-<realm>-<hex>`), which a rename keeps. Nullable, so every character that exists
 * and every upload without one stays valid; the unique index is built concurrently, so a running site keeps reading and
 * writing `characters` while it builds. The `alter` gives up after a few seconds instead of queueing behind a long query
 * and blocking every request, and a build that failed earlier leaves an invalid index that is dropped before the next one.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("set lock_timeout = '5s'");
        try {
            DB::statement('alter table characters add column if not exists guid varchar(40)');
        } finally {
            DB::statement('reset lock_timeout');
        }

        $invalid = DB::selectOne(
            "select 1 as found from pg_index i join pg_class c on c.oid = i.indexrelid where i.indrelid = 'characters'::regclass and c.relname = 'characters_guid_unique' and not i.indisvalid",
        );
        if ($invalid !== null) {
            DB::statement('drop index concurrently if exists characters_guid_unique');
        }
        DB::statement('create unique index concurrently if not exists characters_guid_unique on characters (guid)');
    }
};
