<?php

namespace App\Actions\Account;

use App\Models\Identity;

/**
 * The claim after Battle.net's sign-in: read the characters the token's account lists once, then replace the identity's claims
 * with them. The token is used for that one read and dropped. The read is not inside the claim's transaction.
 */
class ClaimWithBattlenet
{
    public function __construct(
        private readonly ReadBattlenetCharacters $read,
        private readonly ClaimBattlenetCharacters $claim,
    ) {}

    /** Null when Battle.net did not list the characters, and then nothing changed. */
    public function handle(Identity $identity, string $token): ?BattlenetClaimResult
    {
        $listed = $this->read->handle($token);

        return $listed === null ? null : $this->claim->handle($identity, $listed);
    }
}
