<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Blizzard's guild, one row per region and the game's own guild id, which is unique only within a region. A character's
 * profile creates it; its roster read fills the rest.
 *
 * @property int $id
 * @property string $region
 * @property int $battlenet_id
 * @property string $slug
 * @property string $name
 * @property string|null $faction
 * @property int|null $ruleset_id
 * @property int|null $member_count the size the guild's own body states
 * @property Carbon|null $created_ts
 * @property string|null $last_modified the roster's Last-Modified, sent back as If-Modified-Since
 * @property Carbon|null $roster_at when the stored roster was last replaced
 * @property Carbon|null $checked_at
 * @property Carbon $next_at
 * @property int $misses how many times in a row the API held no guild
 */
class BnetGuild extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_ts' => 'datetime',
            'roster_at' => 'datetime',
            'checked_at' => 'datetime',
            'next_at' => 'datetime',
        ];
    }

    /** The address segment of a guild after `/guilds/`: Blizzard's slug and the guild's own id, since a slug alone is not unique. */
    public static function segment(int $battlenetId, ?string $slug = null): string
    {
        return ($slug === null || $slug === '' ? '' : $slug.'-').$battlenetId;
    }

    /** The guild's id in an address segment: the digits after its last hyphen, or the whole segment when it is only digits. */
    public static function idOfSegment(string $segment): ?int
    {
        return preg_match('/^(?:.*-)?([0-9]{1,18})$/D', $segment, $found) === 1 ? (int) $found[1] : null;
    }

    /** The guild page of a Blizzard guild id as a path, for the pages that link a guild: `/guilds/lantern-hall-4417`. */
    public static function pathOf(int $battlenetId, ?string $slug = null): string
    {
        return route('guilds.show', ['slug' => self::segment($battlenetId, $slug)], false);
    }

    /** The path of this guild's page. */
    public function path(): string
    {
        return self::pathOf($this->battlenet_id, $this->slug);
    }

    /** @return HasMany<BnetGuildMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(BnetGuildMember::class, 'guild_id');
    }
}
