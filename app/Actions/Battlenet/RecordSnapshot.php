<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetCharacterSnapshot;
use App\Support\Battlenet\SnapshotFigures;

class RecordSnapshot
{
    /**
     * Writes the snapshot of the character's stored sections for its `last_login_at`, replacing the figures of a row that
     * login already has, since a later read of the same login can hold more sections. Nothing is written for a character
     * with no login or no figures, or when that login's row already holds the same level and figures. Makes no request.
     *
     * @return bool whether a row was written
     */
    public function handle(BnetCharacter $character): bool
    {
        if ($character->last_login_at === null) {
            return false;
        }
        $bodies = BnetCharacterSection::query()
            ->where('character_id', $character->id)
            ->get(['section', 'body'])
            ->mapWithKeys(fn (BnetCharacterSection $section): array => [$section->section => $section->body])
            ->all();
        $figures = SnapshotFigures::fromSections($bodies);
        if ($figures === []) {
            return false;
        }
        $json = json_encode($figures, JSON_THROW_ON_ERROR);
        $loginAt = $character->last_login_at->toDateTimeString();
        $same = BnetCharacterSnapshot::query()
            ->where('character_id', $character->id)
            ->where('login_at', $loginAt)
            ->whereRaw('level is not distinct from ?', [$character->level])
            ->whereRaw('figures = ?::jsonb', [$json])
            ->exists();
        if ($same) {
            return false;
        }
        $now = now()->toDateTimeString();
        BnetCharacterSnapshot::query()->upsert(
            [[
                'character_id' => $character->id,
                'login_at' => $loginAt,
                'level' => $character->level,
                'figures' => $json,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['character_id', 'login_at'],
            ['level', 'figures', 'updated_at'],
        );

        return true;
    }
}
