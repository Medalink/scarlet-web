<?php

namespace App\View\Pages;

use App\Support\EarningsAnswer;
use App\Support\EarningsPeriod;
use App\Support\EarningsQuery;
use App\Support\Profession;
use App\View\Format;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The data of docs/comps/professions.html from the answer of App\Actions\Earnings\ProfessionEarnings. */
final class EarningsPage
{
    private const string WHOLE_ACCOUNT = 'Whole account';

    private const string NONE = '–';

    /** @return array<string, mixed> */
    public static function data(EarningsAnswer $answer, EarningsQuery $query): array
    {
        $links = new EarningsLinks($query);
        $profession = $query->profession();
        $crafting = $profession !== null && $profession->gatherKind() === null;
        $none = $answer->empty || ($profession !== null && ! in_array($query->tab, array_column($answer->professions, 'slug'), true));
        $tables = new EarningsTables($answer, $query, $links, $crafting);

        return [
            'sub' => self::sub($answer, $query, $none),
            'none' => $none,
            'missing' => $profession?->value,
            'whose' => $answer->character,
            'period' => $query->period,
            'characters' => self::characterPick($answer, $links),
            'periods' => self::periods($query->period, $links),
            'scannedAt' => $answer->scannedAt,
            'allTime' => $links->period(EarningsPeriod::All->value),
            'tabs' => self::tabs($answer, $query, $links),
            'figures' => self::figures($answer, $profession),
            'uncosted' => self::uncosted($answer->noRecipe, $answer->unpriced),
            'calls' => self::calls($answer, $crafting),
            'ranks' => self::ranks($answer, $links),
            'days' => EarningsCharts::days($answer->days, $answer->weekly),
            'daysTitle' => self::daysTitle($profession, $crafting, $answer->weekly),
            'crafting' => $crafting,
            'places' => $tables->places(),
            'items' => $tables->items(),
            'detail' => $tables->detail(),
            'title' => self::title($crafting, $profession),
        ];
    }

    private static function title(bool $crafting, ?Profession $profession): string
    {
        return match (true) {
            $profession === null => 'Everything gathered or crafted',
            $crafting => 'Everything crafted',
            default => 'Everything gathered',
        };
    }

    private static function daysTitle(?Profession $profession, bool $crafting, bool $weekly): string
    {
        $what = match (true) {
            $profession === null => 'Total',
            $crafting => 'Profit',
            default => 'Worth',
        };

        return $what.' by '.($weekly ? 'week' : 'day');
    }

    private static function sub(EarningsAnswer $answer, EarningsQuery $query, bool $none): string
    {
        $characters = Format::count($answer->character === null ? count($answer->names) : 1, 'character');
        if ($none) {
            return 'No gathers or crafts on record for '.$characters.($query->period === EarningsPeriod::All ? '' : ' in the last '.$query->period->label()).'.';
        }

        return $characters.', '.Format::count(count($answer->professions), 'profession').'.';
    }

    /** @return array{options: list<array{0: string, 1: string}>, selected: string}|null */
    private static function characterPick(EarningsAnswer $answer, EarningsLinks $links): ?array
    {
        if (count($answer->names) < 2) {
            return null;
        }
        $options = [[self::WHOLE_ACCOUNT, $links->character(null)]];
        foreach ($answer->names as $name) {
            $options[] = [$name, $links->character($name)];
        }

        return ['options' => $options, 'selected' => $answer->character ?? self::WHOLE_ACCOUNT];
    }

    /** @return list<array{label: string, href: string, on: bool}> */
    private static function periods(EarningsPeriod $current, EarningsLinks $links): array
    {
        return array_map(fn (EarningsPeriod $period): array => ['label' => $period->label(), 'href' => $links->period($period->value), 'on' => $period === $current], EarningsPeriod::cases());
    }

    /** @return list<array{label: string, made: Htmlable|null, href: string, current: bool}> */
    private static function tabs(EarningsAnswer $answer, EarningsQuery $query, EarningsLinks $links): array
    {
        $tabs = [['label' => 'All professions', 'made' => null, 'href' => $links->tab(EarningsQuery::ALL), 'current' => $query->tab === EarningsQuery::ALL]];
        foreach ($answer->professions as $row) {
            $tabs[] = ['label' => $row['label'], 'made' => Format::balance($row['made']), 'href' => $links->tab($row['slug']), 'current' => $query->tab === $row['slug']];
        }

        return $tabs;
    }

