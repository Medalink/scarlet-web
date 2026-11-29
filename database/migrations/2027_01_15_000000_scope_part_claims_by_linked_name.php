<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The name a claim was listed under, and the former names whose app folder still uploads on its own (docs/DESIGN.md,
 * Upload protocol and Renames). Both columns are additive and nothing is backfilled: a claim without a name counts
 * under every name until `characters:link` tags a linked character's claims. Each `alter` gives up after a few seconds
 * instead of queueing behind a long query and blocking every request.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("set lock_timeout = '5s'");
        try {
            DB::statement('alter table part_claims add column if not exists name_key varchar(64)');
            DB::statement('alter table character_names add column if not exists linked boolean not null default false');
        } finally {
            DB::statement('reset lock_timeout');
        }
    }
};
