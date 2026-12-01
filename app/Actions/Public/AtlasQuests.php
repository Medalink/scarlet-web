<?php

namespace App\Actions\Public;

use App\Support\Atlas\AtlasSource;
use App\Support\NameKind;
use App\Support\Rollup;
use Illuminate\Database\Query\Builder;

/** The quests in the order they were first accepted, newest first, with their accepts. */
class AtlasQuests extends AtlasNewest
{
    protected function rollup(): Rollup
    {
        return Rollup::QuestsDailyRuleset;
    }

    protected function key(): string
    {
        return 'quest_id';
    }

    protected function positive(): ?string
    {
        return 'accepts';
    }

    protected function totals(Builder $query): Builder
    {
        return $query->select('quest_id as id')->selectRaw('sum(accepts) as figure, distinct_count(rollup(characters)) as characters');
    }

    protected function names(): NameKind
    {
        return NameKind::Quest;
    }

    protected function source(): AtlasSource
    {
        return AtlasSource::Accepts;
    }
}
