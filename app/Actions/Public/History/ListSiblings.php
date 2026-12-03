<?php

namespace App\Actions\Public\History;

use App\Models\BnetCharacter;
use App\Models\BnetCharacterSnapshot;
use App\Models\CharacterClaim;
use App\Support\Battlenet\Body;
use App\Support\PlayerClass;
use Illuminate\Support\Facades\DB;

/**
 * The other characters of the Battle.net account that claimed a name (docs/DESIGN.md, History, Whose an achievement is),
 * with the class and the highest level the site holds for each: the claim's own entry, Blizzard's profile of it and
 * Scarlet's own level-ups, whichever is highest. `skills` is the latest snapshot's skill in each profession, null when
 * the site holds no snapshot of the sibling.
 *
 * @phpstan-type Sibling array{class: PlayerClass|null, level: int|null, skills: array<int, int>|null}
 */
class ListSiblings
{
    /**
     * @return list<Sibling>|null null when no claim holds the name, so the account's other characters are unknown, or when
     *                            one of them is hidden, so that no answer depends on a hidden character
     */
    public function handle(string $nameKey): ?array
    {
        $claim = CharacterClaim::query()->where('name_key', $nameKey)->first(['identity_id']);
        if ($claim === null) {
            return null;
        }
        $others = CharacterClaim::query()->where('identity_id', $claim->identity_id)->where('name_key', '!=', $nameKey)->get(['name_key', 'profile', 'hidden']);
        if ($others->contains('hidden', true)) {
            return null;
        }
        $keys = $others->pluck('name_key')->all();
        $region = (string) config('scarlet.battlenet.region');
        $held = BnetCharacter::query()->where('region', $region)->whereIn('name_key', $keys)->get(['id', 'name_key', 'level'])->keyBy('name_key');
        $seen = DB::table('character_levels')->join('characters', 'characters.id', '=', 'character_levels.character_id')
            ->whereIn('characters.name_key', $keys)->where('character_levels.counted', true)->groupBy('characters.name_key')
            ->selectRaw('characters.name_key, max(character_levels.level) as level')->pluck('level', 'name_key');
        $skills = $this->skills(array_values(array_map(intval(...), $held->pluck('id')->all())));

        $siblings = [];
        foreach ($others as $other) {
            $levels = array_filter([
                Body::at($other->profile, 'level'),
                $held->get($other->name_key)?->level,
                $seen[$other->name_key] ?? null,
            ], is_numeric(...));
            $id = $held->get($other->name_key)?->id;
            $class = Body::at($other->profile, 'playable_class', 'id');
            $siblings[] = [
                'class' => is_int($class) ? PlayerClass::fromBattlenet($class) : null,
                'level' => $levels === [] ? null : (int) max($levels),
                'skills' => $id === null ? null : ($skills[$id] ?? null),
            ];
        }

        return $siblings;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<int, int>> by character id
     */
    private function skills(array $ids): array
    {
        $latest = [];
        $rows = BnetCharacterSnapshot::query()->whereIn('character_id', $ids)
            ->selectRaw('distinct on (character_id) character_id, figures')
            ->orderBy('character_id')->orderByDesc('login_at')->get();
        foreach ($rows as $snapshot) {
            $latest[$snapshot->character_id] = array_map(intval(...), (array) ($snapshot->figures['skills'] ?? []));
        }

        return $latest;
    }
}
