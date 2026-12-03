<?php

namespace App\View\Character;

use App\Actions\Public\Character\ReputationGoals;
use App\Actions\Public\Character\SessionRecords;
use App\Actions\Public\Character\SkillGoals;
use App\Actions\Rollups\RulesetSummaries;
use App\Models\Character;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** The Level, Skills, Reputation and Records at the top of the overview of /c/{name}, in the order of the app's Character Overview. */
final class Goals
{
    public const array TIERS = [1 => 'Hated', 2 => 'Hostile', 3 => 'Unfriendly', 4 => 'Neutral', 5 => 'Friendly', 6 => 'Honored', 7 => 'Revered', 8 => 'Exalted'];

    private const array RECORDS = [
        SessionRecords::XP_HOUR => 'Most XP an hour',
        SessionRecords::GOLD_HOUR => 'Most gold an hour',
        SessionRecords::KILLS_HOUR => 'Most kills an hour',
        SessionRecords::GATHERS_HOUR => 'Most gathers an hour',
        SessionRecords::XP => 'Most XP in a session',
        SessionRecords::KILLS => 'Most kills in a session',
        SessionRecords::GATHERS => 'Most gathers in a session',
        SessionRecords::ITEM => 'Most of one item',
        SessionRecords::QUESTS => 'Most quests in a session',
        SessionRecords::LOOT => 'Most items looted in a session',
        SessionRecords::PLAYED => 'Longest session',
        SessionRecords::BALANCE => 'Highest balance',
    ];

    private const int REPUTATIONS_SHOWN = 6;

    /**
     * @param  array<string, mixed>  $goals  the answer of App\Actions\Public\CharacterGoals
     * @param  array<string, mixed>|null  $armory  the answer of ReadCharacterArmory; Blizzard's current skill and standing replace Scarlet's
     * @return array<string, mixed>
     */
    public static function data(array $goals, Character $character, ?array $armory = null): array
    {
        $skills = self::skills(self::mergedSkills($goals['skills'], $armory['professions'] ?? null));
        $reputation = self::reputation(self::mergedReputations($goals['reputation'], $armory['reputations'] ?? null));

        return [
            'level' => self::level($character->level, $goals['xp']),
            'skills' => $skills,
            'reputation' => $reputation,
            'reputationWide' => $reputation !== null && $skills !== null,
            'records' => self::records($goals['records']),
        ];
    }

    /**
     * @param  list<array{name: string, names: list<string>, rank: int, max: int, kind: string, unlearned: array{last_held: string, gone_by: string}|null}>  $skills
     * @param  list<array{name: string, skill: int|null, max: int|null, recipes: int}>|null  $professions
     * @return list<array{name: string, names: list<string>, rank: int, max: int, kind: string, unlearned: array{last_held: string, gone_by: string}|null}>
     */
    private static function mergedSkills(array $skills, ?array $professions): array
    {
        $blizzard = [];
        foreach ($professions ?? [] as $profession) {
            if ($profession['skill'] !== null && $profession['max'] !== null) {
                $blizzard[mb_strtolower($profession['name'])] = $profession;
            }
        }
        foreach ($skills as $i => $skill) {
            foreach ([$skill['name'], ...$skill['names']] as $name) {
                $held = $blizzard[mb_strtolower($name)] ?? null;
                if ($held !== null) {
                    unset($blizzard[mb_strtolower($name)]);
                    if ($skill['unlearned'] === null) {
                        $skills[$i] = [...$skill, 'rank' => max($skill['rank'], $held['skill']), 'max' => max($skill['max'], $held['max'])];
                    }
                    break;
                }
            }
        }
        foreach ($blizzard as $held) {
            $skills[] = ['name' => $held['name'], 'names' => [$held['name']], 'rank' => $held['skill'], 'max' => $held['max'], 'kind' => SkillGoals::PROFESSION, 'unlearned' => null];
        }

        return $skills;
    }

    /**
     * Blizzard's tier is Scarlet's less one.
     *
     * @param  list<array{id: int, name: string, tier: int, standing: int, from: int, to: int}>  $reps
     * @param  list<array{name: string, tier: int, value: int|null, max: int|null}>|null  $blizzard
     * @return list<array{id: int, name: string, tier: int, share: float}>
     */
    private static function mergedReputations(array $reps, ?array $blizzard): array
    {
        $rows = [];
        foreach ($reps as $rep) {
            $rows[mb_strtolower($rep['name'])] = ['id' => $rep['id'], 'name' => $rep['name'], 'tier' => $rep['tier'], 'share' => self::share($rep['standing'] - $rep['from'], $rep['to'] - $rep['from'])];
        }
        foreach ($blizzard ?? [] as $i => $rep) {
            $tier = $rep['tier'] + 1;
            if (! isset(self::TIERS[$tier])) {
                continue;
            }
            $share = $tier >= ReputationGoals::EXALTED_TIER ? 100.0 : ($rep['value'] !== null && $rep['max'] !== null ? self::share($rep['value'], $rep['max']) : 0.0);
            $key = mb_strtolower($rep['name']);
            if (isset($rows[$key]) && [$rows[$key]['tier'], $rows[$key]['share']] >= [$tier, $share]) {
                continue;
            }
            $rows[$key] = ['id' => $rows[$key]['id'] ?? -1 - $i, 'name' => $rep['name'], 'tier' => $tier, 'share' => $share];
        }
        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => [$b['tier'], $b['share'], $a['name']] <=> [$a['tier'], $a['share'], $b['name']]);

