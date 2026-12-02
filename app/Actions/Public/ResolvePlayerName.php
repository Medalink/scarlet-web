<?php

namespace App\Actions\Public;

use App\Support\PlayerNameShape;
use Illuminate\Support\Facades\DB;

class ResolvePlayerName
{
    /** What a page says for a pseudonym that no upload explained. */
    public const string UNKNOWN = 'a player';

    /**
     * The names behind `~` pseudonyms, for every viewer. A name exists for a pseudonym a `pn` line of a Social or
     * fishing upload explained (the `pseudonyms` table), which only parts stored before the app stopped
     * pseudonymising contain. With a character, only that character's own upload is read; without one, the newest
     * upload that explained the pseudonym. Texts that are not pseudonyms are ignored; a pseudonym nothing explained is
     * missing from the answer, so {@see PlayerNameShape::display()} gives `UNKNOWN`.
     *
     * @param  array<int, string>  $texts
     * @return array<string, string> pseudonym => name
     */
    public function handle(array $texts, ?int $characterId = null): array
    {
        $pseudonyms = array_values(array_unique(array_filter($texts, PlayerNameShape::isPseudonym(...))));
        if ($pseudonyms === []) {
            return [];
        }

        return array_map(
            fn (mixed $name): string => (string) $name,
            DB::table('pseudonyms')->whereIn('pseudonym', $pseudonyms)->when($characterId !== null, fn ($query) => $query->where('character_id', $characterId))
                ->orderBy('updated_at')->orderBy('character_id')->pluck('name', 'pseudonym')->all(),
        );
    }
}
