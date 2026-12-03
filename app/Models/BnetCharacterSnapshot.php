<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A character's Blizzard figures at one login (`App\Support\Battlenet\SnapshotFigures`), kept by `RecordSnapshot`.
 *
 * @property int $character_id
 * @property Carbon $login_at the `last_login_at` the figures describe
 * @property int|null $level
 * @property array<string, mixed> $figures
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class BnetCharacterSnapshot extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'character_id';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['login_at' => 'datetime', 'figures' => 'array'];
    }
}
