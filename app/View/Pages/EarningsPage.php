<?php

namespace App\View\Pages;

use App\Support\EarningsAnswer;
use App\Support\EarningsPeriod;
use App\Support\EarningsQuery;
use App\Support\PriceBasis;
use App\Support\Profession;
use App\View\Dates;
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
            'credit' => self::credit($answer, $profession, $crafting),
            'prices' => PriceSwitch::items($query->prices, fn (PriceBasis $basis): string => $links->prices($basis)),
            'allTime' => $links->period(EarningsPeriod::All->value),
            'tabs' => self::tabs($answer, $query, $links),
            'figures' => self::figures($answer, $profession),
            'uncosted' => self::uncosted($answer->noRecipe, $answer->unpriced),
            'calls' => self::calls($answer, $crafting),
            'ranks' => self::ranks($answer, $links),
            'days' => EarningsCharts::days($answer->days, $answer->weekly),
            'dayKey' => $query->prices === PriceBasis::Now ? ['Current', 'At the time'] : ['At the time', 'Current'],
            'daysTitle' => self::daysTitle($profession, $crafting, $answer->weekly),
            'crafting' => $crafting,
            'places' => $tables->places(),
            'items' => $tables->items(),
            'detail' => (new EarningsDetail($answer, $links))->data(),
            'title' => self::title($crafting, $profession),
        ];
    }

    /** The line under the head: where the prices come from and what worth means at the basis the page shows. */
    private static function credit(EarningsAnswer $answer, ?Profession $profession, bool $crafting): HtmlString
    {
        if ($answer->scannedAt === null) {
            return new HtmlString('No auction prices are on record. Worth is the vendor price.');
        }
        $site = MarketCredit::names()->toHtml();
        if ($answer->prices === PriceBasis::Now) {
            return new HtmlString('Auction prices from '.$site.', scans to '.Dates::moment($answer->scannedAt).'. Worth is the market price, or the vendor price when that is higher.');
        }
        $site = MarketCredit::names(history: true)->toHtml();
        $verb = match (true) {
            $profession === null => 'gathered or crafted',
            $crafting => 'crafted',
            default => 'gathered',
        };
        $start = $answer->recordStart === null ? '' : ' Prices on record start '.e(Dates::text($answer->recordStart)).'. Earlier hauls use the first price on record.';

        return new HtmlString('Auction prices from '.$site.'. Worth is the market price on the day each item was '.$verb.', or the vendor price when that is higher.'.$start);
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

    /** @return list<array{label: string, value: Htmlable|string, note: HtmlString|null}> */
    private static function figures(EarningsAnswer $answer, ?Profession $profession): array
    {
        $f = $answer->figures;
        $basis = $answer->prices;
        $money = fn (string $label, string $key, bool $shown = true): array => [
            'label' => $label, 'value' => $shown ? Format::balance((int) ($f[$key] ?? 0)) : self::NONE,
            'note' => $shown ? PriceMarks::under((int) ($f[$key] ?? 0), (int) ($f['other_'.$key] ?? 0), $basis) : null,
        ];
        $number = fn (string $label, string $key): array => ['label' => $label, 'value' => Format::number((int) ($f[$key] ?? 0)), 'note' => null];
        $rate = $f['rate'] ?? null;
        $perHour = ['label' => 'Gold per hour', 'value' => $rate === null ? self::NONE : Format::balance($rate), 'note' => $rate === null || ($f['other_rate'] ?? null) === null ? null : PriceMarks::under($rate, $f['other_rate'], $basis)];
        $hours = fn (string $label): array => ['label' => $label, 'value' => Format::duration((float) ($f['seconds'] ?? 0)), 'note' => null];
        if ($profession === null) {
            return [
                $money('Earned', 'earned'), $money('Worth gathered', 'gathered'), $money('Crafting profit', 'profit'),
                $perHour, $hours('Time gathering'), $number('Professions', 'professions'),
            ];
        }
        if ($profession->gatherKind() !== null) {
            return [
                $money('Worth gathered', 'gathered'), $perHour, $hours('Time'),
                $number('Nodes', 'nodes'), $number('Places', 'places'), $number('Characters', 'characters'),
            ];
        }
        $costed = (int) ($f['costed'] ?? 0) > 0;

        return [
            $money('Worth crafted', 'worth'), $money('Reagent cost', 'cost', $costed), $money('Profit', 'profit', $costed),
            $number('Items crafted', 'items'), $number('Recipes', 'recipes'), $number('Skill gained', 'ups'),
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
     * @return list<array{label: string, value: string, small: Htmlable, note: HtmlString|null}>
     */
    private static function calls(EarningsAnswer $answer, bool $crafting): array
    {
        $calls = [];
        $basis = $answer->prices;
        $place = $answer->calls['place'];
        if ($place !== null) {
            $calls[] = ['label' => 'Best place', 'value' => self::place($place), 'small' => self::html('%s an hour, %s', Format::balance((int) round($place['rate'])), Format::duration($place['seconds'])), 'note' => self::noted($place['rate'], $place['other_rate'] ?? null, $basis)];
        }
        $item = $answer->calls['item'];
        if ($item !== null) {
            $made = $crafting ? Format::balance((int) $item['profit']) : Format::balance((int) $item['worth']);
            $each = $item['each'] === null ? self::NONE : Format::balance($item['each']);
            $small = self::html($crafting ? '%s profit from %s, %s each' : '%s from %s, %s each', $made, Format::number($item['quantity']), $each);
            $calls[] = ['label' => 'Best item', 'value' => (string) ($item['name'] ?? 'Item '.$item['item_id']), 'small' => $small, 'note' => self::noted($crafting ? $item['profit'] : $item['worth'], $crafting ? $item['other_profit'] : $item['other_worth'], $basis)];
        }
        $profession = $answer->calls['profession'];
        if ($profession !== null) {
            $small = $profession['crafting']
                ? self::html('%s profit', Format::balance($profession['made']))
                : self::html('%s gathered, %s an hour', Format::balance($profession['made']), $profession['rate'] === null ? self::NONE : Format::balance((int) round($profession['rate'])));
            $calls[] = ['label' => 'Best profession', 'value' => $profession['label'], 'small' => $small, 'note' => self::noted($profession['made'], $profession['other_made'], $basis)];
        }
        $character = $answer->calls['character'];
        if ($character !== null) {
            $small = $character['share'] === null
                ? new HtmlString((string) Format::balance($character['made']))
                : self::html('%s, %s of the '.($crafting ? 'profit' : 'total'), Format::balance($character['made']), Format::percent($character['share']));
            $calls[] = ['label' => 'Best character', 'value' => $character['name'], 'small' => $small, 'note' => self::noted($character['made'], $character['other_made'], $basis)];
        }

        return $calls;
    }

    private static function noted(int|float|null $chosen, int|float|null $other, PriceBasis $basis): ?HtmlString
    {
        return $chosen === null || $other === null ? null : PriceMarks::under($chosen, $other, $basis);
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
            'value' => self::chipped($row['crafting'] ? self::html('%s profit', Format::balance($row['made'])) : self::html('%s · %s an hour', Format::balance($row['made']), $row['rate'] === null ? self::NONE : Format::balance((int) round($row['rate']))), $row['made'], $row['other_made'], $answer->prices),
            'share' => max(0, $row['made']) / $top * 100,
        ], $answer->professions);
        $high = max(1, ...array_column($answer->characters, 'made') ?: [1]);
        $characters = array_map(fn (array $row): array => [
            'label' => $row['name'], 'href' => $links->character($row['name']), 'value' => self::chipped(new HtmlString((string) Format::balance($row['made'])), $row['made'], $row['other_made'], $answer->prices), 'share' => max(0, $row['made']) / $high * 100,
        ], $answer->characters);

        return ['professions' => $professions, 'characters' => count($answer->characters) > 1 ? $characters : []];
    }

    /** A ranked row's value with the chip of its move and the other value after it. */
    private static function chipped(HtmlString $value, int $chosen, int $other, PriceBasis $basis): HtmlString
    {
        return new HtmlString($value.PriceMarks::after($chosen, $other, $basis));
    }

    private static function html(string $format, HtmlString|string ...$parts): HtmlString
    {
        return new HtmlString(sprintf(e($format), ...array_map(fn (HtmlString|string $part): string => e($part), $parts)));
    }
}
