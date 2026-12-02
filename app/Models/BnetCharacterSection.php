<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One trimmed section of a profile (`App\Support\Battlenet\Section`), as the API last answered it.
 *
 * @property int $character_id
 * @property int $section
 * @property array<mixed> $body
 * @property Carbon $fetched_at
 */
class BnetCharacterSection extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'character_id';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['body' => 'array', 'fetched_at' => 'datetime'];
    }
}
