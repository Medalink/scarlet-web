<?php

namespace App\Support;

use App\Models\Character;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The ranked query of each leaderboard in a scope: the one place that says who is on a board and in what order. */
class BoardQuery
{
    private const string BY_TIME = 'cl.before_seconds, c.id';

    private const string BY_LEVEL = 's.level desc, c.played_seconds, c.id';

    private const string BY_QUESTS = 's.quests desc, c.id';

    private const string BY_QUESTS_COMPLETED = 'c.quests_completed desc, c.id';

    private const string BY_KILLS = 's.kills desc, c.id';

    private const string BY_JUMPS = 's.jumps desc, c.id';

    private const string BY_RUNS = 's.runs desc, c.id';

    private const string BY_DISTANCE = 's.distance desc, c.id';

    private const string BY_CAMP = 'k.seconds desc, c.id';

    private const string BY_GATHERED = 'g.looted desc, c.id';

    private const string BY_CRAFTED = 'g.crafts desc, c.id';

    private const string BY_FEAT_SCORE = 'c.feat_score desc, c.id';

    private const string TOTALS = 'session_totals';

    /** The query of one board, public characters only (a player's own page: the player's characters), best first. A row carries `name`, `race`, `class`, `account_id`, `whole_life`, `first_seen_at`, `deaths`, `ruleset_id`, `value` and `at`. `$totals` names a common table expression of the session totals to read instead of adding them up again. */
    public function ranked(Board $board, PageScope $scope, ?string $totals = null): Builder
    {
        $query = $board->level() === null ? $this->totals($board, $scope, $totals) : $this->fastest($board, $scope, $totals);

        return $query->orderByRaw($this->order($board));
    }

    /** The query of one board with each row's `place` in the board's order, `total` rows on the board and the character's id as `character_id`. */
    public function placed(Board $board, PageScope $scope, ?string $totals = null): Builder
    {
        return $this->ranked($board, $scope, $totals)->reorder()
            ->addSelect('c.id as character_id')
            ->selectRaw($this->place($board));
    }

    /**
     * Where each of the characters stands on every board it is on, from one statement that adds up the sessions once for all
     * the boards. A row carries `board`, `character_id`, `place`, `total` and `value`.
     *
     * @param  non-empty-list<int>  $characterIds
     * @return array<int, \stdClass>
     */
    public function standings(PageScope $scope, array $characterIds): array
    {
        return $this->unioned($scope, fn (Builder $board): Builder => $board->whereIn('b.character_id', $characterIds)
            ->addSelect('b.character_id', 'b.place', 'b.total'));
    }

    /**
     * The row that leads each board and the size of the board, from one statement that adds up the sessions once for all the
     * boards. A board nobody is on has no row. A row carries `board`, `total`, `value` and the columns of `ranked()`.
     *
     * @return array<string, \stdClass>
     */
    public function leads(PageScope $scope): array
    {
        $rows = $this->unioned($scope, fn (Builder $board): Builder => $board->where('b.place', 1)
            ->addSelect('b.total', 'b.name', 'b.race', 'b.class', 'b.account_id', 'b.whole_life', 'b.first_seen_at', 'b.deaths', 'b.ruleset_id', 'b.at'));

        return array_column($rows, null, 'board');
    }

    /**
     * Where a time to a level would stand on a fastest-to board of one ruleset: one more than the listed characters that reached the level sooner, and
     * the listed characters with the one asking added. `$except` is a character that is left out of both, so a listed character is not counted against itself.
     *
     * @return array{place: int, total: int}
     */
    public function standingAt(Board $board, int $rulesetId, int $seconds, int $except): array
    {
        $counts = $this->listedInRuleset($board, $rulesetId, $except)
            ->selectRaw('count(*) filter (where cl.before_seconds < ?) as faster, count(*) as listed', [$seconds])
            ->first();

        return [
            'place' => (int) ($counts->faster ?? 0) + 1,
            'total' => (int) ($counts->listed ?? 0) + 1,
        ];
    }

    /** A board value as the page and the API print it: a whole number stays whole, a decimal keeps three places. */
    public function value(mixed $value): int|float
    {
        $number = $value + 0;

        return is_float($number) ? round($number, 3) : $number;
    }

