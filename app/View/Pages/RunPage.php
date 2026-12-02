<?php

namespace App\View\Pages;

use App\Models\Character;
use App\Support\ClassRows\Meter;
use App\View\Format;
use Carbon\CarbonImmutable;

/** The data of /c/{name}/runs/{at} from the answer of App\Actions\Runs\ShowRun. */
final class RunPage
{
    /**
     * @param  array{character: Character, run: array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string|null, level: int|null, seconds: float, bosses: int, deaths: int, run_token: string|null, wing: string|null, wipes: int|null}, strip: array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}, splits: list<array{encounter_id: int|null, name: string, seconds: float, fight: float|null, median: float|null, top: float|null}>, wipes: list<array{encounter_id: int, name: string|null, wipes: int, best: float|null}>, combat: list<array{meter: string, total: int, best: int, fights: int, fight_ms: int}>, route: list<string>, floors: list<array{label: string, src: string, width: int, height: int, credit: string|null, pins: list<array{n: int, left: float, top: float, label: string, kills: int}>}>, deaths: list<array{seconds: float, killer: string|null, before: string|null}>, shared: array{members: list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable, self: bool, public: bool, economy: bool}>, bosses: list<array{name: string, encounter_id: int|null, seconds: int}>}, loot: array{loot: list<array{member: string, href: string, item_id: int, name: string, quantity: int, copper: int|null}>, moreLoot: int, rolls: list<array{item_id: int, name: string, winner: string, type: string|null, roll: int|null}>, credit: bool}, fights: list<array<string, mixed>>}  $answer
     * @return array<string, mixed>
     */
    public static function data(array $answer): array
    {
        $character = $answer['character'];
        $run = $answer['run'];
        $dungeon = $run['name'] ?? 'Instance '.$run['instance_id'];
        $who = Format::characterName($character->name);
        $base = '/c/'.rawurlencode($character->name);

        return [
            'title' => self::title($dungeon, $run['wing']),
            'dungeon' => $dungeon,
            'who' => $who,
            'href' => $base,
            'dungeonHref' => '/dungeons/'.$run['instance_id'],
            'at' => $run['at'],
            'level' => $run['level'],
            'figures' => [
                self::figure('Clear time', Format::duration($run['seconds'])),
                self::figure('Bosses', Format::number($run['bosses'])),
                self::figure('Deaths', Format::number($run['deaths'])),
                self::figure('Wipes', $run['wipes'] === null ? '–' : Format::number($run['wipes'])),
            ],
            'strip' => self::strip($answer['strip'], $run['seconds']),
            'splits' => self::splits($answer['splits'], $answer['wipes']),
            'combat' => self::combat($answer['combat']),
            'fights' => $answer['fights'] === [] ? null : FightRows::table($answer['fights'], FightRows::crowdColumns(), FightRows::crowd(...)),
            'route' => self::route($answer['route'], $answer['splits']),
            'floors' => $answer['floors'],
            'deaths' => self::deaths($answer['deaths']),
            'deathsHref' => $base.'#h-deaths',
            'shared' => self::shared($answer['shared'], $answer['loot']),
        ];
    }

    /**
     * @param  array{members: list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable, self: bool, public: bool, economy: bool}>, bosses: list<array{name: string, encounter_id: int|null, seconds: int}>}  $shared
     * @param  array{loot: list<array{member: string, href: string, item_id: int, name: string, quantity: int, copper: int|null}>, moreLoot: int, rolls: list<array{item_id: int, name: string, winner: string, type: string|null, roll: int|null}>, credit: bool}  $loot
     * @return array{others: int, players: list<array<string, mixed>>, bosses: list<array<string, mixed>>, loot: list<array<string, mixed>>, moreLoot: int, rolls: list<array<string, mixed>>, credit: bool}
     */
    private static function shared(array $shared, array $loot): array
    {
        return [
            'others' => count($shared['members']) - 1,
            'players' => array_map(fn (array $member): array => ['cells' => [
                $member['public'] && ! $member['self']
                    ? ['text' => Format::characterName((string) $member['name']), 'href' => '/c/'.rawurlencode((string) $member['name']).'/runs/'.$member['at']->timestamp]
                    : ($member['name'] === null ? 'A player' : Format::characterName((string) $member['name']).($member['self'] ? ' (this page)' : '')),
            ]], $shared['members']),
            'bosses' => array_map(fn (array $boss): array => ['cells' => [
                $boss['encounter_id'] === null ? $boss['name'] : ['text' => $boss['name'], 'href' => '/encounters/'.$boss['encounter_id']],
                $boss['seconds'] < 0 ? 'before entering' : self::clock($boss['seconds']),
            ]], $shared['bosses']),
            'loot' => array_map(fn (array $row): array => ['cells' => [
                ['text' => Format::characterName($row['member']), 'href' => $row['href']],
                ['text' => $row['name'], 'href' => '/items/'.$row['item_id']],
                Format::number($row['quantity']),
                $row['copper'] === null ? '' : Format::moneyText($row['copper']),
            ]], $loot['loot']),
            'moreLoot' => $loot['moreLoot'],
            'rolls' => array_map(fn (array $row): array => ['cells' => [
                ['text' => $row['name'], 'href' => '/items/'.$row['item_id']],
                Format::characterName($row['winner']),
                trim(($row['type'] ?? '').' '.($row['roll'] ?? '')),
            ]], $loot['rolls']),
            'credit' => $loot['credit'],
        ];
    }

