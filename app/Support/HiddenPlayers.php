<?php

namespace App\Support;

use App\Actions\Public\ResolvePlayerName;
use App\Models\Character;
use App\Models\CharacterClaim;

/**
 * Which player names other players' pages must not print (docs/DESIGN.md, Claims with Battle.net, Hidden): the claims
 * their players hid, read once per request. A name read from the combat log carries a GUID and is hidden when both its
 * key and its GUID's tail match a claim; a name with no GUID is hidden when its key matches.
 */
class HiddenPlayers
{
    private const string GUID = '/^Player-\d+-([0-9A-Fa-f]{8})$/';

    /** @var array<string, int>|null name key => Battle.net character id */
    private ?array $claims = null;

    /** What a page reads in place of a hidden name. */
    public static function label(): string
    {
        return ResolvePlayerName::UNKNOWN;
    }

    public function hides(?string $name, ?string $guid = null): bool
    {
        if ($name === null || $name === '') {
            return false;
        }
        $claimed = $this->claims()[Character::keyFor($name)] ?? null;
        if ($claimed === null) {
            return false;
        }
        if ($guid === null) {
            return true;
        }

        return self::tail($guid) === $claimed;
    }

    /** The name as a page prints it: itself, or `label()` when its player hid it. */
    public function shown(string $name, ?string $guid = null): string
    {
        return $this->hides($name, $guid) ? self::label() : $name;
    }

    /** The character id Battle.net knows a GUID by: its last 8 hex digits. Null for text that is not a player GUID. */
    public static function tail(string $guid): ?int
    {
        return preg_match(self::GUID, $guid, $found) === 1 ? (int) hexdec($found[1]) : null;
    }

    /** @return array<string, int> */
    private function claims(): array
    {
        return $this->claims ??= CharacterClaim::query()->where('hidden', true)->pluck('battlenet_id', 'name_key')
            ->map(fn (mixed $id): int => (int) $id)->all();
    }
}
