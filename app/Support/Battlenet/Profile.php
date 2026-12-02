<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Carbon;

/** The fields of a character's profile the site keeps. The guild (all of its id, slug and name, or none) and the ruleset are optional; the rest is the shape or nothing. */
final readonly class Profile
{
    public function __construct(
        public int $id,
        public int $level,
        public int $classId,
        public int $raceId,
        public string $gender,
        public string $faction,
        public ?int $rulesetId,
        public int $achievementPoints,
        public Carbon $lastLogin,
        public ?GuildRef $guild,
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function from(array $body): ?self
    {
        $id = Body::at($body, 'id');
        $level = Body::at($body, 'level');
        $class = Body::at($body, 'character_class', 'id');
        $race = Body::at($body, 'race', 'id');
        $gender = Body::at($body, 'gender', 'type');
        $faction = Body::at($body, 'faction', 'type');
        $points = Body::at($body, 'achievement_points');
        $login = Body::at($body, 'last_login_timestamp');
        if (! is_int($id) || ! is_int($level) || ! is_int($class) || ! is_int($race) || ! is_string($gender) || ! is_string($faction) || ! is_int($points) || ! is_int($login)) {
            return null;
        }
        $ruleset = Body::at($body, 'ruleset', 'id');
        $guildId = Body::at($body, 'guild', 'id');
        $slug = Body::at($body, 'guild', 'slug');
        $guildName = Body::at($body, 'guild', 'name');
        $guild = is_int($guildId) && is_string($slug) && $slug !== '' && is_string($guildName) && $guildName !== '' ? new GuildRef($guildId, $slug, $guildName) : null;

        return new self(
            $id,
            $level,
            $class,
            $race,
            mb_strtolower($gender),
            mb_strtolower($faction),
            is_int($ruleset) ? $ruleset : null,
            $points,
            Carbon::createFromTimestampMsUTC($login),
            $guild,
        );
    }
}
