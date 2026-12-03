<?php

namespace App\Support\Battlenet;

/**
 * The figures of a snapshot (docs/DESIGN.md, Battle.net game data, Snapshots), read from the stored sections as
 * `SectionTrim` shapes them. A key is left out when its section is not stored; names are never kept, since
 * `bnet_catalog` holds them. A map keyed by id is an object, so an empty one stays `{}` and ids `0..n` stay a map.
 */
final class SnapshotFigures
{
    /**
     * @param  array<int, mixed>  $sections  the stored body of each section, by `Section` value
     * @return array<string, mixed>
     */
    public static function fromSections(array $sections): array
    {
        $figures = [];
        foreach (Section::cases() as $section) {
            $body = $sections[$section->value] ?? null;
            if (! is_array($body)) {
                continue;
            }
            $figures = [...$figures, ...match ($section) {
                Section::AchievementStatistics => ['stats' => (object) self::stats($body)],
                Section::Reputations => ['reps' => (object) self::reps($body)],
                Section::Professions => ['skills' => (object) self::skills($body)],
                Section::Quests => ['quests' => count($body)],
                Section::Mounts => ['mounts' => count($body)],
                Section::Toys => ['toys' => count($body)],
                Section::Achievements => ['achievements' => self::count($body, 'done')],
                Section::Pets => ['pets' => self::count($body, 'pets')],
                Section::Titles => ['titles' => self::count($body, 'ids')],
                Section::PvpSummary => ['honor' => is_int($body['kills'] ?? null) ? $body['kills'] : 0],
                Section::Equipment => ['gear' => (object) self::gear($body)],
                Section::Specializations => self::talents($body),
                Section::Media, Section::Statistics => [],
            }];
        }

        return $figures;
    }

    /**
     * @param  array<mixed>  $body
     * @return array<int|string, int|float>
     */
    private static function stats(array $body): array
    {
        $stats = is_array($body['stats'] ?? null) ? $body['stats'] : [];

        return array_filter($stats, fn (mixed $value): bool => is_int($value) || is_float($value));
    }

    /**
     * @param  array<mixed>  $body
     * @return array<int, array{0: int, 1: int|null}> faction id to its standing tier and the value within it
     */
    private static function reps(array $body): array
    {
        $reps = [];
        foreach ($body as $row) {
            if (is_array($row) && is_int($row['id'] ?? null) && is_int($row['tier'] ?? null)) {
                $reps[$row['id']] = [$row['tier'], is_int($row['value'] ?? null) ? $row['value'] : null];
            }
        }

        return $reps;
    }

    /**
     * @param  array<mixed>  $body
     * @return array<int, int> profession id to the skill of its highest tier
     */
    private static function skills(array $body): array
    {
        $skills = [];
        foreach (['primaries', 'secondaries'] as $group) {
            foreach (is_array($body[$group] ?? null) ? $body[$group] : [] as $profession) {
                $id = is_array($profession) ? ($profession['id'] ?? null) : null;
                $top = -1;
                foreach (is_int($id) && is_array($profession['tiers'] ?? null) ? $profession['tiers'] : [] as $tier) {
                    if (is_array($tier) && is_int($tier['id'] ?? null) && is_int($tier['skill'] ?? null) && $tier['id'] > $top) {
                        $top = $tier['id'];
                        $skills[$id] = $tier['skill'];
                    }
                }
            }
        }

        return $skills;
    }

    /** @param  array<mixed>  $body */
    private static function count(array $body, string $key): int
    {
        return is_array($body[$key] ?? null) ? count($body[$key]) : 0;
    }

    /**
     * @param  array<mixed>  $body
     * @return array<string, int> slot type to item id
     */
    private static function gear(array $body): array
    {
        $gear = [];
        foreach ($body as $item) {
            if (is_array($item) && is_string($item['slot'] ?? null) && is_int($item['item'] ?? null)) {
                $gear[$item['slot']] = $item['item'];
            }
        }

        return $gear;
    }

    /**
     * @param  array<mixed>  $body
     * @return array{}|array{talents: object} talent tree id to points spent, from the active loadout; nothing without one
     */
    private static function talents(array $body): array
    {
        foreach ($body as $group) {
            if (! is_array($group) || ($group['active'] ?? false) !== true) {
                continue;
            }
            $trees = [];
            foreach (is_array($group['specs'] ?? null) ? $group['specs'] : [] as $spec) {
                if (is_array($spec) && is_int($spec['id'] ?? null) && is_int($spec['points'] ?? null)) {
                    $trees[$spec['id']] = $spec['points'];
                }
            }

            return ['talents' => (object) $trees];
        }

        return [];
    }
}
