<?php

namespace App\View\Pages;

use App\Support\EarningsPeriod;
use App\Support\EarningsQuery;
use App\Support\EarningsSort;
use App\Support\MapPlacesQuery;
use App\Support\PriceBasis;

/**
 * The addresses of the world map with the viewer's places ranked beside it: the map's own query with one choice changed.
 * Every address carries `tab`, which is what turns the places on; the defaults of the other choices are dropped.
 */
final class MapPlacesLinks
{
    public const string PATH = '/map';

    private const array DEFAULTS = ['days' => '30', 'sort' => 'rate', 'page' => '1', 'prices' => 'now'];

    /** @var array<string, string|null> */
    private array $state;

    public function __construct(MapPlacesQuery $query, ?int $zone)
    {
        $this->state = [
            'tab' => $query->tab,
            'character' => $query->character,
            'days' => $query->period->value,
            'sort' => $query->sort->value,
            'page' => (string) $query->page,
            'prices' => $query->prices->value,
            'zone' => $zone === null ? null : (string) $zone,
        ];
    }

    /** The map of a place's zone, from a page that asks for the earnings page's own choices. */
    public static function open(string $tab, ?string $character, EarningsPeriod $period, EarningsSort $sort, int $page, PriceBasis $prices, int $zone): string
    {
        return (new self(new MapPlacesQuery(MapPlacesQuery::tabOf($tab), $period, $character, $sort, $page, null, $prices), null))->zone($zone);
    }

    public function zone(?int $zone): string
    {
        return $this->to(['zone' => $zone === null ? null : (string) $zone]);
    }

    public function sort(EarningsSort $sort): string
    {
        return $this->to(['sort' => $sort->value, 'page' => null]);
    }

    public function prices(PriceBasis $basis): string
    {
        return $this->to(['prices' => $basis->value, 'page' => null]);
    }

    public function page(int $page): string
    {
        return $this->to(['page' => (string) $page]);
    }

    public function character(?string $name): string
    {
        return $this->to(['character' => $name, 'page' => null]);
    }

    /** The earnings page on the same tab, period, character, sort and page. */
    public function earnings(): string
    {
        $query = array_filter(
            array_diff_key($this->state, ['zone' => 1]),
            fn (?string $value, string $key): bool => $value !== null && $value !== '' && $value !== (self::DEFAULTS[$key] ?? ($key === 'tab' ? EarningsQuery::ALL : null)),
            ARRAY_FILTER_USE_BOTH,
        );

        return EarningsLinks::PATH.'?'.http_build_query(['scope' => 'mine', ...$query]);
    }

    /**
     * @param  array<string, string|null>  $set
     */
    private function to(array $set): string
    {
        $query = array_filter(
            array_merge($this->state, $set),
            fn (?string $value, string $key): bool => $value !== null && $value !== '' && $value !== (self::DEFAULTS[$key] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        return self::PATH.'?'.http_build_query(['scope' => 'mine', ...$query]);
    }
}
