<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One way an account signs in: the provider and the provider's stable subject id. Nothing else about the
 * person is stored.
 *
 * @property int $id
 * @property int $account_id
 * @property IdentityProvider $provider
 * @property string $subject
 * @property string|null $battletag the BattleTag Battle.net answered at the last sign-in or claim
 * @property Carbon $created_at
 */
class Identity extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['provider' => IdentityProvider::class];
    }

    /** The `provider:subject` text `scarlet.admins` lists. */
    public function signInKey(): string
    {
        return $this->provider->value.':'.$this->subject;
    }

    /** @return HasMany<CharacterClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(CharacterClaim::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
