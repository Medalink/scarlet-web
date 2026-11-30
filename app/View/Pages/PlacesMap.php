<?php

namespace App\View\Pages;

use App\Support\EarningsPeriod;
use App\Support\EarningsQuery;
use App\Support\EarningsSort;
use App\Support\MapPlacesQuery;
use App\Support\PriceBasis;
use App\View\Format;

/** The data of the world map page that ranks the viewer's gathering places beside the map, from App\Actions\Public\MapPlaces. */
final class PlacesMap
{
    public const string NONE = 'No gathering is recorded for your characters in this period.';

    /**
     * @param  array{map: array{name: string|null, fit: array{0: float, 1: float, 2: float, 3: float}|null, empty: bool, zones: list<array<string, mixed>>, own: list<string>}, places: array{total: int, page: int, rows: list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>}, zone: int|null}  $answer
     * @return array<string, mixed>
     */
    public static function data(array $answer, MapPlacesQuery $query): array
    {
        $places = $answer['places'];
        $links = new MapPlacesLinks(new MapPlacesQuery($query->tab, $query->period, $answer['map']['name'], $query->sort, $places['page'], $answer['zone'], $query->prices), $answer['zone']);
        $rows = array_map(fn (array $row, array $place): array => [...$row, 'href' => $place['map'] === $answer['zone'] ? null : $links->zone($place['map'])], PlaceList::rows($places['rows'], $query->sort, $query->prices), $places['rows']);

        return [
            ...PersonalMap::data($answer['map'], $answer['zone'], $links, PlaceList::marks($places['rows'])),
            'places' => [
                'open' => self::open($query, $answer['map']['name']),
                'earnings' => $links->earnings(),
                'heading' => $query->sort->placeHeading(),
                'prices' => PriceSwitch::items($query->prices, fn (PriceBasis $basis): string => $links->prices($basis)),
                'dots' => $query->sort === EarningsSort::Hours ? null : $query->prices,
                'sorts' => array_map(fn (EarningsSort $sort): array => ['label' => $sort->placeLabel(), 'href' => $links->sort($sort), 'on' => $sort === $query->sort], EarningsSort::places()),
                'rows' => $rows,
                'none' => $rows === [] ? self::NONE : null,
                'pager' => Pager::of($places['page'], EarningsQuery::PLACES_PER_PAGE, $places['total'], count($rows), fn (int $page): string => $links->page($page)),
            ],
        ];
    }

    /** "Mining, last 30 days, all characters, by gold per hour". */
    private static function open(MapPlacesQuery $query, ?string $character): string
    {
        $period = $query->period === EarningsPeriod::All ? 'all time' : 'last '.$query->period->label();

        return $query->tabLabel().', '.$period.', '.($character === null ? 'all characters' : Format::characterName($character)).', by '.lcfirst($query->sort->placeLabel());
    }
}
