<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\PlayerClass;
use App\Support\RollupRead;
use Illuminate\Support\Facades\DB;

class HardcoreLifeTable
{
    /** The last level of the table: a character that reaches this level has made it. */
    public const int LAST = 59;

    public function __construct(private readonly RollupRead $read, private readonly ListRulesets $rulesets) {}

    /**
     * The life table of the uploaders' hardcore characters (docs/DESIGN.md, Hardcore memorial). A character's top
     * level is the larger of the highest level its counted hardcore sessions ended at and the level of its first
     * counted hardcore death; only that first death counts, at the top level when the row has no level. Private
     * characters count, as in every rollup. The query is raw SQL because DISTINCT ON, which picks a character's first
     * death, has no query builder form.
     *
     * @return list<array{level: int, reached: int, died: int}> every level from 1 to 59, `reached` the characters whose top level is at least the level and `died` those whose first death was at it
     */
    public function handle(?PlayerClass $class = null): array
    {
        $tops = $died = [];
        foreach ($this->rows($class) as $row) {
            $top = (int) $row['top'];
            $tops[$top] = ($tops[$top] ?? 0) + (int) $row['characters'];
            if ($row['died'] !== null) {
                $died[(int) $row['died']] = ($died[(int) $row['died']] ?? 0) + (int) $row['characters'];
            }
        }

        $reached = array_sum(array_filter($tops, fn (int $top): bool => $top > self::LAST, ARRAY_FILTER_USE_KEY));
        $table = [];
        for ($level = self::LAST; $level >= 1; $level--) {
            $reached += $tops[$level] ?? 0;
            $table[] = ['level' => $level, 'reached' => $reached, 'died' => $died[$level] ?? 0];
        }

        return array_reverse($table);
    }

    /** @return list<array<string, mixed>> */
    private function rows(?PlayerClass $class): array
    {
        $ids = array_values(array_map(fn (array $ruleset): int => $ruleset['id'], array_filter($this->rulesets->handle(), fn (array $ruleset): bool => $ruleset['hardcore'])));
        if ($ids === []) {
            return [];
        }

        $sessions = $this->read->table('sessions', $ids)
            ->where('counted', true)
            ->when($class !== null, fn ($query) => $query->whereIn('character_id', Character::query()->where('class', $class?->value)->select('id')))
            ->groupBy('character_id')
            ->selectRaw('character_id, max(level_end) as top');
        $first = $this->read->table('deaths', $ids)
            ->where('counted', true)
            ->selectRaw('distinct on (character_id) character_id, level')
            ->orderBy('character_id')->orderBy('at')->orderBy('session_start');
        $query = DB::query()->fromSub($sessions, 's')
            ->leftJoinSub($first, 'd', 'd.character_id', '=', 's.character_id')
            ->selectRaw('greatest(s.top, d.level) as top, case when d.character_id is null then null else coalesce(d.level, s.top) end as died, count(*) as characters')
            ->whereRaw('greatest(s.top, d.level) is not null')
            ->groupByRaw('1, 2');

        return $this->read->rows($query);
    }
}
