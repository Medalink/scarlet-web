<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\Compare\Comparison;
use App\Support\Compare\Figure;
use App\Support\Compare\Mode;
use App\Support\Compare\Side;
use App\Support\PageScope;
use App\Support\PlayerClass;
use App\Support\Server;
use App\Support\XpSource;
use App\View\Format;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Two classes side by side (`/compare?class_a=&class_b=`, DESIGN.md Pages): medians and shares over the plausible characters of each class. No
 * rollup is split by class, so the levelling curve reads `character_levels` and the experience split `xp_daily_character` over the characters of
 * the class. A level is shown only when `min_characters` characters reached it, and the split only when the class has that many characters.
 */
class CompareClasses
{
    private const int TOP_LEVEL = 60;

    public function __construct(private readonly ResolveScope $resolveScope) {}

    /** Null when the ruleset asked for is not known. */
    public function handle(string $a, string $b, ?string $ruleset, Server $server): ?Comparison
    {
        $scope = $this->resolveScope->handle($ruleset, $server);
        if ($scope === null) {
            return null;
        }
        $classes = [PlayerClass::tryFrom(strtoupper($a)), PlayerClass::tryFrom(strtoupper($b))];
        $sides = array_map(fn (?PlayerClass $class): Side => $class === null ? new Side(false, '') : new Side(true, Format::className($class->value), null, $class->value), $classes);
        [$first, $second] = $classes;
        if ($first === null || $second === null) {
            return new Comparison(Mode::Classes, $sides, []);
        }
        $rows = [
            Figure::Levels->value => [$this->levels($first, $scope), $this->levels($second, $scope)],
            Figure::Xp->value => [$this->xp($first, $scope), $this->xp($second, $scope)],
        ];

        return new Comparison(Mode::Classes, $sides, array_filter($rows, fn (array $pair): bool => $pair[0] !== [] && $pair[1] !== []));
    }

    /**
     * The median played time to reach each level. Raw SQL for `percentile_cont` and the distinct-character threshold, which have no Eloquent form;
     * values are bound. A level reached with experience off is left out, as the level-time rollup and the fastest boards leave it out.
     *
     * @return list<array{at: int, value: float}>
     */
    private function levels(PlayerClass $class, PageScope $scope): array
    {
        $query = DB::table('character_levels as l')->join('characters as c', 'c.id', '=', 'l.character_id')
            ->where('c.class', $class->value)->where('c.plausibility', Character::PLAUSIBLE)->where('l.counted', true)->where('l.xp_off_reach', false)->whereBetween('l.level', [1, self::TOP_LEVEL])
            ->groupBy('l.level')->orderBy('l.level')
            ->havingRaw('count(distinct l.character_id) >= ?', [(int) config('scarlet.min_characters')])
            ->selectRaw('l.level, percentile_cont(0.5) within group (order by l.before_seconds) as median');
        $this->inRulesets($query, 'l.ruleset_id', $scope);

        return array_values($query->get()->map(fn (object $row): array => ['at' => (int) $row->level, 'value' => (float) $row->median])->all());
    }

    /** @return list<array{at: string, value: float}> */
    private function xp(PlayerClass $class, PageScope $scope): array
    {
        $characters = DB::table('characters')->where('class', $class->value)->where('plausibility', Character::PLAUSIBLE);
        if ($scope->ids !== null) {
            $in = DB::table('character_levels')->select('character_id')->where('counted', true);
            $this->inRulesets($in, 'ruleset_id', $scope);
            $characters->whereIn('id', $in);
        }
        if ($characters->count() < (int) config('scarlet.min_characters')) {
            return [];
        }
        $by = DB::table('xp_daily_character')->whereIn('character_id', $characters->select('id'))->groupBy('source')->selectRaw('source, sum(xp) as xp')->pluck('xp', 'source');
        $total = (float) $by->sum();
        if ($total <= 0) {
            return [];
        }

        return array_map(fn (XpSource $source): array => ['at' => $source->label(), 'value' => (float) ($by[$source->value] ?? 0) / $total], XpSource::cases());
    }

    private function inRulesets(Builder $query, string $column, PageScope $scope): void
    {
        $ids = $scope->ids;
        if (is_int($ids)) {
            $query->where($column, $ids);
        }
        if (is_array($ids)) {
            $query->whereIn($column, $ids);
        }
    }
}
