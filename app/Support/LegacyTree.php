<?php

namespace App\Support;

/** The three Legacy trees, by the `treeID` of an `LN` line (`legacy_ranks.tree_id`). */
enum LegacyTree: int
{
    case Professions = 1187;
    case Adventure = 1188;
    case Progression = 1189;

    public function label(): string
    {
        return match ($this) {
            self::Professions => 'Professions',
            self::Adventure => 'Adventure',
            self::Progression => 'Progression',
        };
    }

    /** @return list<int> */
    public static function ids(): array
    {
        return array_map(fn (self $tree): int => $tree->value, self::cases());
    }
}