    /**
     * @param  array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}  $strip
     * @return array{lines: list<string>, n: string|null, reason: string|null}
     */
    private static function strip(array $strip, float $seconds): array
    {
        if ($strip['faster'] === null || $strip['fewerDeaths'] === null) {
            return ['lines' => [], 'n' => null, 'reason' => $strip['reason']];
        }
        $of = 'of level '.$strip['bracket'].' runs';

        return [
            'lines' => [Format::duration($seconds).' clear, faster than '.$strip['faster'].'% '.$of, 'Fewer deaths than '.$strip['fewerDeaths'].'% '.$of],
            'n' => Format::number($strip['runs']).' '.($strip['runs'] === 1 ? 'run' : 'runs').' compared',
            'reason' => null,
        ];
    }

    /**
     * A kill takes the wipes of its encounter id, else of its name; an encounter wiped and never killed follows the kills.
     *
     * @param  list<array{encounter_id: int|null, name: string, seconds: float, fight: float|null, median: float|null, top: float|null}>  $splits
     * @param  list<array{encounter_id: int, name: string|null, wipes: int, best: float|null}>  $wipes
     * @return list<array<string, mixed>>
     */
    private static function splits(array $splits, array $wipes): array
    {
        $rows = [];
        foreach ($splits as $split) {
            $key = array_find_key($wipes, fn (array $wipe): bool => $wipe['encounter_id'] === $split['encounter_id']) ?? array_find_key($wipes, fn (array $wipe): bool => $wipe['name'] === $split['name']);
            $wiped = null;
            if ($key !== null) {
                $wiped = $wipes[$key];
                unset($wipes[$key]);
            }
            $rows[] = ['cells' => [
                $split['encounter_id'] === null ? $split['name'] : ['text' => $split['name'], 'href' => '/encounters/'.$split['encounter_id']],
                self::clock($split['seconds']),
                $split['fight'] === null ? 'not recorded' : self::clock($split['fight']),
                self::wipes($wiped),
                $split['median'] === null ? 'none yet' : self::clock($split['median']),
                $split['top'] === null ? 'none yet' : self::clock($split['top']),
            ]];
        }
        foreach ($wipes as $wipe) {
            $rows[] = ['cells' => [['text' => $wipe['name'] ?? 'Encounter '.$wipe['encounter_id'], 'href' => '/encounters/'.$wipe['encounter_id']], 'not killed', '', self::wipes($wipe), '', '']];
        }

        return $rows;
    }

    /**
     * @param  array{encounter_id: int, name: string|null, wipes: int, best: float|null}|null  $wipe
     */
    private static function wipes(?array $wipe): string
    {
        if ($wipe === null) {
            return '0';
        }

        $best = $wipe['best'] === null ? null : rtrim(rtrim(Format::number($wipe['best'], 1), '0'), '.');

        return Format::number($wipe['wipes']).($best === null ? '' : ' (best '.$best.'% left)');
    }

    private static function title(string $dungeon, ?string $wing): string
    {
        if ($wing === null || str_contains(mb_strtolower($wing), mb_strtolower($dungeon))) {
            return $wing ?? $dungeon;
        }

        return $dungeon.': '.$wing;
    }

    /**
     * @param  list<array{meter: string, total: int, best: int, fights: int, fight_ms: int}>  $combat
     * @return list<array<string, mixed>>
     */
    private static function combat(array $combat): array
    {
        $labels = [Meter::Damage->value => 'Damage', Meter::Healing->value => 'Healing', Meter::Interrupts->value => 'Interrupts', Meter::Dispels->value => 'Dispels', Meter::Avoidable->value => 'Avoidable damage taken'];
        $rated = [Meter::Damage->value, Meter::Healing->value];

        return array_map(fn (array $row): array => ['cells' => [
            $labels[$row['meter']] ?? $row['meter'],
            Format::number($row['total']),
            in_array($row['meter'], $rated, true) && $row['fight_ms'] > 0 ? Format::number($row['total'] / ($row['fight_ms'] / 1000)) : '',
            Format::number($row['best']),
        ]], $combat);
    }

    /**
     * The subzones in the order entered, then the bosses killed in the order killed with their time from entering.
     *
     * @param  list<string>  $route
     * @param  list<array{encounter_id: int|null, name: string, seconds: float, fight: float|null, median: float|null, top: float|null}>  $splits
     * @return list<array<string, mixed>>
     */
    private static function route(array $route, array $splits): array
    {
        if ($route === []) {
            return [];
        }
        $steps = array_map(fn (string $zone): array => ['cells' => ['Entered', $zone, '']], $route);
        foreach ($splits as $split) {
            $steps[] = ['cells' => ['Killed', $split['name'], self::clock($split['seconds'])]];
        }

        return $steps;
    }

    /**
     * @param  list<array{seconds: float, killer: string|null, before: string|null}>  $deaths
     * @return list<array<string, mixed>>
     */
    private static function deaths(array $deaths): array
    {
        return array_map(fn (array $death): array => ['cells' => [
            self::clock($death['seconds']),
            $death['killer'] ?? 'not recorded',
            $death['before'] === null ? 'after the last boss' : 'before '.$death['before'],
        ]], $deaths);
    }

    /** Seconds as "4:07" or "1:02:09". */
    public static function clock(float $seconds): string
    {
        $whole = (int) round($seconds);

        return $whole >= 3600 ? sprintf('%d:%02d:%02d', intdiv($whole, 3600), intdiv($whole % 3600, 60), $whole % 60) : sprintf('%d:%02d', intdiv($whole, 60), $whole % 60);
    }

    /** @return array{label: string, value: string, unit: null, count: null} */
    private static function figure(string $label, string $value): array
    {
        return ['label' => $label, 'value' => $value, 'unit' => null, 'count' => null];
    }
}
