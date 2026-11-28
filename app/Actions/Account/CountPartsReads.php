<?php

namespace App\Actions\Account;

use Illuminate\Support\Facades\DB;

class CountPartsReads
{
    /**
     * How many scans of `parts`, sequential and by index, the database has counted since it started, for the
     * development sign-in's end-to-end check that a privacy switch reads no part.
     */
    public function handle(): int
    {
        $row = DB::selectOne("select coalesce(seq_scan, 0) + coalesce(idx_scan, 0) as reads from pg_stat_user_tables where relname = 'parts' and schemaname = current_schema()");

        return (int) ($row->reads ?? 0);
    }
}
