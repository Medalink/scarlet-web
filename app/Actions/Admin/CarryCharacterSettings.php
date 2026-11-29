<?php

namespace App\Actions\Admin;

use App\Models\Character;

class CarryCharacterSettings
{
    /** The switches that show a character; the stricter of two rows (off) wins. */
    private const array PRIVACY = ['is_public', 'show_economy', 'show_sessions'];

    /** The choices about who a character is; the value of the row that goes away wins when it has one. */
    private const array IDENTITY = ['pinned_feats', 'declared_kind'];

    /** The Armory's answer travels as one: its kind, its slug and the schedule of the next look. */
    private const array ARMORY = ['armory_kind', 'armory_slug', 'armory_checked_at', 'armory_next_at', 'armory_misses'];

    /**
     * Carry what the owner chose on the character that is going away (`$drop`) to the one that stays (`$keep`), in the
     * caller's transaction, before `$drop` is deleted (docs/DESIGN.md, Renames). Every other column is the survivor's
     * own or is rebuilt from its sessions when they decode again (`SummarizeCharacter`); account and GUID move in
     * `LinkCharacters`.
     */
    public function handle(Character $keep, Character $drop): void
    {
        $carried = [];
        foreach (self::PRIVACY as $column) {
            $carried[$column] = $keep->getAttribute($column) && $drop->getAttribute($column);
        }
        foreach (self::IDENTITY as $column) {
            if ($drop->getRawOriginal($column) !== null) {
                $carried[$column] = $drop->getRawOriginal($column);
            }
        }
        if ($drop->getRawOriginal('armory_kind') !== null || $drop->getRawOriginal('armory_slug') !== null) {
            foreach (self::ARMORY as $column) {
                $carried[$column] = $drop->getRawOriginal($column);
            }
        }

        Character::query()->whereKey($keep->id)->update($carried);
    }
}
