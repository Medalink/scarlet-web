<?php

namespace App\Support\Battlenet;

/** What a character's stored sections state, as `Fact` values to facts: ids and numbers, never Blizzard's bodies. */
final class SectionFacts
{
    /**
     * @param  array<int, array<mixed>>  $bodies  the stored body of each `Section` the character has, by section id
     * @return array<string, mixed>
     */
    public static function of(array $bodies): array
    {
        $facts = [];
        foreach ($bodies as $section => $body) {
            $facts += match (Section::tryFrom($section)) {
                Section::Equipment => [Fact::Gear->value => self::gear($body)],
                Section::Achievements => [Fact::Achievements->value => self::achievements($body)],
                Section::AchievementStatistics => [Fact::Stats->value => $body['stats'] ?? []],
                Section::Statistics => [Fact::Vitals->value => self::vitals($body)],
                Section::Professions => self::professions($body),
                Section::Specializations => [Fact::Talents->value => self::talents($body)],
                Section::Reputations => [Fact::Reputations->value => self::reputations($body)],
                Section::Titles => [Fact::Titles->value => $body['ids'] ?? [], Fact::Title->value => $body['active'] ?? null],
                Section::PvpSummary => [Fact::Kills->value => $body['kills'] ?? null],
                Section::Quests => [Fact::Quests->value => count($body)],
                Section::Mounts => [Fact::Mounts->value => $body],
                Section::Pets => [Fact::Pets->value => array_column($body['pets'] ?? [], 'species')],
                Section::Toys => [Fact::Toys->value => $body],
                default => [],
            };
        }

        return $facts;
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{string, int, string|null, list<int>, list<int>, list<int>}>
     */
    private static function gear(array $rows): array
    {
        return array_values(array_map(fn (array $row): array => [$row['slot'], $row['item'], $row['quality'] ?? null, $row['bonus'] ?? [], $row['enchants'] ?? [], $row['gems'] ?? []], $rows));
    }

    /**
     * @param  array<mixed>  $body
     * @return list<array{int, int}> completed achievements as `[id, unix seconds]`
     */
    private static function achievements(array $body): array
    {
        return array_values(array_map(fn (array $row): array => [$row[0], intdiv($row[1], 1000)], $body['done'] ?? []));
    }

    /**
     * @param  array<mixed>  $body
     * @return array{int, int}|null
     */
    private static function vitals(array $body): ?array
    {
        return isset($body['health'], $body['power']) ? [$body['health'], $body['power']] : null;
    }

    /**
     * @param  array<mixed>  $body
     * @return array<string, mixed> `profs` as `[profession, tier, skill, max]` and the recipes of every tier, sorted
     */
    private static function professions(array $body): array
    {
        $profs = [];
        $recipes = [];
        foreach ([...($body['primaries'] ?? []), ...($body['secondaries'] ?? [])] as $profession) {
            foreach ($profession['tiers'] as $tier) {
                $profs[] = [$profession['id'], $tier['id'], $tier['skill'], $tier['max']];
                array_push($recipes, ...$tier['recipes']);
            }
        }
        $recipes = array_values(array_unique($recipes));
        sort($recipes);

        return [Fact::Professions->value => $profs, Fact::Recipes->value => $recipes];
    }

    /**
     * @param  array<mixed>  $groups
     * @return list<array{int|null, int|null, array<mixed>}> the specializations of the active group (else the first) as `[spec, points, [[talent, rank]]]`
     */
    private static function talents(array $groups): array
    {
        $active = null;
        foreach ($groups as $group) {
            $active ??= $group;
            if ($group['active'] === true) {
                $active = $group;
                break;
            }
        }

        return array_values(array_map(fn (array $spec): array => [$spec['id'], $spec['points'], $spec['talents']], $active['specs'] ?? []));
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{int, int, int}> `[faction, raw standing, tier]`
     */
    private static function reputations(array $rows): array
    {
        return array_values(array_map(fn (array $row): array => [$row['id'], $row['raw'], $row['tier']], $rows));
    }
}
