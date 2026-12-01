<?php

namespace App\Actions\Public;

use App\Support\Atlas\AtlasCursor;
use App\Support\Atlas\AtlasPage;
use App\Support\Rollup;
use App\Support\RollupRead;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AtlasWalk
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * The ids of a day aggregate in the order they were first recorded, newest first, after the cursor: a page and one more
     * row, so the caller can tell whether a next page exists. An id is first recorded on the earliest day the aggregate has a
     * row for it (with `$positive` above zero, when given), so the walk goes down the aggregate's day index and keeps the rows
     * whose id has no earlier day, which reads the newest rows and stops after a page.
     *
     * @return list<array{id: int, day: CarbonImmutable}>
     */
    public function handle(Rollup $rollup, string $key, ?string $positive, ?AtlasCursor $cursor): array
    {
        $earlier = DB::table($rollup->value.' as e')->selectRaw('1')->whereColumn('e.'.$key, 'c.'.$key)->whereColumn('e.bucket', '<', 'c.bucket')
            ->when($positive !== null, fn (Builder $query): Builder => $query->where('e.'.$positive, '>', 0));
        $query = DB::table($rollup->value.' as c')->select('c.bucket', 'c.'.$key.' as id')->whereNotExists($earlier)
            ->when($positive !== null, fn (Builder $query): Builder => $query->where('c.'.$positive, '>', 0))
            ->groupBy('c.bucket', 'c.'.$key)->orderByDesc('c.bucket')->orderByDesc('c.'.$key)->limit(AtlasPage::SIZE + 1);
        if ($cursor?->day !== null) {
            $day = $cursor->day->format('Y-m-d').' 00:00:00+00';
            $query->where(fn (Builder $after): Builder => $after->where('c.bucket', '<', $day)
                ->orWhere(fn (Builder $same): Builder => $same->where('c.bucket', '=', $day)->where('c.'.$key, '<', $cursor->id)));
        }

        return array_map(fn (array $row): array => ['id' => (int) $row['id'], 'day' => CarbonImmutable::parse((string) $row['bucket'], 'UTC')], $this->read->rows($query));
    }
}