    /** @return list<array{label: string, value: Htmlable|string}> */
    private static function figures(EarningsAnswer $answer, ?Profession $profession): array
    {
        $f = $answer->figures;
        $money = fn (string $key): HtmlString => Format::balance((int) ($f[$key] ?? 0));
        $number = fn (string $key): string => Format::number((int) ($f[$key] ?? 0));
        $rate = $f['rate'] ?? null;
        $perHour = $rate === null ? self::NONE : Format::balance($rate);
        $hours = Format::duration((float) ($f['seconds'] ?? 0));
        if ($profession === null) {
            return [
                ['label' => 'Earned', 'value' => $money('earned')], ['label' => 'Worth gathered', 'value' => $money('gathered')],
                ['label' => 'Crafting profit', 'value' => $money('profit')], ['label' => 'Gold per hour', 'value' => $perHour],
                ['label' => 'Time gathering', 'value' => $hours], ['label' => 'Professions', 'value' => $number('professions')],
            ];
        }
        if ($profession->gatherKind() !== null) {
            return [
                ['label' => 'Worth gathered', 'value' => $money('gathered')], ['label' => 'Gold per hour', 'value' => $perHour],
                ['label' => 'Time', 'value' => $hours], ['label' => 'Nodes', 'value' => $number('nodes')],
                ['label' => 'Places', 'value' => $number('places')], ['label' => 'Characters', 'value' => $number('characters')],
            ];
        }

        $costed = (int) ($f['costed'] ?? 0) > 0;

        return [
            ['label' => 'Worth crafted', 'value' => $money('worth')], ['label' => 'Reagent cost', 'value' => $costed ? $money('cost') : self::NONE],
            ['label' => 'Profit', 'value' => $costed ? $money('profit') : self::NONE], ['label' => 'Items crafted', 'value' => $number('items')],
            ['label' => 'Recipes', 'value' => $number('recipes')], ['label' => 'Skill gained', 'value' => $number('ups')],
        ];
    }

    /**
     * The sentences that count the crafts left out of cost and profit: the ones with no recipe on record and the ones with an
     * item or a reagent of no value.
     *
     * @return list<string>
     */
    private static function uncosted(int $noRecipe, int $unpriced): array
    {
        return array_values(array_filter([
            self::leftOut($noRecipe, 'no recipe on record'),
            self::leftOut($unpriced, 'an item with no price'),
        ]));
    }

    private static function leftOut(int $crafts, string $reason): ?string
    {
        if ($crafts === 0) {
            return null;
        }

        return $crafts === 1
            ? "1 craft has {$reason} and is left out of profit."
            : Format::number($crafts)." crafts have {$reason} and are left out of profit.";
    }

    /**
     * The highlight cards: best place, best item, best profession (All tab) and best character (more than one), each present only when there is one.
     *
     * @return list<array{label: string, value: string, small: Htmlable}>
     */
    private static function calls(EarningsAnswer $answer, bool $crafting): array
    {
        $calls = [];
        $place = $answer->calls['place'];
        if ($place !== null) {
            $calls[] = ['label' => 'Best place', 'value' => self::place($place), 'small' => self::html('%s an hour, %s', Format::balance((int) round($place['rate'])), Format::duration($place['seconds']))];
        }
        $item = $answer->calls['item'];
        if ($item !== null) {
            $made = $crafting ? Format::balance((int) $item['profit']) : Format::balance((int) $item['worth']);
            $each = $item['each'] === null ? self::NONE : Format::balance($item['each']);
            $calls[] = ['label' => 'Best item', 'value' => (string) ($item['name'] ?? 'Item '.$item['item_id']), 'small' => self::html($crafting ? '%s profit from %s, %s each' : '%s from %s, %s each', $made, Format::number($item['quantity']), $each)];
        }
        $profession = $answer->calls['profession'];
        if ($profession !== null) {
            $small = $profession['crafting']
                ? self::html('%s profit', Format::balance($profession['made']))
                : self::html('%s gathered, %s an hour', Format::balance($profession['made']), $profession['rate'] === null ? self::NONE : Format::balance((int) round($profession['rate'])));
            $calls[] = ['label' => 'Best profession', 'value' => $profession['label'], 'small' => $small];
        }
        $character = $answer->calls['character'];
        if ($character !== null) {
            $calls[] = ['label' => 'Best character', 'value' => $character['name'], 'small' => $character['share'] === null
                ? Format::balance($character['made'])
                : self::html('%s, %s of the '.($crafting ? 'profit' : 'total'), Format::balance($character['made']), Format::percent($character['share']))];
        }

        return $calls;
    }

    /** @param  array<string, mixed>  $place */
    private static function place(array $place): string
    {
        return ($place['name'] ?? 'Map '.$place['map']).' '.$place['cx'].', '.$place['cy'];
    }

    /**
     * The professions ranked by what they made and the characters by worth, as the rows of x-rank.
     *
     * @return array{professions: list<array<string, mixed>>, characters: list<array<string, mixed>>}
     */
    private static function ranks(EarningsAnswer $answer, EarningsLinks $links): array
    {
        $top = max(1, ...array_column($answer->professions, 'made') ?: [1]);
        $professions = array_map(fn (array $row): array => [
            'label' => $row['label'], 'href' => $links->tab($row['slug']),
            'value' => $row['crafting'] ? self::html('%s profit', Format::balance($row['made'])) : self::html('%s · %s an hour', Format::balance($row['made']), $row['rate'] === null ? self::NONE : Format::balance((int) round($row['rate']))),
            'share' => max(0, $row['made']) / $top * 100,
        ], $answer->professions);
        $high = max(1, ...array_column($answer->characters, 'made') ?: [1]);
        $characters = array_map(fn (array $row): array => [
            'label' => $row['name'], 'href' => $links->character($row['name']), 'value' => Format::balance($row['made']), 'share' => max(0, $row['made']) / $high * 100,
        ], $answer->characters);

        return ['professions' => $professions, 'characters' => count($answer->characters) > 1 ? $characters : []];
    }

    private static function html(string $format, HtmlString|string ...$parts): HtmlString
    {
        return new HtmlString(sprintf(e($format), ...array_map(fn (HtmlString|string $part): string => e($part), $parts)));
    }
}
