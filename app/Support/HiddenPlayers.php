<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;
use App\Models\Character;
use App\Models\CharacterClaim;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which player names other players' pages must not print (docs/DESIGN.md, Claims with Battle.net, Hidden): the names whose
 * claims their players hid, read once per request. A name is hidden by its key alone, whatever GUID a log gives it, since a
 * log's GUID is its uploader's word.
 */
class HiddenPlayers
{
    /** @var array<string, true>|null */
    private ?array $keys = null;

    /** What a page reads in place of a hidden name. */
    public static function label(): string
    {
        return ResolvePlayerName::UNKNOWN;
    }

    public function hides(?string $name): bool
    {
        return $name !== null && $name !== '' && isset($this->keys()[Character::keyFor($name)]);
    }

    /** The name as a page prints it: itself, or `label()` when its player hid it. */
    public function shown(string $name): string
    {
        return $this->hides($name) ? self::label() : $name;
    }

    /**
     * The `name_key` of every hidden claim, as a subquery for a table that stores names.
     *
     * @return Builder<CharacterClaim>
     */
    public static function keysQuery(): Builder
    {
        return CharacterClaim::query()->where('hidden', true)->select('name_key');
    }

    /** @return array<string, true> */
    private function keys(): array
    {
        return $this->keys ??= array_fill_keys(self::keysQuery()->pluck('name_key')->all(), true);
    }
}
