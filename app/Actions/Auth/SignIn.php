<?php

namespace App\Actions\Auth;

use App\Models\Account;
use App\Models\Identity;
use App\Models\IdentityProvider;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What happens after a provider has answered, whichever provider it was: find the account that holds the
 * identity, or make one, or add the identity to the account that is signed in. Only the provider and the
 * provider's subject id are kept, and for Battle.net the BattleTag it answered.
 */
class SignIn
{
    /** The fixed identity of the development sign-in. */
    public const string DEVELOPMENT_SUBJECT = 'development-1';

    /** The fixed Battle.net identity the development sign-in can make, so a local account can hold an API key. */
    public const string DEVELOPMENT_BATTLENET_SUBJECT = 'development-battlenet-1';

    /** A second fixed Battle.net identity, so a development check can have two accounts claim one name. */
    public const string DEVELOPMENT_BATTLENET_SUBJECT_SECOND = 'development-battlenet-2';

    /** The development sign-in's Battle.net identities. */
    public const array DEVELOPMENT_BATTLENET_SUBJECTS = [self::DEVELOPMENT_BATTLENET_SUBJECT, self::DEVELOPMENT_BATTLENET_SUBJECT_SECOND];

    private const int SUBJECT_LENGTH = 128;

    private const int BATTLETAG_LENGTH = 64;

    /**
     * @param  string|null  $battletag  the BattleTag Battle.net answered, kept on the Battle.net identity of a sign-in or a link
     *
     * @throws AuthorizationException when the development sign-in is asked for where it must not exist
     */
    public function handle(IdentityProvider $provider, string $subject, ?Account $signedIn = null, ?string $battletag = null): SignInResult
    {
        $development = $provider === IdentityProvider::Development || in_array($subject, self::DEVELOPMENT_BATTLENET_SUBJECTS, true);
        if ($development && ! IdentityProvider::developmentAllowed()) {
            throw new AuthorizationException('The development sign-in does not exist here.');
        }

        $subject = trim($subject);
        if ($subject === '' || strlen($subject) > self::SUBJECT_LENGTH) {
            return new SignInResult(null, SignInOutcome::Refused);
        }

        $tag = $provider === IdentityProvider::Battlenet ? $this->tag($battletag) : null;

        try {
            return $this->attempt($provider, $subject, $signedIn, $tag);
        } catch (UniqueConstraintViolationException) {
            // Another request stored the same identity first: it exists now, so the second pass reads it.
            return $this->attempt($provider, $subject, $signedIn, $tag);
        }
    }

    private function attempt(IdentityProvider $provider, string $subject, ?Account $signedIn, ?string $tag): SignInResult
    {
        return DB::transaction(function () use ($provider, $subject, $signedIn, $tag): SignInResult {
            $identity = Identity::query()->where('provider', $provider)->where('subject', $subject)->first();

            if ($identity !== null) {
                return $this->existing($identity, $signedIn, $tag);
            }
            if ($signedIn === null) {
                $account = Account::query()->create();

                return new SignInResult($account, SignInOutcome::SignedIn, $this->store($account, $provider, $subject, $tag));
            }
            if ($signedIn->identities()->where('provider', $provider)->exists()) {
                return new SignInResult($signedIn, SignInOutcome::OtherSubject);
            }

            return new SignInResult($signedIn, SignInOutcome::Linked, $this->store($signedIn, $provider, $subject, $tag));
        });
    }

    private function existing(Identity $identity, ?Account $signedIn, ?string $tag): SignInResult
    {
        if ($signedIn !== null && $identity->account_id !== $signedIn->id) {
            return new SignInResult($signedIn, SignInOutcome::Taken);
        }
        if ($tag !== null && $identity->battletag !== $tag) {
            $identity->update(['battletag' => $tag]);
        }

        return new SignInResult($signedIn ?? $identity->account, $signedIn === null ? SignInOutcome::SignedIn : SignInOutcome::Linked, $identity);
    }

    private function store(Account $account, IdentityProvider $provider, string $subject, ?string $tag): Identity
    {
        return Identity::query()->create(['account_id' => $account->id, 'provider' => $provider, 'subject' => $subject, 'battletag' => $tag]);
    }

    private function tag(?string $battletag): ?string
    {
        $tag = trim((string) $battletag);

        return $tag === '' || mb_strlen($tag) > self::BATTLETAG_LENGTH ? null : $tag;
    }
}
