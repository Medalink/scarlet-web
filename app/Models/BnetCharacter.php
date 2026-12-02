<?php

namespace App\Models;

use App\Support\Battlenet\Subject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Blizzard's public profile of one character, keyed by region and lower-case name. `battlenet_id` is the game's own id
 * of the character; it is indexed and not unique, because a name can change hands and two characters can share a tail.
 * `expect_id` is the id a combat log GUID gives the character, when the name must belong to it.
 *
 * @property int $id
 * @property string $region
 * @property string $name_key
 * @property string $name
 * @property int|null $battlenet_id
 * @property Subject $tier
 * @property int|null $expect_id
 * @property int|null $level
 * @property int|null $class_id
 * @property int|null $race_id
 * @property string|null $gender
 * @property string|null $faction
 * @property int|null $ruleset_id the ruleset the profile names
 * @property int|null $achievement_points
 * @property Carbon|null $last_login_at
 * @property string|null $last_modified the profile's Last-Modified, sent back as If-Modified-Since
 * @property Carbon|null $sections_login_at the last login the stored sections were read at
 * @property int|null $guild_id
 * @property string|null $guild_slug
 * @property string|null $guild_name
 * @property string|null $main_file the stored full-body render, named by the sha1 of its address
 * @property string|null $avatar_file the stored avatar
 * @property Carbon|null $seen_at
 * @property Carbon|null $checked_at
 * @property Carbon $next_at
 * @property int $misses how many times in a row the API held no profile
 */
class BnetCharacter extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tier' => Subject::class,
            'last_login_at' => 'datetime',
            'sections_login_at' => 'datetime',
            'seen_at' => 'datetime',
            'checked_at' => 'datetime',
            'next_at' => 'datetime',
        ];
    }

    /** @return HasMany<BnetCharacterSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(BnetCharacterSection::class, 'character_id');
    }
}
