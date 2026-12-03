<?php

namespace App\Support\Battlenet;

use App\Models\Character;
use App\Models\CharacterClaim;
use App\Models\Install;

/** The names an install's armory answer is about: its characters and its account's, claimed ones too, without any a player hid. */
final class ArmoryNames
{
    public const int LIMIT = 50;

    /** @return array<string, string> the display name of each name key, in key order, at most `LIMIT` */
    public static function of(Install $install): array
    {
        $names = Character::query()->ownedBy($install)->pluck('name', 'name_key');
        if ($install->account_id !== null) {
            $claimed = CharacterClaim::query()->whereHas('identity', fn ($identities) => $identities->where('account_id', $install->account_id))->pluck('name', 'name_key');
            $names = $names->union($claimed);
        }
        if ($names->isEmpty()) {
            return [];
        }
        $hidden = CharacterClaim::query()->where('hidden', true)->whereIn('name_key', $names->keys()->all())->pluck('name_key')->all();

        return $names->except($hidden)->sortKeys()->take(self::LIMIT)->all();
    }
}
