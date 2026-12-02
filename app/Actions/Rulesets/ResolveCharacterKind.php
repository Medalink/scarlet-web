<?php

namespace App\Actions\Rulesets;

use App\Models\Realm;
use App\Models\RulesetKind;
use App\Support\Battlenet\Kinds;
use Illuminate\Support\Facades\DB;

class ResolveCharacterKind
{
    /**
     * The ruleset a character plays, or null while nothing names it: the kind the site's owner declared for it, else
     * the kind Blizzard's profile of its name gives (`Kinds`), else the ruleset of its home realm. A session that
     * arrives before the character has a home realm brings its own realm id, so the first session of a character on a
     * known realm is filed under its kind at once.
     */
    public function handle(int $characterId, ?int $sessionRealmId = null): ?RulesetKind
    {
        $character = Kinds::join(DB::table('characters'), 'characters')
            ->where('characters.id', $characterId)
            ->select(['characters.declared_kind', 'characters.home_realm_id', Kinds::named('named_kind')])
            ->first();
        if ($character === null) {
            return null;
        }
        $named = RulesetKind::tryFrom((string) $character->declared_kind) ?? RulesetKind::tryFrom((string) $character->named_kind);
        if ($named !== null) {
            return $named;
        }

        $realmId = $character->home_realm_id ?? $sessionRealmId;

        return $realmId === null ? null : Realm::query()->find((int) $realmId)?->kind();
    }
}
