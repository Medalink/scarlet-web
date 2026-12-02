<?php

namespace App\Support;

/**
 * Decoder versions (`DECODER_VERSION` in part/src/decode.rs) that only add rows for one sharing group and change nothing
 * else. A session decoded before such a version needs a new decode only when it has a part of that group; an addon day
 * never does (docs/DESIGN.md, Re-decode).
 */
final class DecoderVersions
{
    /** The version => the group whose rows it added. */
    public const array GROUP_ONLY = [33 => SharingGroup::COMBATLOG, 34 => SharingGroup::BUILD];

    /** The newest version, at or below `$version`, that changed rows of every session. */
    public static function full(int $version): int
    {
        while (isset(self::GROUP_ONLY[$version])) {
            $version--;
        }

        return $version;
    }

    /**
     * The group-only versions above the full one, up to `$version`.
     *
     * @return array<int, string> version => group
     */
    public static function additions(int $version): array
    {
        return array_filter(self::GROUP_ONLY, fn (int $added): bool => $added <= $version, ARRAY_FILTER_USE_KEY);
    }
}
