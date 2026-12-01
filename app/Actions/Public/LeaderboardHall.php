<?php

namespace App\Actions\Public;

use App\Support\Board;
use App\Support\BoardQuery;
use App\Support\BoardRows;
use App\Support\PageScope;
use App\Support\Server;
use App\Support\Spotlight;
use Carbon\CarbonImmutable;

class LeaderboardHall
{
    public function __construct(
        private readonly ResolveScope $resolveScope,
        private readonly ListRulesets $rulesets,
        private readonly BoardQuery $boards,
        private readonly BoardRows $rows,
        private readonly WeeklySpotlights $week,
    ) {}

    /**
     * Every board with the row that leads it and the number of public characters on it, for one ruleset or server, and the spotlights of the week.
     * Null when the ruleset is not known.
     *
     * @return array{scope: PageScope, boards: list<array{board: Board, lead: array<string, mixed>|null, total: int}>, week: array{from: CarbonImmutable, to: CarbonImmutable, spotlights: list<array{spotlight: Spotlight, rows: list<array{name: string, class: string, value: int|float, note: string|null}>}>}}|null
     */
    public function handle(?string $ruleset, Server $server): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, $server);
        if ($scope === null) {
            return null;
        }
        $labels = array_column($this->rulesets->handle(), null, 'id');
        $leads = $this->boards->leads($scope);

        return [
            'scope' => $scope,
            'boards' => array_map(function (Board $board) use ($leads, $labels): array {
                $lead = $leads[$board->value] ?? null;

                return [
                    'board' => $board,
                    'lead' => $lead === null ? null : $this->rows->present($lead, 1, $labels, null),
                    'total' => $lead === null ? 0 : (int) $lead->total,
                ];
            }, Board::cases()),
            'week' => $this->week->handle($scope),
        ];
    }
}
