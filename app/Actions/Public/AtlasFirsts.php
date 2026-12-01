<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\Atlas\AtlasFirst;
use App\Support\Atlas\AtlasSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AtlasFirsts
{
    /**
     * When each id was first recorded: the earliest counted row of the ids in any of the sources, with the zone it was in. Its
     * character's name is given only when that character is public and plausible, so an earlier private or implausible
     * character is never skipped for a later public one. An id with no counted row is not in the answer. One ordered index
     * scan with `limit 1` of the source's `(key, at)` index for each id; `unnest` has no Eloquent form, and the ids are
     * integers bound as one array.
     *
     * @param  list<int>  $ids
     * @param  list<AtlasSource>  $sources
     * @return array<int, AtlasFirst>
     */
    public function handle(array $ids, array $sources): array
    {
        if ($ids === []) {
            return [];
        }
        $earliest = [];
        foreach ($sources as $source) {
            foreach ($this->probe($ids, $source) as $row) {
                $id = (int) $row->id;
                if (! isset($earliest[$id]) || CarbonImmutable::parse($row->at, 'UTC')->lt(CarbonImmutable::parse($earliest[$id]->at, 'UTC'))) {
                    $earliest[$id] = $row;
                }
            }
        }
        $characters = Character::query()->whereIn('id', array_map(fn (object $row): int => (int) $row->character_id, $earliest))
            ->get(['id', 'name', 'is_public', 'plausibility'])->keyBy('id');

        return array_map(function (object $row) use ($characters): AtlasFirst {
            $character = $characters->get((int) $row->character_id);
            $shown = $character !== null && $character->is_public && $character->plausibility === Character::PLAUSIBLE;

            return new AtlasFirst(CarbonImmutable::parse($row->at, 'UTC'), $row->zone_id === null ? null : (int) $row->zone_id, $shown ? $character->name : null);
        }, $earliest);
    }

    /**
     * @param  list<int>  $ids
     * @return list<object{id: int, at: string, character_id: int, zone_id: int|null}>
     */
    private function probe(array $ids, AtlasSource $source): array
    {
        $first = DB::table($source->value)->select('at', 'character_id', 'zone_id')
            ->whereColumn($source->key(), 'ids.id')->where('counted', true)
            ->when($source->event() !== null, fn ($query) => $query->where('event', $source->event()))
            ->orderBy('at')->limit(1);

        /** @var list<object{id: int, at: string, character_id: int, zone_id: int|null}> */
        return DB::query()->fromRaw('unnest(?::int[]) as ids(id)', ['{'.implode(',', $ids).'}'])
            ->joinLateral($first, 'f')->select('ids.id', 'f.at', 'f.character_id', 'f.zone_id')->get()->all();
    }
}
