<?php

namespace App\Actions\Public;

use App\Actions\Earnings\EarningsPrices;
use App\Actions\Earnings\RankedPlaces;
use App\Actions\Earnings\ResolveEarningsSubject;
use App\Models\Account;
use App\Support\MapPlacesQuery;

class MapPlaces
{
    public function __construct(
        private readonly ResolveEarningsSubject $subject,
        private readonly EarningsPrices $prices,
        private readonly RankedPlaces $ranked,
        private readonly PersonalMapPage $personal,
    ) {}

    /**
     * What the world map shows when it ranks the viewer's gathering places beside it: the personal map of the characters
     * the query covers (`PersonalMapPage`), one page of their ranked places (`RankedPlaces`, the earnings page's own
     * ranking) and the zone the map opens on, which is the asked one or else the zone of the best place. Null when the
     * query names a character that is not the viewer's.
     *
     * @return array{map: array{name: string|null, fit: array{0: float, 1: float, 2: float, 3: float}|null, empty: bool, zones: list<array<string, mixed>>, own: list<string>}, places: array{total: int, page: int, rows: list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>}, zone: int|null}|null
     */
    public function handle(Account $viewer, MapPlacesQuery $query): ?array
    {
        $subject = $this->subject->handle($viewer, $query->character, $query->period);
        $map = $subject === null ? null : $this->personal->handle($subject->character(), $viewer);
        if ($subject === null || $map === null) {
            return null;
        }
        $prices = $this->prices->handle($subject->scope);
        $places = $this->ranked->handle($subject->scope, $prices, $query->prices, $query->kind(), $query->sort, $query->page);
        $zone = $query->zone;
        if ($zone === null) {
            $best = $places['page'] === 1 ? $places : $this->ranked->handle($subject->scope, $prices, $query->prices, $query->kind(), $query->sort, 1);
            $zone = $best['rows'][0]['map'] ?? null;
        }

        return ['map' => $map, 'places' => $places, 'zone' => $zone];
    }
}
