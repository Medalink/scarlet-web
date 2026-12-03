<?php

namespace App\Support\Battlenet;

/**
 * How each `Section` body is read down to what the site stores. A row or field that is not the shape read here makes
 * the whole body null: a body is stored whole or not at all. Names go to the catalog; `_links`, `key` and `character`
 * never reach the database.
 *
 * @phpstan-import-type Name from Trimmed
 */
final class SectionTrim
{
    /** @param  array<string, mixed>  $body */
    public static function equipment(array $body): ?Trimmed
    {
        $items = self::rows($body, 'equipped_items');
        if ($items === null) {
            return null;
        }
        $kept = [];
        $names = [];
        foreach ($items as $item) {
            $slot = self::str($item, 'slot', 'type');
            $id = self::int($item, 'item', 'id');
            if ($slot === null || $id === null) {
                return null;
            }
            $name = self::str($item, 'name');
            if ($name !== null) {
                $names[] = ['kind' => CatalogKind::Item, 'id' => $id, 'name' => $name];
            }
            $kept[] = array_filter([
                'slot' => $slot,
                'item' => $id,
                'quantity' => self::int($item, 'quantity'),
                'context' => self::int($item, 'context'),
                'bonus' => self::ints($item['bonus_list'] ?? []),
                'quality' => self::str($item, 'quality', 'type'),
                'binding' => self::str($item, 'binding', 'type'),
                'armor' => self::num($item, 'armor', 'value'),
                'level' => self::int($item, 'requirements', 'level', 'value'),
                'durability' => self::int($item, 'durability', 'value'),
                'stats' => self::stats($item['stats'] ?? []),
                'enchants' => self::collect($item['enchantments'] ?? [], 'enchantment_id'),
                'gems' => self::collect($item['sockets'] ?? [], 'item', 'id'),
            ], fn (mixed $value): bool => $value !== null && $value !== []);
        }

        return new Trimmed($kept, $names);
    }

    /** @param  array<string, mixed>  $body */
    public static function media(array $body): ?Trimmed
    {
        $assets = self::rows($body, 'assets');
        if ($assets === null) {
            return null;
        }
        $kept = [];
        foreach ($assets as $asset) {
            $key = self::str($asset, 'key');
            $value = self::str($asset, 'value');
            if ($key === null || $value === null) {
                return null;
            }
            $kept[$key] = $value;
        }

        return new Trimmed($kept);
    }

    /** @param  array<string, mixed>  $body */
    public static function achievements(array $body): ?Trimmed
    {
        $rows = self::rows($body, 'achievements');
        $points = self::int($body, 'total_points');
        if ($rows === null || $points === null) {
            return null;
        }
        $done = [];
        $names = [];
        foreach ($rows as $row) {
            $id = self::int($row, 'id');
            if ($id === null) {
                return null;
            }
            $at = self::int($row, 'completed_timestamp');
            if ($at === null) {
                continue;
            }
            $done[] = [$id, $at];
            $name = self::str($row, 'achievement', 'name');
            if ($name !== null) {
                $names[] = ['kind' => CatalogKind::Achievement, 'id' => $id, 'name' => $name];
            }
        }

        return new Trimmed(['points' => $points, 'count' => self::int($body, 'total_quantity') ?? count($done), 'done' => $done], $names);
    }

    /** @param  array<string, mixed>  $body */
    public static function achievementStatistics(array $body): ?Trimmed
    {
        $categories = self::rows($body, 'categories');
        if ($categories === null) {
            return null;
        }
        $values = [];
        $names = [];
        foreach ($categories as $category) {
            $groups = self::rows($category, 'sub_categories');
            if ($groups === null) {
                return null;
            }
            foreach ([$category, ...$groups] as $group) {
                $rows = self::rows($group, 'statistics');
                if ($rows === null) {
                    return null;
                }
                foreach ($rows as $row) {
                    $id = self::int($row, 'id');
                    $quantity = self::num($row, 'quantity');
                    if ($id === null || $quantity === null) {
                        return null;
                    }
                    $values[$id] = $quantity;
                    $name = self::str($row, 'name');
                    if ($name !== null) {
                        $names[] = ['kind' => CatalogKind::Stat, 'id' => $id, 'name' => $name];
                    }
                }
            }
        }

        return new Trimmed(['stats' => $values], $names);
    }

