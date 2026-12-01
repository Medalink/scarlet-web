<?php

namespace App\Actions\Ingest;

use App\Support\FactSpans;
use Illuminate\Support\Facades\DB;

class DeleteSessionFacts
{
    /**
     * Delete the fact rows one decode wrote for a session: from the tables its spans list, in FactTable declaration
     * order (the order `InsertFactRows` walks), each bounded by its span so TimescaleDB reads only the chunks that
     * cover it. The sales rows and the other per character tables are not a session's and stay.
     *
     * @return int rows deleted
     */
    public function handle(int $characterId, int $sessionStart, FactSpans $spans): int
    {
        $deleted = 0;

        foreach ($spans->tables() as $table) {
            $query = DB::table($table->value)->where('character_id', $characterId)->where('session_start', $sessionStart);
            $deleted += $spans->bound($query, $table)->delete();
        }

        return $deleted;
    }
}
