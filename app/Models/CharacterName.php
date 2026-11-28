<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A name a character held before it was renamed (docs/DESIGN.md, Renames).
 *
 * @property int $id
 * @property int $character_id
 * @property string $name_key
 * @property string $name
 */
class CharacterName extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['renamed_at' => 'datetime'];
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
