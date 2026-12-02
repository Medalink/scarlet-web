<?php

namespace App\Actions\Battlenet;

use App\Actions\Rulesets\LearnRealm;
use App\Actions\Rulesets\RefileSessions;
use App\Models\BnetCharacter;
use App\Models\Character;
use App\Models\Realm;
use App\Models\RulesetKind;

class ApplyRuleset
{
    public function __construct(
        private readonly LearnRealm $realms,
        private readonly RefileSessions $refile,
    ) {}

    /**
     * What a stored ruleset of Blizzard's profile means for the site, for a character that has an uploaded row: its
     * home realm is taught the kind, and the sessions it holds are filed under it (all sessions, when the realm
     * learned its kind and so changed for every character on it). A ruleset id with no kind does nothing.
     */
    public function handle(BnetCharacter $profile): void
    {
        $kind = $profile->ruleset_id === null ? null : RulesetKind::fromBattlenet($profile->ruleset_id);
        $character = $kind === null ? null : Character::query()->where('name_key', $profile->name_key)->first(['id', 'home_realm_id']);
        if ($kind === null || $character === null) {
            return;
        }

        $learned = $character->home_realm_id !== null && $this->realms->handle((int) $character->home_realm_id, $kind, Realm::SOURCE_BATTLENET);
        $this->refile->handle($learned ? null : $character->id);
    }
}