    /**
     * What decides a place on a board, best first, with the character id breaking every tie.
     *
     * @return literal-string
     */
    private function order(Board $board): string
    {
        return match ($board) {
            Board::FastestTo60, Board::FastestTo40, Board::FastestTo20 => self::BY_TIME,
            Board::HighestWithoutDying => self::BY_LEVEL,
            Board::MostQuests => self::BY_QUESTS,
            Board::MostQuestsCompleted => self::BY_QUESTS_COMPLETED,
            Board::MostKills => self::BY_KILLS,
            Board::MostJumps => self::BY_JUMPS,
            Board::MostDungeonRuns => self::BY_RUNS,
            Board::MostDistance => self::BY_DISTANCE,
            Board::MostTimeByTheFire => self::BY_CAMP,
            Board::MostFishCaught, Board::MostHerbsGathered, Board::MostOreMined, Board::MostCreaturesSkinned => self::BY_GATHERED,
            Board::MostAlchemyCrafts, Board::MostBlacksmithingCrafts, Board::MostEnchantingCrafts, Board::MostEngineeringCrafts,
            Board::MostLeatherworkingCrafts, Board::MostTailoringCrafts, Board::MostCookingCrafts, Board::MostFirstAidCrafts => self::BY_CRAFTED,
            Board::FeatScore => self::BY_FEAT_SCORE,
        };
    }

    /**
     * The place and the size of a board, counted in the order of `order()`.
     *
     * @return literal-string
     */
    private function place(Board $board): string
    {
        return match ($board) {
            Board::FastestTo60, Board::FastestTo40, Board::FastestTo20 => 'row_number() over (order by '.self::BY_TIME.') as place, count(*) over () as total',
            Board::HighestWithoutDying => 'row_number() over (order by '.self::BY_LEVEL.') as place, count(*) over () as total',
            Board::MostQuests => 'row_number() over (order by '.self::BY_QUESTS.') as place, count(*) over () as total',
            Board::MostQuestsCompleted => 'row_number() over (order by '.self::BY_QUESTS_COMPLETED.') as place, count(*) over () as total',
            Board::MostKills => 'row_number() over (order by '.self::BY_KILLS.') as place, count(*) over () as total',
            Board::MostJumps => 'row_number() over (order by '.self::BY_JUMPS.') as place, count(*) over () as total',
            Board::MostDungeonRuns => 'row_number() over (order by '.self::BY_RUNS.') as place, count(*) over () as total',
            Board::MostDistance => 'row_number() over (order by '.self::BY_DISTANCE.') as place, count(*) over () as total',
            Board::MostTimeByTheFire => 'row_number() over (order by '.self::BY_CAMP.') as place, count(*) over () as total',
            Board::MostFishCaught, Board::MostHerbsGathered, Board::MostOreMined, Board::MostCreaturesSkinned => 'row_number() over (order by '.self::BY_GATHERED.') as place, count(*) over () as total',
            Board::MostAlchemyCrafts, Board::MostBlacksmithingCrafts, Board::MostEnchantingCrafts, Board::MostEngineeringCrafts,
            Board::MostLeatherworkingCrafts, Board::MostTailoringCrafts, Board::MostCookingCrafts, Board::MostFirstAidCrafts => 'row_number() over (order by '.self::BY_CRAFTED.') as place, count(*) over () as total',
            Board::FeatScore => 'row_number() over (order by '.self::BY_FEAT_SCORE.') as place, count(*) over () as total',
        };
    }

