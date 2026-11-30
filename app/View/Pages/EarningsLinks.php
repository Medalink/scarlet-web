<?php

namespace App\View\Pages;

use App\Support\EarningsQuery;
use App\Support\EarningsSort;
use App\Support\PriceBasis;
use App\Support\SortDirection;

/** The addresses of the earnings page: the page's own query with one choice changed, and what the choice makes stale dropped. */
final class EarningsLinks
{
    public const string PATH = '/professions';

    private const array DEFAULTS = ['tab' => EarningsQuery::ALL, 'days' => '30', 'sort' => 'rate', 'dir' => 'desc', 'page' => '1', 'p' => '1', 'prices' => 'now'];

    /** @var array<string, string> */
    private array $state;

    public function __construct(private readonly EarningsQuery $query)
    {
        $this->state = array_filter([
            'tab' => $query->tab,
            'character' => $query->character,
            'days' => $query->period->value,
            'prices' => $query->prices->value,
            'sort' => $query->placeSort->value,
            'page' => (string) $query->page,
            'q' => $query->search,
            'by' => $query->by?->value,
            'dir' => $query->dir->value,
            'p' => (string) $query->itemPage,
            'item' => $query->item === null ? null : (string) $query->item,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    public function tab(string $slug): string
    {
        return $this->to(['tab' => $slug], ['sort', 'page', 'q', 'by', 'dir', 'p', 'item']);
    }

    public function character(?string $name): string
    {
        return $this->to(['character' => $name], ['page', 'p', 'item']);
    }

    public function period(string $days): string
    {
        return $this->to(['days' => $days], ['page', 'p', 'item']);
    }

    public function prices(PriceBasis $basis): string
    {
        return $this->to(['prices' => $basis->value], ['page', 'p']);
    }

    public function placeSort(EarningsSort $sort): string
    {
        return $this->to(['sort' => $sort->value], ['page']);
    }

    public function placePage(int $page): string
    {
        return $this->to(['page' => (string) $page]);
    }

    public function itemSort(EarningsSort $sort, SortDirection $dir): string
    {
        return $this->to(['by' => $sort->value, 'dir' => $dir->value], ['p']);
    }

    public function itemPage(int $page): string
    {
        return $this->to(['p' => (string) $page]);
    }

    public function item(?int $item): string
    {
        return $this->to(['item' => $item === null ? null : (string) $item]);
    }

    /** The map of a place's zone with the tab, period, character, sort and page of this page. */
    public function map(int $zone): string
    {
        return MapPlacesLinks::open($this->query->tab, $this->query->character, $this->query->period, $this->query->placeSort, $this->query->page, $this->query->prices, $zone);
    }

    public function search(): string
    {
        return $this->to([], ['q', 'p', 'item']);
    }

    /**
     * The values of the query a search form sends along with its own box, so a search keeps the tab, the character and the period.
     *
     * @return array<string, string>
     */
    public function kept(): array
    {
        return ['scope' => 'mine', ...array_diff_key($this->state, ['q' => 1, 'p' => 1, 'item' => 1])];
    }

    /**
     * @param  array<string, string|null>  $set
     * @param  list<string>  $drop
     */
    private function to(array $set = [], array $drop = []): string
    {
        $query = array_filter(
            array_merge(array_diff_key($this->state, array_flip($drop)), $set),
            fn (?string $value, string $key): bool => $value !== null && $value !== '' && ($value !== (self::DEFAULTS[$key] ?? null)),
            ARRAY_FILTER_USE_BOTH,
        );

        return self::PATH.'?'.http_build_query(['scope' => 'mine', ...$query]);
    }
}