    /** @param  array<string, mixed>  $body */
    public static function statistics(array $body): ?Trimmed
    {
        if (self::num($body, 'health') === null || self::num($body, 'power') === null) {
            return null;
        }

        return new Trimmed(self::bare($body));
    }

    /** @param  array<string, mixed>  $body */
    public static function professions(array $body): ?Trimmed
    {
        $kept = [];
        foreach (['primaries', 'secondaries'] as $group) {
            $rows = self::rows($body, $group);
            if ($rows === null) {
                return null;
            }
            foreach ($rows as $row) {
                $id = self::int($row, 'profession', 'id');
                $tiers = self::rows($row, 'tiers');
                if ($id === null || $tiers === null) {
                    return null;
                }
                $kept[$group][] = ['id' => $id, 'tiers' => array_map(fn (array $tier): array => [
                    'id' => self::int($tier, 'tier', 'id'),
                    'skill' => self::int($tier, 'skill_points'),
                    'max' => self::int($tier, 'max_skill_points'),
                    'recipes' => self::collect($tier['known_recipes'] ?? [], 'id'),
                ], $tiers)];
            }
        }

        return new Trimmed($kept);
    }

    /** @param  array<string, mixed>  $body */
    public static function specializations(array $body): ?Trimmed
    {
        $groups = self::rows($body, 'specialization_groups');
        if ($groups === null) {
            return null;
        }
        $kept = [];
        foreach ($groups as $group) {
            $specs = self::rows($group, 'specializations');
            if ($specs === null) {
                return null;
            }
            $kept[] = ['active' => ($group['is_active'] ?? false) === true, 'specs' => array_map(fn (array $spec): array => [
                'id' => self::int($spec, 'specialization', 'id'),
                'points' => self::int($spec, 'spent_points'),
                'talents' => array_map(
                    fn (array $talent): array => [self::int($talent, 'talent', 'id'), self::int($talent, 'talent_rank') ?? 1],
                    self::rows($spec, 'talents') ?? [],
                ),
            ], $specs)];
        }

        return new Trimmed($kept);
    }

    /** @param  array<string, mixed>  $body */
    public static function reputations(array $body): ?Trimmed
    {
        $rows = self::rows($body, 'reputations');
        if ($rows === null) {
            return null;
        }
        $kept = [];
        $names = [];
        foreach ($rows as $row) {
            $id = self::int($row, 'faction', 'id');
            $raw = self::int($row, 'standing', 'raw');
            $tier = self::int($row, 'standing', 'tier');
            if ($id === null || $raw === null || $tier === null) {
                return null;
            }
            $kept[] = ['id' => $id, 'raw' => $raw, 'value' => self::int($row, 'standing', 'value'), 'max' => self::int($row, 'standing', 'max'), 'tier' => $tier];
            $name = self::str($row, 'faction', 'name');
            if ($name !== null) {
                $names[] = ['kind' => CatalogKind::Reputation, 'id' => $id, 'name' => $name];
            }
        }

        return new Trimmed($kept, $names);
    }

    /** @param  array<string, mixed>  $body */
    public static function titles(array $body): ?Trimmed
    {
        $rows = self::rows($body, 'titles');
        if ($rows === null) {
            return null;
        }
        $active = $body['active_title'] ?? null;
        $names = [];
        foreach ($active === null ? $rows : [...$rows, $active] as $row) {
            $id = self::int($row, 'id');
            if ($id === null) {
                return null;
            }
            $name = self::str($row, 'name');
            if ($name !== null) {
                $names[$id] = ['kind' => CatalogKind::Title, 'id' => $id, 'name' => $name];
            }
        }

        return new Trimmed(['ids' => array_map(fn (array $row): ?int => self::int($row, 'id'), $rows), 'active' => self::int($active, 'id')], array_values($names));
    }

