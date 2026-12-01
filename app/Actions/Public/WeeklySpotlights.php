<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\Board;
use App\Support\CampSpell;
use App\Support\GatherKind;
use App\Support\MergedRuns;
use App\Support\PageScope;
use App\Support\Spotlight;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The spotlights of the UTC week so far: for each, up to `Spotlight::PLACES` public characters with plausible play. A spotlight nobody is on is left out. */
class WeeklySpotlights
{
    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, spotlights: list<array{spotlight: Spotlight, rows: list<array{name: string, class: string, value: int|float, note: string|null}>}>}
     */
    public function handle(PageScope $scope): array
    {
        $to = CarbonImmutable::now('UTC');
        $from = $to->startOfWeek(CarbonImmutable::MONDAY);
        $spotlights = [];
        foreach (Spotlight::cases() as $spotlight) {
            $rows = $this->rows($this->query($spotlight, $scope, $from));
            if ($rows !== []) {
                $spotlights[] = ['spotlight' => $spotlight, 'rows' => $rows];
            }
        }

        return ['from' => $from, 'to' => $to, 'spotlights' => $spotlights];
    }

    /**
     * A board of characters: `name`, `class`, `value` and, for some, a `note`, best first.
     */
    private function query(Spotlight $spotlight, PageScope $scope, CarbonImmutable $from): Builder
    {
        return match ($spotlight) {
            Spotlight::CleanestTo20 => $this->cleanest($scope, $from),
            Spotlight::FastestClear => $this->clear($scope, $from),
            Spotlight::BestFishingHour => $this->fishing($scope, $from),
            Spotlight::MostCampBenefits => $this->benefits($scope, $from),
        };
    }

    /** Level 20 reached this week by a whole-life character that has no death at levels 1 to 19, by played time to 20. A death of unknown level counts against the character. */
    private function cleanest(PageScope $scope, CarbonImmutable $from): Builder
    {
        $level = (int) Board::FastestTo20->level();

        return $this->listed(DB::table('character_levels as cl')->join('characters as c', 'c.id', '=', 'cl.character_id'))
            ->tap(fn (Builder $q): Builder => $this->rulesets($q, $scope, 'cl.ruleset_id'))
            ->where('c.whole_life', true)
            ->where('cl.counted', true)->where('cl.xp_off_reach', false)->where('cl.level', $level)->where('cl.at', '>=', $from)
            ->whereNotExists(fn (Builder $q): Builder => $q->from('deaths as d')->whereColumn('d.character_id', 'c.id')->where('d.counted', true)
                ->where(fn (Builder $w): Builder => $w->whereNull('d.level')->orWhere('d.level', '<', $level))->select(DB::raw('1')))
            ->groupBy('c.id', 'c.name', 'c.class')
            ->selectRaw('c.name, c.class, min(cl.before_seconds) as value, null as note')
            ->orderBy('value')->orderBy('c.id');
    }

    /** The fastest merged run of a character that started this week and killed a boss, with the instance it was in. The instance name falls back to the zone table, as the dungeon rollup does. */
    private function clear(PageScope $scope, CarbonImmutable $from): Builder
    {
        return $this->listed(DB::query()->fromSub(MergedRuns::query($scope->ids, null, $from), 'r')->join('characters as c', 'c.id', '=', 'r.character_id'))
            ->where('r.bosses', '>', 0)->where('r.inside', '>', 0)
            ->groupBy('c.id', 'c.name', 'c.class')
            ->selectRaw('c.name, c.class, min(r.inside) as value')
            ->selectRaw('(array_agg(coalesce(r.name, (select z.name from zones z where z.instance_id = r.instance_id order by z.id limit 1)) order by r.inside))[1] as note')
            ->orderBy('value')->orderBy('c.id');
    }

    /** Fish looted in one clock hour of this week, a character's best hour. `date_trunc` has no query builder form; the unit is a binding-free literal. */
    private function fishing(PageScope $scope, CarbonImmutable $from): Builder
    {
        $hours = DB::table('gathers')->where('kind', GatherKind::Fish->value)->where('looted', true)->where('counted', true)->where('at', '>=', $from)
            ->tap(fn (Builder $q): Builder => $this->rulesets($q, $scope, 'ruleset_id'))
            ->groupByRaw("character_id, date_trunc('hour', at)")
            ->selectRaw('character_id, count(*) as fish');

        return $this->listed(DB::query()->fromSub($hours, 'h')->join('characters as c', 'c.id', '=', 'h.character_id'))
            ->groupBy('c.id', 'c.name', 'c.class')
            ->selectRaw('c.name, c.class, max(h.fish) as value, null as note')
            ->orderByDesc('value')->orderBy('c.id');
    }

    /** Camp Benefits gained this week: an aura carried over from the session before is not gained again. */
    private function benefits(PageScope $scope, CarbonImmutable $from): Builder
    {
        return $this->listed(DB::table('camp_benefits as b')->join('characters as c', 'c.id', '=', 'b.character_id'))
            ->tap(fn (Builder $q): Builder => $this->rulesets($q, $scope, 'b.ruleset_id'))
            ->where('b.counted', true)->where('b.carried', false)->where('b.spell_id', CampSpell::CampBenefits->value)->where('b.at', '>=', $from)
            ->groupBy('c.id', 'c.name', 'c.class')
            ->selectRaw('c.name, c.class, count(*) as value, null as note')
            ->orderByDesc('value')->orderBy('c.id');
    }

    private function listed(Builder $query): Builder
    {
        return $query->where('c.is_public', true)->where('c.plausibility', Character::PLAUSIBLE);
    }

    private function rulesets(Builder $query, PageScope $scope, string $column): Builder
    {
        return $query
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where($column, $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn($column, $scope->ids));
    }

    /**
     * @return list<array{name: string, class: string, value: int|float, note: string|null}>
     */
    private function rows(Builder $query): array
    {
        return array_values($query->limit(Spotlight::PLACES)->get()->map(fn (object $row): array => [
            'name' => (string) $row->name,
            'class' => (string) $row->class,
            'value' => $row->value + 0,
            'note' => $row->note === null ? null : (string) $row->note,
        ])->all());
    }
}
