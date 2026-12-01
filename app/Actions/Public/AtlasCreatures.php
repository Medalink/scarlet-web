<?php

namespace App\Actions\Public;

use App\Support\Atlas\AtlasSource;
use App\Support\NameKind;
use App\Support\Rollup;
use Illuminate\Database\Query\Builder;

/** The creatures in the order they were first recorded, newest first, with their sightings. */
class AtlasCreatures extends AtlasNewest
{
    protected function rollup(): Rollup
    {
        return Rollup::CreatureFactsDaily;
    }

    protected function key(): string
    {
        return 'npc_id';
    }

    protected function positive(): ?string
    {
        return null;
    }

    protected function totals(Builder $query): Builder
    {
        return $query->select('npc_id as id')->selectRaw('sum(sightings) as figure, distinct_count(rollup(characters)) as characters');
    }

    protected function names(): NameKind
    {
        return NameKind::Npc;
    }

    protected function source(): AtlasSource
    {
        return AtlasSource::Sightings;
    }
}
