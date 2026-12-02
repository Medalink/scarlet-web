<?php

namespace App\Support\Battlenet;

use App\Models\Character;

/** One member of a guild roster, whatever their level. */
final readonly class RosterMember
{
    private const int NAME_LENGTH = 64;

    public function __construct(
        public string $nameKey,
        public string $name,
        public int $battlenetId,
        public int $level,
        public int $classId,
        public int $raceId,
        public int $rank,
    ) {}

    /**
     * Every member of a roster body, or null when the body is not the roster of the guild asked for or any member lacks
     * a field or has a name longer than the column: a roster is stored whole or not at all.
     *
     * @param  array<string, mixed>  $body
     * @return list<self>|null
     */
    public static function listFrom(array $body, int $guildId): ?array
    {
        $members = Body::at($body, 'members');
        if (Body::at($body, 'guild', 'id') !== $guildId || ! is_array($members)) {
            return null;
        }
        $byKey = [];
        foreach ($members as $member) {
            $parsed = self::from($member);
            if ($parsed === null || mb_strlen($parsed->name) > self::NAME_LENGTH) {
                return null;
            }
            $byKey[$parsed->nameKey] = $parsed;
        }

        return array_values($byKey);
    }

    private static function from(mixed $member): ?self
    {
        $name = Body::at($member, 'character', 'name');
        $surname = Body::at($member, 'character', 'surname');
        $id = Body::at($member, 'character', 'id');
        $level = Body::at($member, 'character', 'level');
        $class = Body::at($member, 'character', 'playable_class', 'id');
        $race = Body::at($member, 'character', 'playable_race', 'id');
        $rank = Body::at($member, 'rank');
        if (! is_string($name) || $name === '' || ! is_string($surname) || $surname === '' || ! is_int($id) || ! is_int($level) || ! is_int($class) || ! is_int($race) || ! is_int($rank)) {
            return null;
        }
        $full = $name.'-'.$surname;

        return new self(Character::keyFor($full), $full, $id, $level, $class, $race, $rank);
    }
}
