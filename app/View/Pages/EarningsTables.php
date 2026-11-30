<?php

namespace App\View\Pages;

use App\Support\EarningsAnswer;
use App\Support\EarningsQuery;
use App\Support\EarningsSort;
use App\Support\ItemValueSource;
use App\Support\Profession;
use App\Support\SortDirection;
use App\View\Format;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The places, the items table and the item detail of the earnings page, with the addresses of their sorts and pages. */
final class EarningsTables
{
    private const string NONE = '–';

    public function __construct(
        private readonly EarningsAnswer $answer,
        private readonly EarningsQuery $query,
        private readonly EarningsLinks $links,
        private readonly bool $crafting,
    ) {}

    /**
     * The ranked places of a gathering tab with the numbered marks of the same places for the map; null on any other tab.
     *
     * @return array<string, mixed>|null
     */
    public function places(): ?array
    {
        $places = $this->answer->places;
        if ($places === null || $places['rows'] === []) {
            return null;
        }
        $top = max(1.0, ...array_map(fn (array $row): float => $this->placeShare($row), $places['rows']));
        $rows = array_map(fn (array $row): array => [
            'rank' => $row['rank'], 'name' => $row['name'] ?? 'Map '.$row['map'], 'coords' => $row['cx'].', '.$row['cy'],
            'rate' => $row['rate'] === null ? null : Format::balance((int) round($row['rate'])), 'worth' => Format::balance($row['worth']),
            'hours' => Format::duration($row['seconds']), 'nodes' => Format::count($row['nodes'], 'node'),
            'share' => $this->placeShare($row) / $top * 100, 'href' => '/map?'.http_build_query(['scope' => 'mine', 'zone' => $row['map']]),
        ], $places['rows']);
        $marks = [];
        foreach ($places['rows'] as $row) {
            if ($row['u'] !== null && $row['v'] !== null) {
                $marks[] = ['kind' => 'place', 'label' => (string) $row['rank'], 'u' => $row['u'], 'v' => $row['v']];
            }
        }

        return [
            'rows' => $rows, 'heading' => $this->placesHeading(), 'map' => MapSpec::marked($marks),
            'sorts' => array_map(fn (EarningsSort $sort): array => ['label' => $sort->label(), 'href' => $this->links->placeSort($sort), 'on' => $sort === $this->query->placeSort], EarningsSort::places()),
            'pager' => $this->pager($places['page'], EarningsQuery::PLACES_PER_PAGE, $places['total'], count($rows), fn (int $page): string => $this->links->placePage($page)),
            'label' => count($rows) === 1 ? 'The place on the world map' : 'The '.count($rows).' places on the world map, numbered as in the list',
        ];
    }

    private function placesHeading(): string
    {
        return match ($this->query->placeSort) {
            EarningsSort::Worth => 'Places by worth',
            EarningsSort::Hours => 'Places by time spent',
            default => 'Places by gold per hour',
        };
    }

    /** @param  array<string, mixed>  $row */
    private function placeShare(array $row): float
    {
        return match ($this->query->placeSort) {
            EarningsSort::Worth => (float) $row['worth'],
            EarningsSort::Hours => (float) $row['seconds'],
            default => (float) ($row['rate'] ?? 0),
        };
    }

    /** @return array<string, mixed> */
    public function items(): array
    {
        $items = $this->answer->items;
        $sort = $this->query->itemSort($this->crafting);
        $first = ($items['page'] - 1) * EarningsQuery::ITEMS_PER_PAGE;
        $labels = $this->professionLabels();
        $rows = [];
        foreach ($items['rows'] as $i => $row) {
            $rows[] = [
                'rank' => $first + $i + 1, 'name' => $row['name'] ?? 'Item '.$row['item_id'], 'href' => $this->links->item($row['item_id']).'#h-item',
                'vendor' => $row['from'] === 'vendor', 'profession' => $labels[$row['prof']] ?? $row['prof'], 'selected' => $row['item_id'] === $this->query->item,
                'quantity' => Format::number($row['quantity']), 'each' => $this->money($row['each']), 'worth' => $this->money($row['worth']),
                'cost' => $this->money($row['cost']), 'profit' => $this->money($row['profit']),
            ];
        }

        return [
            'rows' => $rows, 'search' => $this->query->search, 'kept' => $this->links->kept(), 'crafting' => $this->crafting,
            'all' => $this->query->profession() === null,
            'columns' => array_map(fn (EarningsSort $column): array => $this->column($column, $sort), EarningsSort::items($this->crafting)),
            'pager' => $this->pager($items['page'], EarningsQuery::ITEMS_PER_PAGE, $items['total'], count($rows), fn (int $page): string => $this->links->itemPage($page)),
            'searchNone' => $items['total'] === 0 && $this->query->search !== '',
        ];
    }

