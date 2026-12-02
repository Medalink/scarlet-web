<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A character's one guild membership, whatever its level: the only place a character's guild is stored. A name is a
 * member of at most one guild of its region. `rank` is null until a roster read says it.
 *
 * @property int $guild_id
 * @property string $name_key
 * @property string $name
 * @property int|null $battlenet_id
 * @property int $level
 * @property int $class_id
 * @property int $race_id
 * @property int|null $rank
 */
class BnetGuildMember extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * The rows of the name in the guilds of its region.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfCharacter(Builder $query, BnetCharacter $character): Builder
    {
        return $query->where('name_key', $character->name_key)
            ->whereIn('guild_id', BnetGuild::query()->where('region', $character->region)->select('id'));
    }
}
