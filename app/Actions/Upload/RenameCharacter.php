<?php

namespace App\Actions\Upload;

use App\Models\Character;
use App\Models\CharacterName;

class RenameCharacter
{
    /**
     * Give a character a new name and record the one it leaves in `character_names` (docs/DESIGN.md, Renames). The row is
     * locked first, so call this inside the caller's transaction. A name the character already has changes nothing, and a
     * former-name row of the new name goes away, since a name a character holds is never a former one. A name another
     * character holds fails on `characters.name_key`, which is unique.
     *
     * @return Character|null null when the character does not exist
     */
    public function handle(int $characterId, string $name): ?Character
    {
        $character = Character::query()->whereKey($characterId)->lockForUpdate()->first();
        $key = Character::keyFor($name);
        if ($character === null || $character->name_key === $key) {
            return $character;
        }

        CharacterName::query()->where('character_id', $character->id)->where('name_key', $key)->delete();
        CharacterName::query()->upsert(
            [['character_id' => $character->id, 'name_key' => $character->name_key, 'name' => $character->name, 'renamed_at' => now()]],
            ['character_id', 'name_key'],
            ['name', 'renamed_at'],
        );
        $character->forceFill(['name' => $name, 'name_key' => $key])->save();

        return $character;
    }
}
