<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A character a player claimed with Battle.net (docs/DESIGN.md, Claims with Battle.net): the pair of Battle.net's
 * character id and `Name-Surname`, which one player holds at a time.
 *
 * @property int $id
 * @property int $identity_id
 * @property int $battlenet_id
 * @property string $name
 * @property string $name_key
 * @property bool $hidden
 * @property Carbon $claimed_at
 * @property int $wow_account_id
 * @property array<string, mixed> $profile the character's entry exactly as Battle.net gave it
 */
class CharacterClaim extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'claimed_at' => 'datetime', 'profile' => 'array'];
    }

    /** @return BelongsTo<Identity, $this> */
    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }
}
