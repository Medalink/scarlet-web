<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Carbon;

/** The fields of a guild's own body the site keeps. The ruleset, the faction, the size and the creation time are optional; the id and the names are the shape or nothing. */
final readonly class GuildInfo
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $faction,
        public ?int $rulesetId,
        public ?int $memberCount,
        public ?Carbon $createdAt,
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function from(array $body, int $expectedId): ?self
    {
        $id = Body::at($body, 'id');
        $slug = Body::at($body, 'slug');
        $name = Body::at($body, 'name');
        if ($id !== $expectedId || ! is_string($slug) || $slug === '' || ! is_string($name) || $name === '') {
            return null;
        }
        $faction = Body::at($body, 'faction', 'type');
        $ruleset = Body::at($body, 'ruleset', 'id');
        $count = Body::at($body, 'member_count');
        $created = Body::at($body, 'created_timestamp');

        return new self(
            $id,
            $slug,
            $name,
            is_string($faction) ? mb_strtolower($faction) : null,
            is_int($ruleset) ? $ruleset : null,
            is_int($count) ? $count : null,
            is_int($created) ? Carbon::createFromTimestampMsUTC($created) : null,
        );
    }
}
