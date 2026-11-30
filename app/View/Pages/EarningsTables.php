<?php

namespace App\View\Pages;

use App\Support\EarningsAnswer;
use App\Support\EarningsQuery;
use App\Support\EarningsSort;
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
        $rows = array_map(fn (array $row, array $place): array => [...$row, 'href' => $this->links->map($place['map'])], PlaceList::rows($places['rows'], $this->query->placeSort, $this->answer->prices), $places['rows']);
        $marks = PlaceList::marks($places['rows']);

        return [
            'rows' => $rows, 'heading' => $this->query->placeSort->placeHeading(), 'map' => MapSpec::marked($marks),
            'dots' => $this->query->placeSort === EarningsSort::Hours ? null : $this->query->prices,
            'sorts' => array_map(fn (EarningsSort $sort): array => ['label' => $sort->placeLabel(), 'href' => $this->links->placeSort($sort), 'on' => $sort === $this->query->placeSort], EarningsSort::places()),
            'pager' => Pager::of($places['page'], EarningsQuery::PLACES_PER_PAGE, $places['total'], count($rows), fn (int $page): string => $this->links->placePage($page)),
            'label' => count($rows) === 1 ? 'The place on the world map' : 'The '.count($rows).' places on the world map, numbered as in the list',
        ];
    }

    /** @return array<string, mixed> */
    public function items(): array
    {
        $items = $this->answer->items;
        $sort = $this->query->itemSort($this->crafting);
        $first = ($items['page'] - 1) * EarningsQuery::ITEMS_PER_PAGE;
        $labels = $this->professionLabels();
        $basis = $this->answer->prices;
        $rows = [];
        foreach ($items['rows'] as $i => $row) {
            $rows[] = [
                'rank' => $first + $i + 1, 'name' => $row['name'] ?? 'Item '.$row['item_id'], 'href' => $this->links->item($row['item_id']).'#h-item',
                'vendor' => $row['from'] === 'vendor', 'profession' => $labels[$row['prof']] ?? $row['prof'], 'selected' => $row['item_id'] === $this->query->item,
                'quantity' => Format::number($row['quantity']), 'each' => $this->money($row['each']), 'change' => PriceMarks::change($row['worth'], $row['other_worth'], $basis),
                'worth' => $this->priced($row['worth'], $row['other_worth']), 'cost' => $this->priced($row['cost'], $row['other_cost']),
                'profit' => $this->priced($row['profit'], $row['other_profit']),
            ];
        }

        return [
            'rows' => $rows, 'search' => $this->query->search, 'kept' => $this->links->kept(), 'crafting' => $this->crafting,
            'all' => $this->query->profession() === null,
            'columns' => array_map(fn (EarningsSort $column): array => $this->column($column, $sort), EarningsSort::items($this->crafting)),
            'pager' => Pager::of($items['page'], EarningsQuery::ITEMS_PER_PAGE, $items['total'], count($rows), fn (int $page): string => $this->links->itemPage($page)),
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

    private function money(?int $copper): Htmlable|string
    {
        return $copper === null ? self::NONE : Format::balance($copper);
    }

    /** A figure at the chosen basis with the other one muted after it when the price moved. */
    private function priced(?int $chosen, ?int $other): Htmlable|string
    {
        if ($chosen === null || $other === null) {
            return $this->money($chosen);
        }
        $was = PriceMarks::mutedWas($chosen, $other, $this->answer->prices);

        return new HtmlString(Format::balance($chosen).($was === null ? '' : ' '.$was));
    }
}
