<?php

namespace App\View\Pages;

use App\Support\EarningsAnswer;
use App\Support\ItemValueSource;
use App\Support\PriceBasis;
use App\View\Dates;
use App\View\Format;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The detail of the chosen item of the earnings page: its figures at both price bases, where it comes from, who got it and its market price. */
final class EarningsDetail
{
    private const string NONE = '–';

    public function __construct(
        private readonly EarningsAnswer $answer,
        private readonly EarningsLinks $links,
    ) {}

    /**
     * The chosen item: its summary, where it comes from, who got it, its reagents and its market price; null when none is chosen.
     *
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        $detail = $this->answer->detail;
        if ($detail === null) {
            return null;
        }
        $crafted = (bool) $detail['crafting'];
        $top = max(1.0, ...array_map(fn (array $place): float => (float) ($place['rate'] ?? $place['worth']), $detail['places']) ?: [1.0]);
        $biggest = max(1, ...array_map(fn (array $row): int => (int) $row['worth'], $detail['characters']) ?: [1]);

        return [
            'name' => (string) ($detail['name'] ?? 'Item '.$detail['item_id']), 'close' => $this->links->item(null),
            'pair' => $this->pair($detail, $crafted),
            'places' => array_map(fn (array $place): array => [
                'label' => ($place['name'] ?? 'Map '.$place['map']).' '.$place['cx'].', '.$place['cy'], 'href' => $this->links->map($place['map']),
                'value' => $place['rate'] === null ? ($place['worth'] > 0 ? Format::balance($place['worth']) : self::NONE) : self::html('%s an hour', Format::balance((int) round($place['rate']))),
                'share' => (float) ($place['rate'] ?? $place['worth']) / $top * 100,
            ], $detail['places']),
            'characters' => array_map(fn (array $row): array => [
                'label' => $row['name'], 'href' => $this->links->character($row['name']), 'share' => max(0, (int) $row['worth']) / $biggest * 100,
                'value' => self::html('%s · %s', Format::number($row['quantity']), $row['worth'] === null ? self::NONE : Format::balance($row['worth'])),
            ], $detail['characters']),
            'reagents' => array_map(fn (array $row): array => [
                'name' => (string) ($row['name'] ?? 'Item '.$row['item_id']), 'quantity' => Format::number($row['quantity']),
                'vendor' => $row['from'] === ItemValueSource::Vendor->value, 'each' => $this->money($row['each']), 'cost' => $this->money($row['cost']),
            ], $detail['reagents']),
            'sold' => $this->sold($detail['sold']),
            'price' => $this->price($detail, $crafted),
        ];
    }

    /**
     * The 30 day price chart with the days of the item's hauls, the average price at the time and today's value, and the key
     * that names them.
     *
     * @param  array<string, mixed>  $detail
     * @return array{spec: array<string, mixed>, low: string, high: string, hauled: string|null, average: HtmlString|null, now: HtmlString|null, earlier: string|null, scanned: string|null}|null
     */
    private function price(array $detail, bool $crafted): ?array
    {
        $then = $this->answer->prices === PriceBasis::Then ? $detail['each'] : $detail['other_each'];
        $now = $this->answer->prices === PriceBasis::Now ? $detail['each'] : $detail['other_each'];
        $chart = EarningsCharts::price($detail['days'], $detail['hauls'], $then, $now);
        if ($chart === null) {
            return null;
        }
        $verb = match (true) {
            $crafted => 'crafted',
            (bool) $detail['mixed'] => 'gathered or crafted',
            default => 'gathered',
        };
        $earlier = (int) $detail['earlier'];

        return [
            'spec' => $chart['spec'], 'low' => Format::moneyText($chart['low']), 'high' => Format::moneyText($chart['high']),
            'hauled' => $chart['hauled'] ? "Days you {$verb} it" : null,
            'average' => $then === null ? null : Format::balance($then), 'now' => $now === null ? null : Format::balance($now),
            'earlier' => $earlier > 0 && $this->answer->recordStart !== null ? Format::number($earlier).' from before '.Dates::text($this->answer->recordStart).' use the first price on record.' : null,
            'scanned' => $detail['scanned_at'],
        ];
    }

