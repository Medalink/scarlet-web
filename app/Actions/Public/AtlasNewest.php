<?php

namespace App\Actions\Public;

use App\Contracts\AtlasReader;
use App\Support\Atlas\AtlasCursor;
use App\Support\Atlas\AtlasPage;
use App\Support\Atlas\AtlasSource;
use App\Support\NameKind;
use App\Support\Rollup;
use App\Support\RollupRead;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A table of what was recorded most recently, for a kind with no id cutoff in the data: newest first by the first day an
 * aggregate has a counted row for it. The figure of a row (sightings or accepts) is null while fewer than `min_characters`
 * characters stand behind it; the name, the day and the first character's name are game facts or follow `AtlasFirsts`.
 */
abstract class AtlasNewest implements AtlasReader
{
    public function __construct(
        private readonly AtlasWalk $walk,
        private readonly AtlasFirsts $firsts,
        private readonly RollupRead $read,
    ) {}

    abstract protected function rollup(): Rollup;

    abstract protected function key(): string;

    /** The aggregate's count a row needs above zero to count as recorded, null when every row does. */
    abstract protected function positive(): ?string;

    /** Selects the id, the figure (the sum of sightings or accepts) and the characters behind it, as `id`, `figure` and `characters`. */
    abstract protected function totals(Builder $query): Builder;

    abstract protected function names(): NameKind;

    abstract protected function source(): AtlasSource;

    /**
     * @return AtlasPage rows of id, name, day, first (an AtlasFirst or null), figure (or null) and zone (id and name, or null)
     */
    public function handle(?AtlasCursor $cursor): AtlasPage
    {
        $walk = $this->walk->handle($this->rollup(), $this->key(), $this->positive(), $cursor);
        $more = count($walk) > AtlasPage::SIZE;
        $walk = array_slice($walk, 0, AtlasPage::SIZE);
        $ids = array_column($walk, 'id');
        if ($ids === []) {
            return new AtlasPage([], null);
        }
        $names = $this->names()->namesOf($ids);
        $figures = $this->figures($ids);
        $firsts = $this->firsts->handle($ids, [$this->source()]);
        $zones = DB::table('zones')->whereIn('id', array_values(array_filter(array_map(fn ($first): ?int => $first->zoneId, $firsts))))->pluck('name', 'id');

        $rows = array_map(function (array $row) use ($names, $figures, $firsts, $zones): array {
            $first = $firsts[$row['id']] ?? null;
            $zone = $first?->zoneId;

            return [
                'id' => $row['id'], 'name' => $names[$row['id']] ?? null, 'day' => $row['day'], 'first' => $first,
                'figure' => $figures[$row['id']] ?? null,
                'zone' => $zone === null ? null : ['id' => $zone, 'name' => $zones->get($zone)],
            ];
        }, $walk);
        $last = $walk[count($walk) - 1];

        return new AtlasPage($rows, $more ? new AtlasCursor($last['id'], $last['day']) : null);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int> the figure of each id with `min_characters` characters behind it
     */
    private function figures(array $ids): array
    {
        $rows = $this->read->rows($this->totals($this->read->from($this->rollup(), null)->whereIn($this->key(), $ids)->groupBy($this->key())));
        $shown = array_filter($rows, fn (array $row): bool => (int) $row['characters'] >= $this->read->threshold(null));

        return array_column(array_map(fn (array $row): array => [(int) $row['id'], (int) $row['figure']], $shown), 1, 0);
    }
}
