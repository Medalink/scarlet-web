<?php

namespace App\Support;

/**
 * What the world map asked for when it ranks the viewer's gathering places beside the map (docs/DESIGN.md, Best places),
 * every field already checked and defaulted by MapRequest. `tab` is `EarningsQuery::ALL` or a gathering profession's slug.
 */
final readonly class MapPlacesQuery
{
    public function __construct(
        public string $tab,
        public EarningsPeriod $period,
        public ?string $character,
        public EarningsSort $sort,
        public int $page,
        public ?int $zone,
        public PriceBasis $prices,
    ) {}

    /** The tab with a slug that is no gathering profession's read as All. */
    public static function tabOf(string $slug): string
    {
        return Profession::fromSlug($slug)?->gatherKind() === null ? EarningsQuery::ALL : $slug;
    }

    /** The gathering kind of the tab, null for every kind. */
    public function kind(): ?GatherKind
    {
        return Profession::fromSlug($this->tab)?->gatherKind();
    }

    /** What the tab is called in the sentence that says what is open. */
    public function tabLabel(): string
    {
        $profession = Profession::fromSlug($this->tab);

        return $profession === null ? 'Gathering' : $profession->value;
    }
}
