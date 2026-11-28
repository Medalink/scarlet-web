<?php

namespace App\Actions\Public;

use App\Models\Character;
use Illuminate\Support\Facades\DB;

class ResolvePlayerName
{
    /** What a page says for a player whose name it may not show. */
    public const string UNKNOWN = 'a player';

    public function __construct(private readonly ResolveFormerNames $former) {}

    /**
     * The names to show for other players, by pseudonym. A name exists only for a pseudonym the character's Social
     * upload explained (the `pseudonyms` table). The character's owner sees it; a visitor sees it only when that
     * player's own character is public, under the name that character has now when it was renamed since. Every other
     * pseudonym is missing from the answer, so the caller shows `UNKNOWN`.
     *
     * @param  list<string>  $pseudonyms
     * @return array<string, string> pseudonym => display name
     */
    public function handle(int $characterId, bool $owner, array $pseudonyms): array
    {
        if ($pseudonyms === []) {
            return [];
        }
        $known = DB::table('pseudonyms')->where('character_id', $characterId)->whereIn('pseudonym', $pseudonyms)->pluck('name', 'pseudonym');
        if ($owner) {
            return array_map(fn (mixed $name): string => (string) $name, $known->all());
        }

        $names = array_values($known->map(fn (mixed $name): string => (string) $name)->all());
        $public = Character::query()->whereIn('name_key', array_map(Character::keyFor(...), $names))->where('is_public', true)->pluck('name_key')->all();
        $renamed = array_filter($this->former->handle($names), fn (Character $character): bool => $character->is_public);

        $shown = [];
        foreach ($known as $pseudonym => $name) {
            $key = Character::keyFor((string) $name);
            if (isset($renamed[$key])) {
                $shown[$pseudonym] = $renamed[$key]->name;
            }
            if (in_array($key, $public, true)) {
                $shown[$pseudonym] = (string) $name;
            }
        }

        return $shown;
    }
}
