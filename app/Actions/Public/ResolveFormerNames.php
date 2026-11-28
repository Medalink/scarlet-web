<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Models\CharacterName;
use Illuminate\Database\Query\Builder;

class ResolveFormerNames
{
    /**
     * The characters that held these names before a rename (docs/DESIGN.md, Renames), by `Character::keyFor` of the name.
     * A name that a character holds now is a name, not a former one, and is left out; when several characters
     * left one name, the one that left it last answers.
     *
     * @param  list<string>  $names
     * @return array<string, Character> only id, name, name_key, account_id and is_public are read
     */
    public function handle(array $names): array
    {
        $keys = array_values(array_unique(array_map(Character::keyFor(...), $names)));
        if ($keys === []) {
            return [];
        }

        $owners = [];
        $former = CharacterName::query()->whereIn('name_key', $keys)
            ->whereNotExists(fn (Builder $held) => $held->from('characters')->whereColumn('characters.name_key', 'character_names.name_key')->select('characters.id'))
            ->orderBy('renamed_at')->orderBy('id')->get(['name_key', 'character_id']);
        foreach ($former as $row) {
            $owners[$row->name_key] = $row->character_id;
        }
        if ($owners === []) {
            return [];
        }

        $current = Character::query()->whereIn('id', array_values(array_unique($owners)))->get(['id', 'name', 'name_key', 'account_id', 'is_public'])->keyBy('id');
        $found = [];
        foreach ($owners as $key => $id) {
            $character = $current->get($id);
            if ($character !== null) {
                $found[$key] = $character;
            }
        }

        return $found;
    }
}
