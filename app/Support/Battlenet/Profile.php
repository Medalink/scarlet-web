<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Carbon;

/** The fields of a character's profile the site keeps. The guild and the ruleset are optional; the rest is the shape or nothing. */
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
        public ?int $guildId,
        public ?string $guildSlug,
        public ?string $guildName,
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function from(array $body): ?self
    {
        $id = self::at($body, 'id');
        $level = self::at($body, 'level');
        $class = self::at($body, 'character_class', 'id');
        $race = self::at($body, 'race', 'id');
        $gender = self::at($body, 'gender', 'type');
        $faction = self::at($body, 'faction', 'type');
        $points = self::at($body, 'achievement_points');
        $login = self::at($body, 'last_login_timestamp');
        if (! is_int($id) || ! is_int($level) || ! is_int($class) || ! is_int($race) || ! is_string($gender) || ! is_string($faction) || ! is_int($points) || ! is_int($login)) {
            return null;
        }
        $ruleset = self::at($body, 'ruleset', 'id');
        $guild = self::at($body, 'guild', 'id');
        $slug = self::at($body, 'guild', 'slug');
        $name = self::at($body, 'guild', 'name');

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
            is_int($guild) ? $guild : null,
            is_string($slug) ? $slug : null,
            is_string($name) ? $name : null,
        );
    }

    private static function at(mixed $node, string ...$path): mixed
    {
        foreach ($path as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }
}
