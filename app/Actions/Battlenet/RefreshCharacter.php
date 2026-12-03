<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetCharacterSnapshot;
use App\Models\BnetGuildMember;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Profile;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\Space;
use App\Support\HiddenPlayers;

class RefreshCharacter
{
    private const array HOLDER_FIELDS = [
        'battlenet_id', 'level', 'class_id', 'race_id', 'gender', 'faction', 'ruleset_id', 'achievement_points',
        'last_login_at', 'last_modified', 'sections_login_at', 'main_file', 'avatar_file',
    ];

    public function __construct(
        private readonly Client $client,
        private readonly DueRules $rules,
        private readonly FetchSections $sections,
        private readonly FetchRenders $renders,
        private readonly RecordGuildMembership $membership,
        private readonly ApplyRuleset $ruleset,
        private readonly HiddenPlayers $hidden,
        private readonly RecordSnapshot $snapshot,
    ) {}

    /**
     * Reads one character's profile, asking only for what changed since the last read, then its sections when the
     * character logged in since they were read or one is missing. The row says when it is read next.
     *
     * @return Outcome|null null when the character is gone, its player hid the name since it was picked, or the client is off
     */
    public function handle(int $id): ?Outcome
    {
        $character = BnetCharacter::query()->find($id);
        if ($character === null || ! $this->client->enabled() || $this->hidden->hides($character->name)) {
            return null;
        }
        $result = $this->client->get(Space::Profile, 'profile/wow/character/'.rawurlencode($character->name_key), $character->last_modified);

        return match ($result->outcome) {
            Outcome::Ok => $this->read($character, $result),
            Outcome::NotModified => $this->stored($character, unchanged: true),
            Outcome::Missing => $this->absent($character),
            Outcome::Transient => $this->later($character, $result),
            Outcome::Refused => $this->refused($character),
        };
    }

    private function read(BnetCharacter $character, Result $result): Outcome
    {
        $profile = Profile::from($result->json ?? []);
        if ($profile === null) {
            Refusals::warn('profile');

            return $this->refused($character);
        }
        if ($character->expect_id !== null && $character->expect_id !== $profile->id) {
            $this->forget($character);

            return $this->absent($character);
        }
        if ($character->battlenet_id !== null && $character->battlenet_id !== $profile->id) {
            $this->forget($character);
        }
        $was = $character->ruleset_id;
        $character->fill([
            'battlenet_id' => $profile->id,
            'level' => $profile->level,
            'class_id' => $profile->classId,
            'race_id' => $profile->raceId,
            'gender' => $profile->gender,
            'faction' => $profile->faction,
            'ruleset_id' => $profile->rulesetId,
            'achievement_points' => $profile->achievementPoints,
            'last_login_at' => $profile->lastLogin,
            'last_modified' => $result->lastModified,
        ]);
        $this->membership->handle($character, $profile);
        if ($profile->rulesetId !== null && $profile->rulesetId !== $was) {
            $character->save();
            $this->ruleset->handle($character);
        }

        return $this->stored($character);
    }

    private function stored(BnetCharacter $character, bool $unchanged = false): Outcome
    {
        $checkedAt = now();
        $next = $unchanged ? $this->rules->afterNotModified($character->tier, $character->seen_at, $character->checked_at) : $this->rules->afterRead();
        $character->fill(['misses' => 0, 'checked_at' => $checkedAt, 'next_at' => $next]);
        $character->save();
        $sections = $this->sections->handle($character);
        if ($sections->outcome === Outcome::Ok) {
            $character->forceFill(['sections_login_at' => $character->last_login_at])->save();
            $this->snapshot->handle($character);
            $renders = $this->renders->handle($character);

            return $renders->outcome === Outcome::Transient ? $this->later($character, $renders) : Outcome::Ok;
        }

        return $sections->outcome === Outcome::Transient ? $this->later($character, $sections) : $this->refused($character);
    }

    private function absent(BnetCharacter $character): Outcome
    {
        $misses = $character->misses + 1;
        if ($this->rules->dropsAfterMissing($character->tier, $misses)) {
            $character->delete();

            return Outcome::Missing;
        }
        $character->forceFill(['misses' => $misses, 'checked_at' => now(), 'next_at' => $this->rules->afterMissing($misses, $character->level)])->save();

        return Outcome::Missing;
    }

    private function later(BnetCharacter $character, Result $result): Outcome
    {
        $character->forceFill(['next_at' => $this->rules->afterTransient($result->retryAfter)])->save();

        return Outcome::Transient;
    }

    private function refused(BnetCharacter $character): Outcome
    {
        $character->forceFill(['checked_at' => now(), 'next_at' => $this->rules->afterRefused()])->save();

        return Outcome::Refused;
    }

    private function forget(BnetCharacter $character): void
    {
        BnetCharacterSection::query()->where('character_id', $character->id)->delete();
        BnetCharacterSnapshot::query()->where('character_id', $character->id)->delete();
        BnetGuildMember::query()->ofCharacter($character)->delete();
        $character->fill(array_fill_keys(self::HOLDER_FIELDS, null));
    }
}
