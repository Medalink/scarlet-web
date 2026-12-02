<?php

namespace App\Actions\Public\Character;

use App\Http\Middleware\PublicApi;
use App\Support\Rollup;
use App\Support\RollupRead;
use App\Support\WalkOrder;
use App\Support\WorldGrid;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HeatCells
{
    /** Cells read at most. */
    private const int READ = 30000;

    public function __construct(private readonly RollupRead $read) {}

    /**
     * Every cell of the finest world grid a character walked, with the points counted in it, and the world rectangle that fits them. The
     * pages tell clients an answer is good for `PublicApi::MAX_AGE`, so the cells are read and levelled once in that time.
     *
     * The cells come oldest first with the number first walked on each day (`App\Support\WalkOrder`), and `last` is the UTC
     * day each cell was last walked, in the same order. An answer cached before them has no `days` or no `last`.
     *
     * @return array{cells: list<array{0: int, 1: int, 2: int}>, fit: array{0: float, 1: float, 2: float, 3: float}|null, days?: list<array{0: string, 1: int}>, last?: list<string>}
     */
    public function handle(int $characterId): array
    {
        /** @var array{cells: list<array{0: int, 1: int, 2: int}>, fit: array{0: float, 1: float, 2: float, 3: float}|null, days?: list<array{0: string, 1: int}>, last?: list<string>} */
        return Cache::remember(self::key($characterId), PublicApi::MAX_AGE, function () use ($characterId): array {
            $rows = $this->read->rows(
                DB::table(Rollup::WorldHeatFineDailyCharacter->value)->selectRaw("cell_i, cell_j, sum(points) as value, to_char(min(bucket) at time zone 'UTC', 'YYYY-MM-DD') as first_day, to_char(max(bucket) at time zone 'UTC', 'YYYY-MM-DD') as last_day")->where('character_id', $characterId)
                    ->groupBy('cell_i', 'cell_j')->orderByRaw('sum(points) desc')->orderBy('cell_i')->orderBy('cell_j')->limit(self::READ),
            );

            $cells = array_map(fn (array $row): array => [(int) $row['cell_i'], (int) $row['cell_j'], (int) $row['value']], $rows);
            $walk = WalkOrder::arrange($cells, array_column($rows, 'first_day'));
            $lastDay = [];
            foreach ($rows as $row) {
                $lastDay[$row['cell_i'].','.$row['cell_j']] = (string) $row['last_day'];
            }

            return [
                'cells' => $walk['cells'],
                'fit' => WorldGrid::around(array_map(fn (array $cell): array => ['cell_i' => intdiv($cell[0], 2), 'cell_j' => intdiv($cell[1], 2)], $cells)),
                'days' => $walk['days'],
                'last' => array_map(fn (array $cell): string => $lastDay[$cell[0].','.$cell[1]], $walk['cells']),
            ];
        });
    }

    private static function key(int $characterId): string
    {
        return 'character-heat:fine:'.$characterId;
    }
}
