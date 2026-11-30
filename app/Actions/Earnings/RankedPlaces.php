<?php

namespace App\Actions\Earnings;

use App\Support\EarningsQuery;
use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\GatherKind;
use App\Support\PriceBasis;
use App\Support\PriceBook;

class RankedPlaces
{
    public function __construct(private readonly GatherPlaces $places) {}

    /**
     * One page of the ranked places of a gathering kind, or of every kind when `$kind` is null, each numbered by its rank
     * over the whole list. The earnings page and the map both read their places here, so a place has one rank. A page past
     * the end shows page 1.
     *
     * @return array{total: int, page: int, rows: list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?GatherKind $kind, EarningsSort $sort, int $page): array
    {
        $read = $this->places->handle($scope, $prices, $basis, $kind, $sort, $page, EarningsQuery::PLACES_PER_PAGE);
        if ($read['rows'] === [] && $page > 1) {
            $page = 1;
            $read = $this->places->handle($scope, $prices, $basis, $kind, $sort, $page, EarningsQuery::PLACES_PER_PAGE);
        }
        $rows = [];
        foreach ($read['rows'] as $i => $row) {
            $rows[] = ['rank' => ($page - 1) * EarningsQuery::PLACES_PER_PAGE + $i + 1, ...$row];
        }

        return ['total' => $read['total'], 'page' => $page, 'rows' => $rows];
    }
}
