<?php

namespace App\View\Pages;

use App\Models\Character;
use App\View\Format;
use Carbon\CarbonImmutable;

/** The data of /c/{name}/runs/{at} from the answer of App\Actions\Runs\ShowRun. */
final class RunPage
{
    /**
     * @param  array{character: Character, run: array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, name: string|null, level: int|null, seconds: float, bosses: int, deaths: int}, strip: array{bracket: string|null, runs: int, faster: int|null, fewerDeaths: int|null, reason: string|null}, splits: list<array{encounter_id: int|null, name: string, seconds: float, median: float|null, top: float|null}>, floors: list<array{label: string, src: string, width: int, height: int, credit: string|null, pins: list<array{n: int, left: float, top: float, label: string, kills: int}>}>, deaths: list<array{seconds: float, killer: string|null, before: string|null}>}  $answer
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
            'title' => $dungeon,
            'who' => $who,
            'href' => $base,
            'dungeonHref' => '/dungeons/'.$run['instance_id'],
            'at' => $run['at'],
            'level' => $run['level'],
            'figures' => [
                self::figure('Clear time', Format::duration($run['seconds'])),
                self::figure('Bosses', Format::number($run['bosses'])),
                self::figure('Deaths', Format::number($run['deaths'])),
            ],
            'strip' => self::strip($answer['strip'], $run['seconds']),
            'splits' => self::splits($answer['splits']),
            'floors' => $answer['floors'],
            'deaths' => self::deaths($answer['deaths']),
            'deathsHref' => $base.'#h-deaths',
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
     * @param  list<array{encounter_id: int|null, name: string, seconds: float, median: float|null, top: float|null}>  $splits
     * @return list<array<string, mixed>>
     */
    private static function splits(array $splits): array
    {
        return array_map(fn (array $split): array => ['cells' => [
            $split['encounter_id'] === null ? $split['name'] : ['text' => $split['name'], 'href' => '/encounters/'.$split['encounter_id']],
            self::clock($split['seconds']),
            $split['median'] === null ? 'none yet' : self::clock($split['median']),
            $split['top'] === null ? 'none yet' : self::clock($split['top']),
        ]], $splits);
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
