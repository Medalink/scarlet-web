<?php

namespace App\Actions\Account;

use App\Models\Character;
use App\Models\CharacterClaim;
use App\Models\Identity;
use Illuminate\Database\UniqueConstraintViolationException;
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

        try {
            $this->replace($identity, $byKey);
        } catch (UniqueConstraintViolationException) {
            $this->replace($identity, $byKey);
        }

        return new BattlenetClaimResult(count($byKey));
    }

    /** @param  array<string, array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}>  $byKey */
    private function replace(Identity $identity, array $byKey): void
    {
        DB::transaction(function () use ($identity, $byKey): void {
            $hidden = CharacterClaim::query()->where('identity_id', $identity->id)->lockForUpdate()->pluck('hidden', 'battlenet_id');
            CharacterClaim::query()->where('identity_id', $identity->id)->delete();
            CharacterClaim::query()->whereIn('name_key', array_keys($byKey))->delete();
            foreach ($byKey as $key => $entry) {
                CharacterClaim::query()->create([
                    'identity_id' => $identity->id,
                    'battlenet_id' => $entry['battlenet_id'],
                    'name' => $entry['name'],
                    'name_key' => $key,
                    'hidden' => (bool) ($hidden[$entry['battlenet_id']] ?? false),
                    'claimed_at' => now(),
                    'wow_account_id' => $entry['wow_account_id'],
                    'profile' => $entry['profile'],
                ]);
            }
            $this->takeCharacters($identity, $byKey);
        });
    }

    /**
     * The `characters` row of each claimed name becomes the claimant's, whatever GUID an upload gave it: a GUID is the
     * uploader's word and Battle.net's list is not. A GUID whose tail is not the claim's id is cleared, and the installs of
     * other accounts lose the character, so none of them can upload to it, rename it or delete it again.
     *
     * @param  array<string, array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}>  $byKey
     */
    private function takeCharacters(Identity $identity, array $byKey): void
    {
        if ($byKey === []) {
            return;
        }
        $characters = Character::query()->whereIn('name_key', array_keys($byKey))->lockedInOrder()->get(['id', 'name_key', 'guid']);
        foreach ($characters as $character) {
            $tail = $character->guid === null ? null : Character::guidTail($character->guid);
            $update = ['account_id' => $identity->account_id];
            if ($character->guid !== null && $tail !== $byKey[$character->name_key]['battlenet_id']) {
                $update['guid'] = null;
            }
            Character::query()->whereKey($character->id)->update($update);
        }
        $ids = $characters->pluck('id')->all();
        if ($ids === []) {
            return;
        }
        $outside = DB::table('installs')->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', '!=', $identity->account_id))->select('id');
        DB::table('install_character')->whereIn('character_id', $ids)->whereIn('install_id', $outside)->delete();
        Character::query()->whereKey($ids)->whereIn('first_install_id', $outside)->update(['first_install_id' => null]);
    }
}