    /**
     * Time to reach a level, as the client's played total when Scarlet saw the level-up into it, for public characters.
     * A character first seen at or above the level has no row for it, so it is not listed.
     */
    private function fastest(Board $board, PageScope $scope, ?string $totals): Builder
    {
        $level = (int) $board->level();

        return DB::table('character_levels as cl')
            ->join('characters as c', 'c.id', '=', 'cl.character_id')
            ->tap(fn (Builder $q): Builder => $this->joinTotals($q, $scope, $totals))
            ->tap(fn (Builder $q): Builder => $this->listed($q, $scope))
            ->where('cl.counted', true)
            ->where('cl.level', $level)
            ->where('cl.xp_off_reach', false)
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('cl.ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('cl.ruleset_id', $scope->ids))
            ->select('c.name', 'c.race', 'c.class', 'c.account_id', 'c.whole_life', 'c.first_seen_at', 's.deaths', 's.ruleset_id', 'cl.before_seconds as value', 'cl.at');
    }

    /** The boards that add up sessions. */
    private function totals(Board $board, PageScope $scope, ?string $totals): Builder
    {
        $query = DB::table('characters as c')
            ->tap(fn (Builder $q): Builder => $this->joinTotals($q, $scope, $totals))
            ->tap(fn (Builder $q): Builder => $this->listed($q, $scope))
            ->select('c.name', 'c.race', 'c.class', 'c.account_id', 'c.whole_life', 'c.first_seen_at', 's.deaths', 's.ruleset_id', 's.last_at as at');

        return match ($board) {
            Board::HighestWithoutDying => $query->where('c.whole_life', true)->where('s.deaths', 0)->where('s.deaths_known', true)->whereNotNull('s.level')->addSelect('s.level as value'),
            Board::MostQuests => $query->where('s.quests', '>', 0)->addSelect('s.quests as value'),
            Board::MostQuestsCompleted => $query->where('c.quests_completed', '>', 0)->addSelect('c.quests_completed as value'),
            Board::MostKills => $query->where('s.kills', '>', 0)->addSelect('s.kills as value'),
            Board::MostJumps => $query->where('s.jumps', '>', 0)->addSelect('s.jumps as value'),
            Board::FeatScore => $query->where('c.feat_score', '>', 0)->addSelect('c.feat_score as value'),
            Board::MostDungeonRuns => $query->where('s.runs', '>', 0)->addSelect('s.runs as value'),
            Board::MostTimeByTheFire => $query->joinSub($this->campTime($scope), 'k', 'k.character_id', '=', 'c.id')->where('k.seconds', '>', 0)->addSelect('k.seconds as value'),
            Board::MostFishCaught, Board::MostHerbsGathered, Board::MostOreMined, Board::MostCreaturesSkinned => $query->joinSub($this->gathered($board, $scope), 'g', 'g.character_id', '=', 'c.id')->where('g.looted', '>', 0)->addSelect('g.looted as value'),
            Board::MostAlchemyCrafts, Board::MostBlacksmithingCrafts, Board::MostEnchantingCrafts, Board::MostEngineeringCrafts,
            Board::MostLeatherworkingCrafts, Board::MostTailoringCrafts, Board::MostCookingCrafts, Board::MostFirstAidCrafts => $query->joinSub($this->crafted($board, $scope), 'g', 'g.character_id', '=', 'c.id')->where('g.crafts', '>', 0)->addSelect('g.crafts as value'),
            default => $query->where('s.distance', '>', 0)->addSelect('s.distance as value'),
        };
    }

    /** Joins the session totals as `s`: the common table expression `$totals` names, or the totals added up here. */
    private function joinTotals(Builder $query, PageScope $scope, ?string $totals): Builder
    {
        return $totals === null
            ? $query->joinSub($this->sessionTotals($scope), 's', 's.character_id', '=', 'c.id')
            : $query->join($totals.' as s', 's.character_id', '=', 'c.id');
    }

    /** Who is on a board: the public characters no session of which is flagged, or for a player's own page the player's characters, private and flagged ones included. */
    private function listed(Builder $query, PageScope $scope): Builder
    {
        return $scope->characters === null ? $this->listedPublicly($query) : $query->whereIn('c.id', $scope->characters);
    }

    private function listedPublicly(Builder $query): Builder
    {
        return $query->where('c.is_public', true)->where('c.plausibility', Character::PLAUSIBLE);
    }

    /** The rows of the characters a fastest-to board of one ruleset lists for its level, but the one of `$except`. */
    private function listedInRuleset(Board $board, int $rulesetId, int $except): Builder
    {
        return $this->listedPublicly(DB::table('character_levels as cl')->join('characters as c', 'c.id', '=', 'cl.character_id'))
            ->where('cl.counted', true)
            ->where('cl.level', (int) $board->level())
            ->where('cl.xp_off_reach', false)
            ->where('cl.ruleset_id', $rulesetId)
            ->where('c.id', '!=', $except);
    }

    /** Narrows a by-character table to the characters of a player's own page. */
    private function ofCharacters(Builder $query, PageScope $scope): Builder
    {
        return $scope->characters === null ? $query : $query->whereIn('character_id', $scope->characters);
    }

    /** Time by a campfire of each character in the rulesets of the scope, from the by-character aggregate. */
    private function campTime(PageScope $scope): Builder
    {
        return DB::table(Rollup::CampStaysDailyCharacter->value)
            ->tap(fn (Builder $q): Builder => $this->ofCharacters($q, $scope))
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('ruleset_id', $scope->ids))
            ->groupBy('character_id')
            ->selectRaw('character_id, sum(seconds) as seconds');
    }

