<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\FactTable;
use App\Support\LegacyFigure;
use App\Support\LegacyTree;
use App\Support\NameKind;
use App\Support\PageScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What each Legacy tree node is worth, from the plausible characters and counted rows only. A node is listed when at
 * least `min_characters` characters hold it (latest rank of one or more). Its figures compare the same characters
 * before and after they first bought the node: the sessions that ended before the purchase against the sessions
 * that began after it, for the characters that have both. A node a character already held when Scarlet first saw it
 * has no before, and a figure is left out (null) when fewer than `min_characters` characters have both sides.
 */
class LegacyTreeRoi
{
    private const float MS_AN_HOUR = 3_600_000.0;

    /**
     * @return array{characters: int, figures: list<LegacyFigure>, trees: list<array{tree: LegacyTree, nodes: list<array{node: int, name: string, holders: int, pick: float, figures: array<string, array{before: float, after: float, characters: int}|null>}>}>}
     */
    public function handle(PageScope $scope): array
    {
        $figures = LegacyFigure::of($scope->ruleset?->kind());
        $min = (int) config('scarlet.min_characters');
        $characters = (int) $this->ranks($scope)->distinct()->count('r.character_id');
        $holders = $this->holders($scope, $min);
        $impact = $holders === [] ? [] : $this->impact($scope, $figures, $min);
        $names = NameKind::Spell->namesOf(array_values(array_filter(array_column($holders, 'spell'))));

        $trees = [];
        foreach (LegacyTree::cases() as $tree) {
            $nodes = [];
            foreach ($holders as $holder) {
                if ($holder['tree'] !== $tree->value) {
                    continue;
                }
                $spell = $holder['spell'] === null ? null : ($names[$holder['spell']] ?? null);
                $nodes[] = [
                    'node' => $holder['node'],
                    'name' => $holder['name'] ?? $spell ?? 'Node '.$holder['node'],
                    'holders' => $holder['holders'],
                    'pick' => $holder['holders'] / $characters,
                    'figures' => $impact[$holder['tree'].'/'.$holder['node']] ?? array_fill_keys(array_map(fn (LegacyFigure $figure): string => $figure->value, $figures), null),
                ];
            }
            $trees[] = ['tree' => $tree, 'nodes' => $nodes];
        }

        return ['characters' => $characters, 'figures' => $figures, 'trees' => $trees];
    }

    /** The counted `legacy_ranks` rows of plausible characters in the scope, in the three Legacy trees. */
    private function ranks(PageScope $scope): Builder
    {
        return DB::table('legacy_ranks as r')->join('characters as c', 'c.id', '=', 'r.character_id')
            ->where('r.counted', true)->where('c.plausibility', Character::PLAUSIBLE)->whereIn('r.tree_id', LegacyTree::ids())
            ->when($scope->ids !== null, fn (Builder $query) => $query->whereIn('r.ruleset_id', (array) $scope->ids));
    }

    /**
     * The nodes held by at least `$min` characters, with the name the rows carry and the spell most of them name.
     *
     * @return list<array{tree: int, node: int, holders: int, name: string|null, spell: int|null}>
     */
    private function holders(PageScope $scope, int $min): array
    {
        $latest = $this->ranks($scope)->selectRaw('distinct on (r.character_id, r.tree_id, r.node_id) r.character_id, r.tree_id, r.node_id, r.rank, r.name, r.spell_id')
            ->orderBy('r.character_id')->orderBy('r.tree_id')->orderBy('r.node_id')->orderByDesc('r.at');

        return array_values(DB::query()->fromSub($latest, 'l')->where('l.rank', '>=', 1)->groupBy('l.tree_id', 'l.node_id')
            ->havingRaw('count(*) >= ?', [$min])->orderByDesc('holders')->orderBy('l.node_id')
            ->selectRaw('l.tree_id, l.node_id, count(*) as holders, mode() within group (order by l.name) filter (where l.name is not null) as name, mode() within group (order by l.spell_id) filter (where l.spell_id is not null) as spell')
            ->get()->map(fn (\stdClass $row): array => [
                'tree' => (int) $row->tree_id,
                'node' => (int) $row->node_id,
                'holders' => (int) $row->holders,
                'name' => $row->name === null ? null : (string) $row->name,
                'spell' => $row->spell === null ? null : (int) $row->spell,
            ])->all());
    }

