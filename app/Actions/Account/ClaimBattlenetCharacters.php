<?php

namespace App\Actions\Account;

use App\Models\Character;
use App\Models\CharacterClaim;
use App\Models\Identity;
use App\Support\HiddenPlayers;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the claims of a Battle.net identity with the characters Battle.net listed (docs/DESIGN.md, Claims with Battle.net,
 * "Replacing a claim set"), and gives the claimant's account the characters those names already have.
 */
class ClaimBattlenetCharacters
{
    /**
     * @param  list<array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}>  $listed
     */
    public function handle(Identity $identity, array $listed): BattlenetClaimResult
    {
        $byKey = [];
        foreach ($listed as $entry) {
            $byKey[Character::keyFor($entry['name'])] ??= $entry;
        }

        DB::transaction(function () use ($identity, $byKey): void {
            $own = CharacterClaim::query()->where('identity_id', $identity->id)->lockForUpdate()->get()->keyBy('name_key');
            foreach ($byKey as $key => $entry) {
                $row = $own->get($key);
                if ($row !== null) {
                    $this->write($row, $identity, $key, $entry, $row->hidden);
                }
            }
            $left = $own->reject(fn (CharacterClaim $row): bool => isset($byKey[$row->name_key]))->keyBy('battlenet_id');
            foreach ($byKey as $key => $entry) {
                if ($own->has($key)) {
                    continue;
                }
                $renamed = $left->pull($entry['battlenet_id']);
                if ($renamed !== null) {
                    CharacterClaim::query()->where('name_key', $key)->delete();
                    $this->write($renamed, $identity, $key, $entry, $renamed->hidden);

                    continue;
                }
                $other = CharacterClaim::query()->where('name_key', $key)->first();
                $this->write($other ?? new CharacterClaim, $identity, $key, $entry, false);
            }
            CharacterClaim::query()->where('identity_id', $identity->id)->whereNotIn('name_key', array_keys($byKey))->delete();
            $this->takeCharacters($identity, $byKey);
        });

        return new BattlenetClaimResult(count($byKey));
    }

    /** @param  array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}  $entry */
    private function write(CharacterClaim $row, Identity $identity, string $key, array $entry, bool $hidden): void
    {
        $row->fill([
            'identity_id' => $identity->id,
            'battlenet_id' => $entry['battlenet_id'],
            'name' => $entry['name'],
            'name_key' => $key,
            'hidden' => $hidden,
            'claimed_at' => now(),
            'wow_account_id' => $entry['wow_account_id'],
            'profile' => $entry['profile'],
        ])->save();
    }

    /**
     * The `characters` row of a claimed name becomes the claimant's when it has no GUID or its GUID tail is the claim's
     * `battlenet_id`; a row whose tail differs is an older character that held the name.
     *
     * @param  array<string, array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}>  $byKey
     */
    private function takeCharacters(Identity $identity, array $byKey): void
    {
        if ($byKey === []) {
            return;
        }
        $ids = [];
        foreach (Character::query()->whereIn('name_key', array_keys($byKey))->get(['id', 'name_key', 'guid', 'account_id']) as $character) {
            $tail = $character->guid === null ? null : HiddenPlayers::tail($character->guid);
            if ($character->account_id !== $identity->account_id && ($character->guid === null || $tail === $byKey[$character->name_key]['battlenet_id'])) {
                $ids[] = $character->id;
            }
        }
        if ($ids !== []) {
            Character::query()->whereKey($ids)->update(['account_id' => $identity->account_id]);
        }
    }
}