    /** @return array{label: string, sort: string, href: string, on: bool, arrow: string, numeric: bool} */
    private function column(EarningsSort $column, EarningsSort $current): array
    {
        $on = $column === $current;
        $dir = $on ? $this->query->dir->flip() : ($column === EarningsSort::Item ? SortDirection::Asc : SortDirection::Desc);

        return [
            'label' => $column->label(), 'sort' => $column->value, 'href' => $this->links->itemSort($column, $dir), 'on' => $on,
            'arrow' => $on ? ($this->query->dir === SortDirection::Desc ? ' ↓' : ' ↑') : '', 'numeric' => $column !== EarningsSort::Item,
        ];
    }

    /** @return array<int|string, string> */
    private function professionLabels(): array
    {
        $labels = [];
        foreach (Profession::withPages() as $profession) {
            $kind = $profession->gatherKind();
            $labels[$kind === null ? (string) $profession->skillLine() : $kind->value] = $profession->value;
        }

        return $labels;
    }

    /**
     * The chosen item: its summary, where it comes from, who got it, its reagents and its market price; null when none is chosen.
     *
     * @return array<string, mixed>|null
     */
    public function detail(): ?array
    {
        $detail = $this->answer->detail;
        if ($detail === null) {
            return null;
        }
        $crafted = (bool) $detail['crafting'];
        $price = EarningsCharts::price($detail['days']);
        $top = max(1.0, ...array_map(fn (array $place): float => (float) ($place['rate'] ?? $place['worth']), $detail['places']) ?: [1.0]);
        $biggest = max(1, ...array_map(fn (array $row): int => (int) $row['worth'], $detail['characters']) ?: [1]);

        return [
            'name' => (string) ($detail['name'] ?? 'Item '.$detail['item_id']), 'close' => $this->links->item(null), 'crafted' => $crafted,
            'pair' => $this->pair($detail, $crafted),
            'places' => array_map(fn (array $place): array => [
                'label' => ($place['name'] ?? 'Map '.$place['map']).' '.$place['cx'].', '.$place['cy'], 'href' => '/map?'.http_build_query(['scope' => 'mine', 'zone' => $place['map']]),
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
            'price' => $price === null ? null : ['spec' => $price['spec'], 'low' => Format::moneyText($price['low']), 'high' => Format::moneyText($price['high'])],
        ];
    }

    /**
     * The "Sold and held" block: a row for each count above 0, or the sentence that says what is missing; null when there is
     * neither.
     *
     * @param  array{needs: list<string>, pending: bool, auction: array{units: int, copper: int}, vendor: array{units: int, copper: int}, held: array{units: int, copper: int}}  $sold
     * @return array{rows: list<array{label: string, value: Htmlable, share: null}>, needs: string|null, pending: bool, account: string}|null
     */
    private function sold(array $sold): ?array
    {
        $rows = [];
        foreach (['auction' => 'Sold at auction', 'vendor' => 'Sold to vendors', 'held' => 'Held'] as $key => $label) {
            if ($sold[$key]['units'] > 0) {
                $rows[] = ['label' => $label, 'value' => self::html('%s · %s', Format::number($sold[$key]['units']), Format::balance($sold[$key]['copper'])), 'share' => null];
            }
        }
        if ($rows === [] && $sold['needs'] === [] && ! $sold['pending']) {
            return null;
        }

        return ['rows' => $rows, 'needs' => $sold['needs'] === [] ? null : implode(' and ', array_map(fn (string $label): string => '“'.$label.'”', $sold['needs'])), 'pending' => $sold['pending'], 'account' => '/account'];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return list<array{label: string, value: Htmlable|string, small: Htmlable|string|null}>
     */
    private function pair(array $detail, bool $crafted): array
    {
        if ($crafted) {
            $small = $detail['cost'] === null ? null : self::html('%s worth, %s cost', Format::balance($detail['worth']), Format::balance($detail['cost']));

            return [
                ['label' => 'Crafted', 'value' => Format::number($detail['quantity']), 'small' => null],
                ['label' => 'Profit', 'value' => $this->money($detail['profit']), 'small' => $small],
            ];
        }
        $each = $detail['each'] === null ? null : self::html('%s each, %s', Format::balance($detail['each']), (string) $detail['from']);

        return [
            ['label' => 'Quantity', 'value' => Format::number($detail['quantity']), 'small' => null],
            ['label' => 'Worth', 'value' => $this->money($detail['worth']), 'small' => $each],
        ];
    }

    private function money(?int $copper): Htmlable|string
    {
        return $copper === null ? self::NONE : Format::balance($copper);
    }

    /**
     * The "1 to 10 of 23" line and the addresses of the pages beside it.
     *
     * @param  callable(int): string  $href
     * @return array{line: string, previous: string|null, next: string|null}
     */
    private function pager(int $page, int $per, int $total, int $shown, callable $href): array
    {
        $first = ($page - 1) * $per;

        return [
            'line' => $shown === 0 ? 'None' : ($first + 1).' to '.($first + $shown).' of '.Format::number($total),
            'previous' => $page > 1 ? $href($page - 1) : null,
            'next' => $first + $shown < $total ? $href($page + 1) : null,
        ];
    }

    private static function html(string $format, HtmlString|string ...$parts): HtmlString
    {
        return new HtmlString(sprintf(e($format), ...array_map(fn (HtmlString|string $part): string => e($part), $parts)));
    }
}
