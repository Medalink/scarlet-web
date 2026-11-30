<?php

namespace App\Actions\Public;

use App\Support\Board;
use App\Support\BoardQuery;
use App\Support\BoardRows;
use App\Support\PageScope;
use App\Support\Server;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Leaderboard
{
    public function __construct(private readonly ResolveScope $resolveScope, private readonly ListRulesets $rulesets, private readonly BoardQuery $boards, private readonly BoardRows $rows) {}

    /**
     * One board for the public characters that have counted sessions, best first, a page at a time. Reads
     * `$limit + 1` rows so the caller can tell whether a next page exists. `$viewerAccountId` marks the viewer's own
     * characters (`mine`) and changes nothing else. `$characters` ranks only those characters, private ones included, for a
     * player's own page. Null when the ruleset is not known.
     *
     * @param  list<int>|null  $characters
     * @return array{scope: PageScope, board: Board, rows: list<array<string, mixed>>, total: int, classes: list<string>}|null
     */
    public function handle(Board $board, ?string $ruleset, Server $server, ?string $class, int $offset, int $limit, ?int $viewerAccountId = null, ?array $characters = null): ?array
    {
        $scope = $this->resolveScope->handle($ruleset, $server, $characters);
        if ($scope === null) {
            return null;
        }
        $labels = array_column($this->rulesets->handle(), null, 'id');

        $query = $this->boards->ranked($board, $scope);
        $query->when($class !== null, fn (Builder $q): Builder => $q->where('c.class', $class));
        $total = (clone $query)->reorder()->count();

        $rows = $query->offset($offset)->limit($limit + 1)->get()->values()
            ->map(fn (\stdClass $row, int $i): array => $this->rows->present($row, $offset + $i + 1, $labels, $viewerAccountId))->all();

        return [
            'scope' => $scope,
            'board' => $board,
            'rows' => array_values($rows),
            'total' => $total,
            'classes' => array_values(DB::table('characters')->where('is_public', true)->whereNotNull('class')->distinct()->orderBy('class')->pluck('class')->map(fn (mixed $class): string => (string) $class)->all()),
        ];
    }
}
