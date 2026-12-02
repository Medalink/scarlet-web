<?php

namespace App\Actions\Rulesets;

use App\Jobs\IngestSession;
use App\Support\Battlenet\Kinds;
use Illuminate\Support\Facades\DB;

class RefileSessions
{
    /**
     * File sessions under the kind of their character (declared, Blizzard's, the realm's): every session whose ruleset
     * row carries another kind than the one its character plays is decoded again, which files it under the right row
     * and brings the rollups up to date (the ingest does both). Characters whose kind is not known yet are left as
     * they are. Given a character id, only its sessions are looked at. Safe to run twice.
     *
     * @return int sessions queued
     */
    public function handle(?int $characterId = null): int
    {
        $queued = 0;
        $kind = Kinds::resolved('c', 're');
        $mismatched = Kinds::join(DB::table('sessions as s')
            ->join('rulesets as r', 'r.id', '=', 's.ruleset_id')
            ->join('characters as c', 'c.id', '=', 's.character_id'), 'c')
            ->leftJoin('realms as re', 're.id', '=', 'c.home_realm_id')
            ->when($characterId !== null, fn ($query) => $query->where('s.character_id', $characterId))
            ->whereNotNull($kind)
            ->where(fn ($differs) => $differs->whereNull('r.kind')->orWhereColumn('r.kind', '<>', $kind))
            ->orderBy('s.character_id')->orderBy('s.session_start')
            ->select('s.character_id', 's.session_start');

        foreach ($mismatched->cursor() as $row) {
            IngestSession::dispatch((int) $row->character_id, (int) $row->session_start, true);
            $queued++;
        }

        return $queued;
    }
}
