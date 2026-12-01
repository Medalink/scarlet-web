<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Actions\Market\FarmingBoard;
use App\Actions\Market\FarmingSources;
use App\Actions\Public\ResolveScope;
use App\Http\Requests\Api\FarmingRequest;
use App\Models\Market;
use App\Support\Cursor;
use Illuminate\Http\JsonResponse;

/** What the market makes of players' play: the gold an hour of sources. Every worth is credited to AHledger. */
class MarketController extends PublicController
{
    public function farming(FarmingRequest $request, ResolveScope $scopes, FarmingBoard $board): JsonResponse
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
            'windows' => $totals['windows'],
            'hours' => round($totals['seconds'] / 3600, 2),
            'characters' => $totals['characters'],
            'first_at' => $totals['first_at'],
            'last_at' => $totals['last_at'],
            'days' => FarmingSources::DAYS,
            'minimums' => [
                'windows' => FarmingSources::MIN_WINDOWS,
                'seconds' => FarmingSources::MIN_SECONDS,
                'sessions' => FarmingSources::MIN_SESSIONS,
                'characters' => max(1, (int) config('scarlet.min_characters')),
            ],
            'scanned_at' => $page['scanned_at'],
            'credit' => ['name' => Market::CREDIT, 'url' => Market::SITE],
        ]);
    }
}
