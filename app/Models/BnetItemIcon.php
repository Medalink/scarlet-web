<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What Blizzard's item media said of one item: the icon file id the game's art names it by, or a miss.
 *
 * @property int $item_id
 * @property int|null $file_id null when Blizzard holds no media for the item
 * @property string|null $url the asset the site stored its own copy from; null when the art store holds the file
 * @property Carbon $checked_at
 * @property Carbon|null $next_at when a miss is asked again
 */
class BnetItemIcon extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'item_id';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'next_at' => 'datetime'];
    }
}
