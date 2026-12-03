<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Actions\Market\CraftingMatrix;
use App\Actions\Market\FarmingBoard;
use App\Actions\Market\FarmingSources;
use App\Actions\Market\ShowMarketCredit;
use App\Actions\Public\ResolveScope;
use App\Http\Requests\Api\CraftingRequest;
use App\Http\Requests\Api\FarmingRequest;
use App\Support\Cursor;
use Illuminate\Http\JsonResponse;

/** What the market makes of players' play: the gold an hour of sources and the profit of recipes. Every worth is credited to the sources of the markets it was read from. */
class MarketController extends PublicController
{
    public function farming(FarmingRequest $request, ResolveScope $scopes, FarmingBoard $board, ShowMarketCredit $credit): JsonResponse
    {
        $scope = $scopes->handle($request->rulesetSlug(), $request->serverFilter());
        if ($scope === null) {
            $this->missing('The ruleset');
        }
        $filter = $request->farming($scope);
        $offset = $request->offset();
        $limit = $request->limit();
        $page = $board->handle($filter, $offset, $limit);
        $rows = array_map(fn (array $row): array => [
            'kind' => $row['kind'],
            'id' => $row['id'],
            'name' => $row['name'],
            'path' => $row['path'],
            'zone' => $row['zone'],
            'level_min' => $row['level_min'],
            'level_max' => $row['level_max'],
            'copper_per_hour' => $row['copper'],
            'capped' => $row['capped'],
            'windows' => $row['windows'],
            'hours' => round($row['hours'], 2),
            'sessions' => $row['sessions'],
            'characters' => $row['characters'],
            'top' => $row['top'] === null ? null : ['item_id' => $row['top'], 'name' => $row['top_name'], 'path' => '/items/'.$row['top']],
        ], $page['rows']);
        $totals = $page['totals'];

        return $this->respondPage($rows, $page['more'] ? Cursor::encode($offset + $limit) : null, [
            ...$scope->describe(),
            'level' => $filter->level?->value,
            'faction' => $filter->faction?->value,
            'kind' => $filter->kind?->value,
            'sort' => $filter->sort->value,
            'ranked' => $page['ranked'],
            'windows' => $totals['windows'] ?? null,
            'hours' => $totals === null ? null : round($totals['seconds'] / 3600, 2),
            'characters' => $totals['characters'] ?? null,
            'first_at' => $totals['first_at'] ?? null,
            'last_at' => $totals['last_at'] ?? null,
            'days' => FarmingSources::DAYS,
            'minimums' => [
                'windows' => FarmingSources::MIN_WINDOWS,
                'seconds' => FarmingSources::MIN_SECONDS,
                'sessions' => FarmingSources::MIN_SESSIONS,
                'characters' => max(1, (int) config('scarlet.min_characters')),
            ],
            'scanned_at' => $page['scanned_at'],
            ...$credit->handle(volumes: true),
        ]);
    }

    public function crafting(CraftingRequest $request, CraftingMatrix $matrix, ShowMarketCredit $credit): JsonResponse
    {
        $sort = $request->craftingSort();
        $offset = $request->offset();
        $limit = $request->limit();
        $page = $matrix->handle($sort, $offset, $limit);
        $rows = array_map(fn (array $row): array => [
            'recipe' => ['id' => $row['recipe'], 'name' => $row['recipe_name'], 'path' => '/spells/'.$row['recipe']],
            'item' => ['id' => $row['item'], 'name' => $row['item_name'], 'path' => '/items/'.$row['item']],
            'quantity' => $row['quantity'],
            'worth' => $row['worth'],
            'cost' => $row['cost'],
            'profit' => $row['profit'],
            'margin' => $row['margin'],
            'volume' => $row['volume'],
            'trend' => $row['trend'],
            'reagents' => array_map(fn (array $reagent): array => [
                'item_id' => $reagent['item_id'], 'name' => $reagent['name'], 'path' => '/items/'.$reagent['item_id'],
                'quantity' => $reagent['quantity'], 'copper' => $reagent['copper'],
            ], $row['reagents']),
        ], $page['rows']);

        return $this->respondPage($rows, $page['more'] ? Cursor::encode($offset + $limit) : null, [
            'sort' => $sort->value,
            'recipes' => $page['total'],
            'costed' => $page['costed'],
            'profitable' => $page['profitable'],
            'best' => $page['best'],
            'trend_days' => CraftingMatrix::TREND_DAYS,
            'scanned_at' => $page['scanned_at'],
            ...$credit->handle(volumes: true, history: true),
        ]);
    }
}