    /** @param  array<string, mixed>  $body */
    public static function pvpSummary(array $body): ?Trimmed
    {
        $kills = self::int($body, 'honorable_kills');
        if ($kills === null) {
            return null;
        }

        return new Trimmed(['kills' => $kills, 'rank' => self::int($body, 'pvp_rank')]);
    }

    /** @param  array<string, mixed>  $body */
    public static function quests(array $body): ?Trimmed
    {
        $rows = self::rows($body, 'quests');
        $ids = $rows === null ? null : self::column($rows, 'id');
        if ($ids === null || count($ids) !== count($rows)) {
            return null;
        }
        sort($ids);

        return new Trimmed($ids);
    }

    /** @param  array<string, mixed>  $body */
    public static function mounts(array $body): ?Trimmed
    {
        return self::collection($body, 'mounts', 'mount', 'id');
    }

    /** @param  array<string, mixed>  $body */
    public static function toys(array $body): ?Trimmed
    {
        return self::collection($body, 'toys', 'toy', 'id');
    }

    /** @param  array<string, mixed>  $body */
    public static function pets(array $body): ?Trimmed
    {
        $rows = self::rows($body, 'pets');
        if ($rows === null) {
            return null;
        }
        $kept = [];
        foreach ($rows as $row) {
            $species = self::int($row, 'species', 'id');
            if ($species === null) {
                return null;
            }
            $kept[] = array_filter(['species' => $species, 'level' => self::int($row, 'level'), 'quality' => self::str($row, 'quality', 'type')], fn (mixed $value): bool => $value !== null);
        }

        return new Trimmed(['slots' => self::int($body, 'unlocked_battle_pet_slots'), 'pets' => $kept]);
    }

    /** @param  array<string, mixed>  $body */
    private static function collection(array $body, string $key, string ...$path): ?Trimmed
    {
        $rows = self::rows($body, $key);
        $ids = $rows === null ? null : self::column($rows, ...$path);
        if ($ids === null || count($ids) !== count($rows)) {
            return null;
        }

        return new Trimmed($ids);
    }

    /**
     * @param  array<mixed>  $body
     * @return list<array<string, mixed>>|null a missing key is no rows; a key that is not a list of objects is null
     */
    private static function rows(array $body, string $key): ?array
    {
        $rows = $body[$key] ?? [];
        if (! is_array($rows) || ! array_is_list($rows)) {
            return null;
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                return null;
            }
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /** @return list<int>|null null when a row has no int at the path */
    private static function column(mixed $rows, string ...$path): ?array
    {
        if (! is_array($rows)) {
            return null;
        }
        $ids = [];
        foreach ($rows as $row) {
            $id = self::int($row, ...$path);
            if ($id === null) {
                return null;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /** @return list<int> the ids the rows have at the path; a row with none is left out */
    private static function collect(mixed $rows, string ...$path): array
    {
        $ids = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = self::int($row, ...$path);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @return array<string, int|float> a stat type and its value */
    private static function stats(mixed $stats): array
    {
        $kept = [];
        foreach (is_array($stats) ? $stats : [] as $stat) {
            $type = self::str($stat, 'type', 'type');
            $value = self::num($stat, 'value');
            if ($type !== null && $value !== null) {
                $kept[$type] = $value;
            }
        }

        return $kept;
    }

    /** @return list<int> */
    private static function ints(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_int(...))) : [];
    }

    /**
     * @param  array<mixed>  $node
     * @return array<mixed>
     */
    private static function bare(array $node): array
    {
        $kept = [];
        foreach ($node as $key => $value) {
            if (in_array($key, ['_links', 'key', 'character', 'name', 'display', 'display_string'], true)) {
                continue;
            }
            $kept[$key] = is_array($value) ? self::bare($value) : $value;
        }

        return $kept;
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

    private static function int(mixed $node, string ...$path): ?int
    {
        $value = self::at($node, ...$path);

        return is_int($value) ? $value : null;
    }

    private static function num(mixed $node, string ...$path): int|float|null
    {
        $value = self::at($node, ...$path);

        return is_int($value) || is_float($value) ? $value : null;
    }

    private static function str(mixed $node, string ...$path): ?string
    {
        $value = self::at($node, ...$path);

        return is_string($value) ? $value : null;
    }
}
