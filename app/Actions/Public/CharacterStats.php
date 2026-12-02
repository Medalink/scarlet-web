<?php

namespace App\Actions\Public;

use App\Support\StatKey;
use Illuminate\Support\Facades\DB;

/** A character's latest stats (`character_stats`) for the centre of the Gear section of its page. */
class CharacterStats
{
    /**
     * The stored value of each key the page knows, by key; empty when the character has none.
     *
     * @return array<string, float>
     */
    public function handle(int $characterId): array
    {
        $keys = array_map(fn (StatKey $key): string => $key->value, StatKey::cases());

        return DB::table('character_stats')->where('character_id', $characterId)->whereIn('key', $keys)->pluck('value', 'key')->map(fn (mixed $value): float => (float) $value)->all();
    }
}
