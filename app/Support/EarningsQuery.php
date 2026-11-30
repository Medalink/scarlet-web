<?php

namespace App\Support;

/** What one visit to the earnings page asked for, every field already checked and defaulted by ProfessionEarningsRequest. */
final readonly class EarningsQuery
{
    public const string ALL = 'all';

    public const int PLACES_PER_PAGE = 10;

    public const int ITEMS_PER_PAGE = 25;

    public function __construct(
        public string $tab,
        public ?string $character,
        public EarningsPeriod $period,
        public EarningsSort $placeSort,
        public int $page,
        public string $search,
        public ?EarningsSort $by,
        public SortDirection $dir,
        public int $itemPage,
        public ?int $item,
        public PriceBasis $prices,
    ) {}

    /** The tab's profession, null on the All tab or for a slug no profession has. */
    public function profession(): ?Profession
    {
        return $this->tab === self::ALL ? null : Profession::fromSlug($this->tab);
    }

    /** The sort of the items table: the asked one when this tab has it, else worth, or profit on a crafting tab. */
    public function itemSort(bool $crafting): EarningsSort
    {
        return $this->by !== null && in_array($this->by, EarningsSort::items($crafting), true) ? $this->by : ($crafting ? EarningsSort::Profit : EarningsSort::Worth);
    }
}