        return $rows;
    }

    /**
     * @param  array{xp: int, max: int}|null  $xp
     * @return array{rows: list<array{0: string, 1: float, 2: string}>}|null
     */
    private static function level(?int $level, ?array $xp): ?array
    {
        if ($level === null || $level < 1) {
            return null;
        }
        $cap = RulesetSummaries::TARGET_LEVEL;
        $rows = [['Level', self::share($level, $cap), $level.' of '.$cap]];
        if ($xp !== null && $level < $cap) {
            $rows[] = ['To level '.($level + 1), self::share($xp['xp'], $xp['max']), Format::number($xp['xp']).' of '.Format::number($xp['max']).' XP'];
        }

        return ['rows' => $rows];
    }

    /**
     * @param  list<array{name: string, rank: int, max: int, kind: string, unlearned: array{last_held: string, gone_by: string}|null}>  $skills
     * @return array{groups: list<array{title: string, rows: list<array{0: string, 1: float, 2: string}>}>, unlearned: list<array{name: string, rank: string, held: HtmlString}>}|null
     */
    private static function skills(array $skills): ?array
    {
        $held = array_values(array_filter($skills, fn (array $skill): bool => $skill['unlearned'] === null));
        $gone = array_values(array_filter($skills, fn (array $skill): bool => $skill['unlearned'] !== null));
        usort($gone, fn (array $a, array $b): int => [$b['unlearned']['last_held'], $a['name']] <=> [$a['unlearned']['last_held'], $b['name']]);
        $groups = [];
        foreach ([SkillGoals::PROFESSION => 'Professions', SkillGoals::WEAPON => 'Weapons and defense'] as $kind => $title) {
            $of = array_values(array_filter($held, fn (array $skill): bool => $skill['kind'] === $kind));
            usort($of, function (array $a, array $b): int {
                $left = fn (array $skill): int => $skill['max'] - $skill['rank'];

                return [$left($a) > 0 ? 0 : 1, $left($a), $a['name']] <=> [$left($b) > 0 ? 0 : 1, $left($b), $b['name']];
            });
            if ($of !== []) {
                $groups[] = ['title' => $title, 'rows' => array_map(fn (array $skill): array => [$skill['name'], self::share($skill['rank'], $skill['max']), Format::number($skill['rank']).' of '.Format::number($skill['max'])], $of)];
            }
        }

        if ($groups === [] && $gone === []) {
            return null;
        }

        return [
            'groups' => $groups,
            'unlearned' => array_map(fn (array $skill): array => [
                'name' => $skill['name'], 'rank' => Format::number($skill['rank']).' / '.Format::number($skill['max']),
                'held' => Dates::join('Last held ', Dates::day((string) $skill['unlearned']['last_held'])),
            ], $gone),
        ];
    }

    /**
     * @param  list<array{id: int, name: string, tier: int, share: float}>  $reps
     * @return array{summary: string, count: int, closest: list<array{0: string, 1: float, 2: string}>, rest: list<array{0: string, 1: float, 2: string}>}|null
     */
    private static function reputation(array $reps): ?array
    {
        if ($reps === []) {
            return null;
        }
        $tiers = array_count_values(array_column($reps, 'tier'));
        krsort($tiers);
        $row = fn (array $rep): array => [$rep['name'], $rep['share'], self::TIERS[$rep['tier']]];
        $closest = array_slice(array_filter($reps, fn (array $rep): bool => $rep['tier'] < ReputationGoals::EXALTED_TIER), 0, self::REPUTATIONS_SHOWN);
        $shown = array_column($closest, 'id');
        $rest = array_filter($reps, fn (array $rep): bool => ! in_array($rep['id'], $shown, true));

        return [
            'summary' => implode(' · ', array_map(fn (int $tier, int $count): string => self::TIERS[$tier].' '.$count, array_keys($tiers), $tiers)),
            'count' => count($reps),
            'closest' => array_map($row, $closest),
            'rest' => array_map($row, array_values($rest)),
        ];
    }

    /**
     * @param  list<array{key: string, value: int|float, at: string, from: int|null, to: int|null, item: string|null}>  $records
     * @return array{cols: int, tiles: list<array{label: string, value: string, sub: HtmlString}>}|null
     */
    private static function records(array $records): ?array
    {
        $tiles = [];
        foreach ($records as $record) {
            $level = match (true) {
                $record['key'] === SessionRecords::BALANCE => null,
                $record['from'] !== null && $record['to'] !== null && $record['to'] > $record['from'] => 'levels '.$record['from'].' to '.$record['to'],
                ($record['to'] ?? $record['from']) !== null => 'level '.($record['to'] ?? $record['from']),
                default => null,
            };
            $tiles[] = [
                'label' => self::RECORDS[$record['key']],
                'value' => self::value($record['key'], $record['value']),
                'sub' => Dates::join(...array_values(array_filter([Dates::day($record['at']), $level === null ? null : ' · '.$level, $record['item'] === null ? null : ' · '.$record['item']]))),
            ];
        }
        if ($tiles === []) {
            return null;
        }
        $count = count($tiles);

        return ['cols' => $count % 4 !== 0 && $count % 3 === 0 ? 3 : min(4, $count), 'tiles' => $tiles];
    }

    private static function value(string $key, int|float $value): string
    {
        return match ($key) {
            SessionRecords::GOLD_HOUR, SessionRecords::BALANCE => Format::moneyText($value),
            SessionRecords::PLAYED => Format::duration($value),
            SessionRecords::KILLS_HOUR, SessionRecords::GATHERS_HOUR => $value >= 10 ? Format::number($value) : (string) round($value, 1),
            default => Format::number($value),
        };
    }

    private static function share(int|float $part, int|float $whole): float
    {
        return $whole <= 0 ? 0.0 : round(max(0, min(1, $part / $whole)) * 100, 1);
    }
}
