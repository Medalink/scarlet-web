<?php

namespace App\Actions\Rulesets;

use App\Models\Realm;
use App\Models\RulesetKind;
use App\Support\Battlenet\Kinds;
use Illuminate\Support\Facades\DB;

class LearnRealms
{
    public function __construct(private readonly LearnRealm $learn) {}

    /**
     * Puts every kind Blizzard (or a claim) names for a character with a home realm to that realm's vote again, so a
     * realm follows rulesets stored before any of them changed.
     *
     * @return int the realms whose ruleset changed
     */
    public function handle(): int
    {
        $pairs = Kinds::join(DB::table('characters'), 'characters')
            ->whereNotNull('characters.home_realm_id')
            ->whereNotNull(Kinds::named())
            ->distinct()
            ->select(['characters.home_realm_id', Kinds::named('named_kind')])
            ->get();

        $changed = 0;
        foreach ($pairs as $pair) {
            $kind = RulesetKind::tryFrom((string) $pair->named_kind);
            if ($kind !== null && $this->learn->handle((int) $pair->home_realm_id, $kind, Realm::SOURCE_BATTLENET)) {
                $changed++;
            }
        }

        return $changed;
    }
}