    /** Looted attempts of each character in the rulesets of the scope, of the gathering the board counts, from the by-character aggregate. */
    private function gathered(Board $board, PageScope $scope): Builder
    {
        return DB::table(Rollup::GathersDailyCharacter->value)
            ->tap(fn (Builder $q): Builder => $this->ofCharacters($q, $scope))
            ->where('kind', $board->gathering()?->value)
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('ruleset_id', $scope->ids))
            ->groupBy('character_id')
            ->selectRaw('character_id, sum(looted) as looted');
    }

    /** Crafts of each character in the rulesets of the scope, of the profession the board counts, from the by-character aggregate. */
    private function crafted(Board $board, PageScope $scope): Builder
    {
        return DB::table(Rollup::CraftsDailyCharacter->value)
            ->tap(fn (Builder $q): Builder => $this->ofCharacters($q, $scope))
            ->where('profession_id', $board->crafting()?->skillLine())
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('ruleset_id', $scope->ids))
            ->groupBy('character_id')
            ->selectRaw('character_id, sum(crafts) as crafts');
    }

    /** Dungeon runs of each character: a run that carries on the one before it is the same run. */
    private function runs(PageScope $scope): Builder
    {
        return DB::table('dungeon_runs as d')
            ->tap(fn (Builder $q): Builder => $scope->characters === null ? $q : $q->whereIn('d.character_id', $scope->characters))
            ->where('d.counted', true)
            ->where('d.continues_previous', false)
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('d.ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('d.ruleset_id', $scope->ids))
            ->groupBy('d.character_id')
            ->selectRaw('d.character_id, count(*) as run_count');
    }

    /** Jumps of each character, counted from its first recorded session. */
    private function jumps(PageScope $scope): Builder
    {
        return DB::table('movement_stretches as m')
            ->tap(fn (Builder $q): Builder => $scope->characters === null ? $q : $q->whereIn('m.character_id', $scope->characters))
            ->where('m.counted', true)
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('m.ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('m.ruleset_id', $scope->ids))
            ->groupBy('m.character_id')
            ->selectRaw('m.character_id, sum(m.jumps) as jump_count');
    }

    /** What a character's counted sessions add up to, one row per character, for the rulesets of the scope. */
    private function sessionTotals(PageScope $scope): Builder
    {
        return DB::table('sessions')
            ->tap(fn (Builder $q): Builder => $scope->characters === null ? $q : $q->whereIn('sessions.character_id', $scope->characters))
            ->leftJoinSub($this->runs($scope), 'r', 'r.character_id', '=', 'sessions.character_id')
            ->leftJoinSub($this->jumps($scope), 'm', 'm.character_id', '=', 'sessions.character_id')
            ->where('sessions.counted', true)
            ->when(is_int($scope->ids), fn (Builder $q): Builder => $q->where('sessions.ruleset_id', $scope->ids))
            ->when(is_array($scope->ids), fn (Builder $q): Builder => $q->whereIn('sessions.ruleset_id', $scope->ids))
            ->groupBy('sessions.character_id')
            ->selectRaw('sessions.character_id, coalesce(sum(sessions.deaths), 0) as deaths, coalesce(sum(sessions.quests_done), 0) as quests, coalesce(sum(sessions.kills), 0) as kills')
            ->selectRaw('bool_and(sessions.deaths is not null) as deaths_known')
            ->selectRaw('coalesce(max(r.run_count), 0) as runs, coalesce(max(m.jump_count), 0) as jumps')
            ->selectRaw('coalesce(sum(sessions.distance), 0) as distance, max(sessions.level_end) as level, max(sessions.end_at) as last_at')
            ->selectRaw('(array_agg(sessions.ruleset_id order by sessions.end_at desc))[1] as ruleset_id');
    }

    /**
     * One statement over the session totals added up once: the `placed()` query of each board, narrowed and given its columns by `$shape`, in a `union all`.
     * Each board's `value` is cast to text so every branch has the same column type; `value()` reads it as it read the number.
     *
     * @param  callable(Builder): Builder  $shape
     * @return array<int, \stdClass>
     */
    private function unioned(PageScope $scope, callable $shape): array
    {
        $branches = array_map(
            fn (Board $board): Builder => $shape(DB::query()->fromSub($this->placed($board, $scope, self::TOTALS), 'b')
                ->selectRaw('cast(? as text) as board', [$board->value]))
                ->selectRaw('cast(b.value as text) as value'),
            Board::cases(),
        );
        $union = $branches[0];
        foreach (array_slice($branches, 1) as $branch) {
            $union->unionAll($branch);
        }
        $totals = $this->sessionTotals($scope);
        $statement = 'with '.self::TOTALS.' as materialized ('.$totals->toSql().') '.$union->toSql();

        return DB::select($statement, [...$totals->getBindings(), ...$union->getBindings()]);
    }
}