    /**
     * Before and after for every node some character bought while Scarlet watched, keyed "tree/node" then by figure.
     * The sums are filtered aggregates the builder cannot write, so they are raw SQL with no interpolated value:
     * played milliseconds and the figure's total, for each figure, from the sessions on each side of the purchase.
     *
     * @param  list<LegacyFigure>  $figures
     * @return array<string, array<string, array{before: float, after: float, characters: int}|null>>
     */
    private function impact(PageScope $scope, array $figures, int $min): array
    {
        $first = $this->ranks($scope)->where('r.rank', '>=', 1)
            ->selectRaw('distinct on (r.character_id, r.tree_id, r.node_id) r.character_id, r.tree_id, r.node_id, r.at, r.why, r.old_rank')
            ->orderBy('r.character_id')->orderBy('r.tree_id')->orderBy('r.node_id')->orderBy('r.at');
        $bought = DB::query()->fromSub($first, 'f')->where('f.why', '<>', FactTable::LEGACY_BASELINE)->whereRaw('coalesce(f.old_rank, 0) = 0');
        $gold = DB::table('money_changes')->where('counted', true)->where('src', FactTable::MONEY_LINE)
            ->when($scope->ids !== null, fn (Builder $query) => $query->whereIn('ruleset_id', (array) $scope->ids))
            ->groupBy('character_id', 'session_start')->selectRaw('character_id, session_start, sum(earned) as earned');

        $rows = DB::query()->fromSub($bought, 'f')->join('characters as c', 'c.id', '=', 'f.character_id')
            ->join('sessions as s', fn ($join) => $join->on('s.character_id', '=', 'f.character_id')->where('s.counted', true))
            ->leftJoinSub($gold, 'g', fn ($join) => $join->on('g.character_id', '=', 's.character_id')->on('g.session_start', '=', 's.session_start'))
            ->when($scope->ids !== null, fn (Builder $query) => $query->whereIn('s.ruleset_id', (array) $scope->ids))
            ->whereRaw('(s.end_at <= f.at or s.start_at > f.at)')
            ->groupBy('f.tree_id', 'f.node_id', 'f.character_id')->groupByRaw('s.end_at <= f.at')
            ->selectRaw(
                'f.tree_id, f.node_id, f.character_id, (s.end_at <= f.at) as is_before, '
                .'sum(s.played_ms) filter (where s.xp_total is not null and s.xp_off is not true) as xp_ms, '
                .'sum(s.xp_total) filter (where s.xp_total is not null and s.xp_off is not true) as xp_n, '
                .'sum(s.played_ms) filter (where g.earned is not null and c.show_economy) as gold_ms, '
                .'sum(g.earned) filter (where g.earned is not null and c.show_economy) as gold_n, '
                .'sum(s.played_ms) filter (where s.deaths is not null) as deaths_ms, '
                .'sum(s.deaths) as deaths_n'
            )->get();

        $sums = [];
        foreach ($rows as $row) {
            foreach ($figures as $figure) {
                $column = $figure->column();
                $ms = (float) $row->{$column.'_ms'};
                if ($ms > 0) {
                    $sums[$row->tree_id.'/'.$row->node_id][$figure->value][$row->character_id][$row->is_before ? 'before' : 'after'] = [$ms, (float) $row->{$column.'_n'}];
                }
            }
        }

        $impact = [];
        foreach ($sums as $node => $byFigure) {
            foreach ($figures as $figure) {
                $impact[$node][$figure->value] = $this->read($figure, $byFigure[$figure->value] ?? [], $min);
            }
        }

        return $impact;
    }

    /**
     * The figure over the characters that have sessions on both sides, or null when fewer than `$min` do.
     *
     * @param  array<int, array{before?: array{float, float}, after?: array{float, float}}>  $characters
     * @return array{before: float, after: float, characters: int}|null
     */
    private function read(LegacyFigure $figure, array $characters, int $min): ?array
    {
        $before = [0.0, 0.0];
        $after = [0.0, 0.0];
        $both = 0;
        foreach ($characters as $sides) {
            if (! isset($sides['before'], $sides['after'])) {
                continue;
            }
            $both++;
            $before = [$before[0] + $sides['before'][0], $before[1] + $sides['before'][1]];
            $after = [$after[0] + $sides['after'][0], $after[1] + $sides['after'][1]];
        }

        return $both < max($min, 1) ? null : [
            'before' => $figure->value($before[1] / ($before[0] / self::MS_AN_HOUR)),
            'after' => $figure->value($after[1] / ($after[0] / self::MS_AN_HOUR)),
            'characters' => $both,
        ];
    }
}