    /**
     * The "Sold and held" block: a row for each count above 0, or the sentence that says what is missing; null when there is
     * neither. Sold money is real coin and never changes; the held units are valued at the chosen basis.
     *
     * @param  array{needs: list<string>, pending: bool, auction: array{units: int, copper: int}, vendor: array{units: int, copper: int}, held: array{units: int, copper: int, other: int}}  $sold
     * @return array{rows: list<array{label: string, value: Htmlable, share: null}>, needs: string|null, turn: string, pending: bool, account: string}|null
     */
    private function sold(array $sold): ?array
    {
        $rows = [];
        foreach (['auction' => 'Sold at auction', 'vendor' => 'Sold to vendors', 'held' => 'Held'] as $key => $label) {
            if ($sold[$key]['units'] > 0) {
                $marks = $key === 'held' ? PriceMarks::after($sold['held']['copper'], $sold['held']['other'], $this->answer->prices) : new HtmlString('');
                $rows[] = ['label' => $label, 'value' => self::html('%s · %s%s', Format::number($sold[$key]['units']), Format::balance($sold[$key]['copper']), $marks), 'share' => null];
            }
        }
        if ($rows === [] && $sold['needs'] === [] && ! $sold['pending']) {
            return null;
        }

        return [
            'rows' => $rows, 'needs' => $sold['needs'] === [] ? null : implode(' and ', array_map(fn (string $label): string => '“'.$label.'”', $sold['needs'])),
            'turn' => count($sold['needs']) > 1 ? 'Turn them on' : 'Turn it on', 'pending' => $sold['pending'], 'account' => '/account',
        ];
    }

    /**
     * The figures of the item as pairs, at the time first and the basis not chosen muted: a gathered item has its quantity, each,
     * price change and worth; a crafted one worth, cost and profit; an item that is both adds cost and profit.
     *
     * @param  array<string, mixed>  $detail
     * @return list<array{label: string, value: Htmlable|string, off: bool}>
     */
    private function pair(array $detail, bool $crafted): array
    {
        $basis = $this->answer->prices;
        if ($crafted) {
            return $this->both([['Worth', 'worth'], ['Cost', 'cost'], ['Profit', 'profit']], $detail, $basis);
        }
        $each = $this->both([['Each', 'each']], $detail, $basis);
        $worth = $this->both([['Worth', 'worth']], $detail, $basis);
        $cells = [
            ['label' => 'Quantity', 'value' => Format::number($detail['quantity']), 'off' => false],
            ...$each,
            ['label' => 'Price change', 'value' => PriceMarks::change($detail['worth'], $detail['other_worth'], $basis), 'off' => false],
            ...$worth,
        ];
        if (! $detail['mixed']) {
            return $cells;
        }

        return [...$cells, ...$this->both([['Cost', 'cost'], ['Profit', 'profit']], $detail, $basis)];
    }

    /**
     * One cell for each figure at the time, then one for each at current prices; the basis not chosen is muted.
     *
     * @param  list<array{0: string, 1: string}>  $keys  the label and the key of each figure
     * @param  array<string, mixed>  $detail
     * @return list<array{label: string, value: Htmlable|string, off: bool}>
     */
    private function both(array $keys, array $detail, PriceBasis $basis): array
    {
        $cells = [];
        foreach ([PriceBasis::Then, PriceBasis::Now] as $shown) {
            $other = $shown !== $basis;
            foreach ($keys as [$label, $key]) {
                $cells[] = ['label' => $label.', '.($shown === PriceBasis::Then ? 'at the time' : 'current'), 'value' => $this->money($detail[$other ? 'other_'.$key : $key]), 'off' => $other];
            }
        }

        return $cells;
    }

    private function money(?int $copper): Htmlable|string
    {
        return $copper === null ? self::NONE : Format::balance($copper);
    }

    private static function html(string $format, HtmlString|string ...$parts): HtmlString
    {
        return new HtmlString(sprintf(e($format), ...array_map(fn (HtmlString|string $part): string => e($part), $parts)));
    }
}
