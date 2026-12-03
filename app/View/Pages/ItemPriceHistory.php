<?php

namespace App\View\Pages;

use App\Models\Market;
use App\Models\MarketSource;
use App\View\Charts;
use App\View\Dates;
use App\View\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** The price history module of the item page: one chart and one table of recent days for each market. */
final class ItemPriceHistory
{
    /** How many of the latest days the table of a market lists. */
    private const int TABLE_DAYS = 14;

    /** Units sold a day from which the table drops the tenth. */
    private const int WHOLE_SALES = 100;

    private const int COPPER_PER_SILVER = 100;

    private const int COPPER_PER_GOLD = 10000;

    /**
     * @param  list<array{ruleset: string, realm: string|null, days: list<array{day: string, price: int, browse: bool}>}>  $markets  the answer of ItemPrices
     * @return list<array{id: string, name: string, spec: array<string, mixed>|null, rows: list<array<string, mixed>>}>
     */
    public static function markets(array $markets): array
    {
        $out = [];
        foreach ($markets as $i => $market) {
            $out[] = [
                'id' => 'price-'.$i,
                'name' => $market['realm'] === null ? $market['ruleset'] : $market['ruleset'].', '.$market['realm'],
                'spec' => self::chart($market['days']),
                'rows' => array_map(fn (array $day): array => ['cells' => [
                    ['date' => Dates::day($day['day'])],
                    Format::money($day['price']),
                    $day['browse'] ? 'Browse row' : 'Search',
                ]], array_reverse(array_slice($market['days'], -self::TABLE_DAYS))),
            ];
        }

        return $out;
    }

    /**
     * One table row for each auction house the item was priced on, with the scan time beside the figures as AHledger's
     * terms ask. The name of an AHledger row links to AHledger's page of the item on that market; a Blizzard row has no link.
     *
     * @param  list<array{market: string, label: string, source: string, scanned_at: string, median: int, min_buyout: int, quantity: int, sold_per_day: float|null}>  $prices  the answer of ItemMarketPrices
     * @return list<array{cells: list<mixed>}>
     */
    public static function marketRows(array $prices, int $itemId, string $itemName): array
    {
        return array_map(fn (array $p): array => ['cells' => [
            $p['source'] === MarketSource::Ahledger->value ? ['text' => $p['label'], 'href' => Market::itemPage($itemId, $itemName, $p['market'])] : $p['label'],
            Format::money($p['median']),
            Format::money($p['min_buyout']),
            Format::number($p['quantity']),
            $p['sold_per_day'] === null ? '–' : Format::number($p['sold_per_day'], $p['sold_per_day'] < self::WHOLE_SALES ? 1 : 0),
            ['date' => Dates::moment($p['scanned_at'])],
        ]], $prices);
    }

    /**
     * The note under the table of auction houses: where each source's rows come from, naming only the sources the rows
     * use. AHledger's name links to its page of the item, as its terms ask.
     *
     * @param  list<array{source: string}>  $prices  the answer of ItemMarketPrices
     */
    public static function marketNote(array $prices, int $itemId, string $itemName): HtmlString
    {
        $sources = array_column($prices, 'source');
        $parts = [];
        if (in_array(MarketSource::Ahledger->value, $sources, true)) {
            $parts[] = 'AHledger rows come from the auction house scans players upload with <a href="'.e(Market::itemPage($itemId, $itemName)).'" rel="noopener">'.e(Market::CREDIT).'</a>\'s addon.';
        }
        if (in_array(MarketSource::Battlenet->value, $sources, true)) {
            $parts[] = e(Market::CREDIT_BLIZZARD).' rows are read from '.e(Market::CREDIT_BLIZZARD).'\'s own auction houses.';
        }
        $parts[] = 'Each ruleset has one house for each faction.';

        return new HtmlString(implode(' ', $parts));
    }

    /**
     * A line over the days that have a price, spaced by calendar day so a gap in uploads shows as a gap.
     *
     * @param  list<array{day: string, price: int, browse: bool}>  $days
     * @return array<string, mixed>|null
     */
    private static function chart(array $days): ?array
    {
        if (count($days) < 2) {
            return null;
        }
        $first = Carbon::parse($days[0]['day']);
        $top = max(array_column($days, 'price'));
        [$divisor, $suffix] = match (true) {
            $top >= self::COPPER_PER_GOLD => [self::COPPER_PER_GOLD, 'g'],
            $top >= self::COPPER_PER_SILVER => [self::COPPER_PER_SILVER, 's'],
            default => [1, 'c'],
        };
        $points = $say = [];
        foreach ($days as $day) {
            $at = Carbon::parse($day['day']);
            $points[] = [(int) $first->diffInDays($at), $day['price'] / $divisor];
            $say[] = Format::line(Dates::text($day['day']), ': '.Format::moneyText($day['price']).($day['browse'] ? ' (browse row)' : ''));
        }
        $last = count($points) - 1;
        $span = max(1, $points[$last][0]);
        $axis = Axis::nice(max(array_column($points, 1)));
        $ticks = array_map(fn (int $x): array => [$x, Dates::text($first->copy()->addDays($x)->toDateString())], Axis::spread(0, $span, 4));

        return Charts::line(
            ['w' => 1100, 'h' => 240, 'x0' => 0, 'x1' => $span, 'y1' => $axis['max'], 'yt' => Charts::ticks($axis['ticks'], $suffix), 'xt' => $ticks],
            [['cls' => 'g', 'pts' => $points, 'mark' => $last]],
            $say,
            $last,
        );
    }
}
