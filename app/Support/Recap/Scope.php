<?php

namespace App\Support\Recap;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** One run of one character: the key that every fact table is read by. `start` is the run's first piece, the address of the run. */
final readonly class Scope
{
    public int $start;

    /** @param  non-empty-list<int>  $starts  the starts of the run's pieces, oldest first */
    public function __construct(public int $character, public array $starts)
    {
        $this->start = $starts[0];
    }

    public function rows(string $table): Builder
    {
        return DB::table($table)->where('character_id', $this->character)->whereIn('session_start', $this->starts);
    }
}
