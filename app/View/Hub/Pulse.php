<?php

namespace App\View\Hub;

use App\Actions\Public\WorldPulse;
use App\View\Format;
use Illuminate\Support\Carbon;

/** The "Azeroth today" tiles of / from the answer of App\Actions\Public\WorldPulse: one list of six per window. */
final class Pulse
{
    private const array WINDOWS = [WorldPulse::DAY => '24 hours', WorldPulse::WEEK => '7 days'];

    /**
     * @param  array<string, array<string, array<string, mixed>|null>>  $pulse
     * @return list<array{key: string, label: string, facts: list<array<string, mixed>>}>
     */
    public static function data(array $pulse): array
    {
        $windows = [];
        foreach (self::WINDOWS as $key => $label) {
            $facts = $pulse[$key];
            $windows[] = ['key' => $key, 'label' => $label, 'facts' => [
                self::busiest($facts['busiest']),
                self::deadliest($facts['deadliest']),
                self::dungeon($facts['dungeon']),
                self::mover($facts['mover']),
                self::item($facts['item']),
                self::hardcore($facts['hardcore']),
            ]];
        }

        return $windows;
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function busiest(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Busiest zone', 'No zone has enough play time yet.');
        }

        return self::tile('Busiest zone', $fact['name'], '/zones/'.$fact['id'], Format::number(round($fact['seconds'] / 3600)).' hours played');
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function deadliest(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Deadliest zone', 'No zone has enough deaths yet.');
        }

        return self::tile('Deadliest zone', $fact['name'], '/zones/'.$fact['id'], Format::count($fact['deaths'], 'death'));
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function dungeon(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Most-run dungeon', 'No dungeon has enough runs yet.');
        }

        return self::tile('Most-run dungeon', $fact['name'], '/dungeons/'.$fact['instance'], Format::count($fact['runs'], 'run'));
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function mover(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Biggest price mover', 'No auction prices moved yet.');
        }
        $sign = $fact['change'] > 0 ? '+' : '−';
        $tile = self::tile('Biggest price mover', $fact['name'], '/items/'.$fact['item'], Format::moneyText($fact['was']).' → '.Format::moneyText($fact['now']).' · '.$sign.Format::percent(abs($fact['change'])));
        $tile['note'] = $fact['label'];
        $tile['time'] = self::time($fact['scanned_at'], 'scanned ');
        $tile['credit'] = ['name' => $fact['credit'], 'href' => $fact['href']];

        return $tile;
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function item(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Newest custom item', 'No new custom item yet.');
        }

        return self::tile('Newest custom item', $fact['name'], '/items/'.$fact['id'], 'first looted '.Carbon::parse($fact['first'])->format('j M'));
    }

    /**
     * @param  array<string, mixed>|null  $fact
     * @return array<string, mixed>
     */
    private static function hardcore(?array $fact): array
    {
        if ($fact === null) {
            return self::empty('Latest hardcore death', 'No hardcore death yet.');
        }
        $who = $fact['level'] === null ? 'A character' : 'A level '.$fact['level'].' character';
        $tile = self::tile('Latest hardcore death', $who.' died', '/hardcore-deaths', Format::count($fact['deaths'], 'hardcore death').' in all');
        $tile['time'] = self::time($fact['at'], '');

        return $tile;
    }

    /** @return array{iso: string, text: string} */
    private static function time(string $iso, string $prefix): array
    {
        return ['iso' => $iso, 'text' => $prefix.Carbon::parse($iso)->diffForHumans()];
    }

    /** @return array<string, mixed> */
    private static function tile(string $label, string $name, string $href, string $sub): array
    {
        return ['label' => $label, 'empty' => null, 'name' => $name, 'href' => $href, 'sub' => $sub, 'note' => null, 'time' => null, 'credit' => null];
    }

    /** @return array<string, mixed> */
    private static function empty(string $label, string $text): array
    {
        return ['label' => $label, 'empty' => $text, 'name' => null, 'href' => null, 'sub' => null, 'note' => null, 'time' => null, 'credit' => null];
    }
}
