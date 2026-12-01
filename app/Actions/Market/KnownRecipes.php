<?php

namespace App\Actions\Market;

use Illuminate\Support\Facades\DB;

class KnownRecipes
{
    /**
     * The recipe spell ids the given characters have crafted, counted. The game's list of known recipes is not uploaded per
     * character, so a crafted recipe is the only proof one is known.
     *
     * @param  list<int>  $characters
     * @return list<int>
     */
    public function handle(array $characters): array
    {
        if ($characters === []) {
            return [];
        }

        return array_values(array_map(
            fn (mixed $id): int => (int) $id,
            DB::table('crafts')->whereIn('character_id', $characters)->where('counted', true)->whereNotNull('recipe_id')->distinct()->pluck('recipe_id')->all(),
        ));
    }
}
