<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetGuildMember;
use App\Support\HiddenPlayers;
use Illuminate\Support\Facades\DB;

class PurgeHidden
{
    /**
     * Deletes what Blizzard's data holds of the names whose players hid them: the guild member rows and the character
     * rows, whose sections and snapshots go with them by cascade and whose render files no row names after that, so `renders:prune`
     * deletes them. Nothing is kept to skip the name: the scheduler and the enroll run read the claims. A name unhidden
     * is enrolled again by the next enroll run.
     *
     * @return array{characters: int, members: int}
     */
    public function handle(): array
    {
        return DB::transaction(fn (): array => [
            'members' => BnetGuildMember::query()->whereIn('name_key', HiddenPlayers::keysQuery())->delete(),
            'characters' => BnetCharacter::query()->whereIn('name_key', HiddenPlayers::keysQuery())->delete(),
        ]);
    }
}
