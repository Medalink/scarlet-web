<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Public aggregates read the name behind a pseudonym without a character, so the lookup needs the pseudonym first. Built concurrently. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('create index concurrently if not exists pseudonyms_pseudonym_index on pseudonyms (pseudonym)');
    }
};
