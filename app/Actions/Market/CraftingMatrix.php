<?php

namespace App\Actions\Market;

use App\Actions\Earnings\ReagentValues;
use App\Actions\Public\ItemValues;
use App\Actions\Public\ResolveNames;
use App\Support\CraftingSort;
use App\Support\MarketHistory;
use App\Support\NameKind;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CraftingMatrix
{
    /** Rows on a page when the request names no limit. */
    public const int DEFAULT_LIMIT = 50;

    /** The UTC days of the trend, today last. */
    public const int TREND_DAYS = 7;

    private const int CHUNK = 5000;

    public function __construct(
        private readonly ItemValues $values,
        private readonly ReagentValues $reagentValues,
        private readonly MarketVolumes $volumes,
        private readonly ResolveNames $names,
    ) {}

    /**
     * One page of the crafting matrix (docs/DESIGN.md, Market Atlas): every recipe with an output, its output worth by
     * `ItemValues` times the smallest quantity it makes, its reagents' cost by `ReagentValues`, profit, margin, the output's
     * volume a day and its trend over 7 UTC days. A recipe with no reagents on record, a reagent with no cost or an output with
     * no worth is uncosted: cost, profit and margin are null, and it sorts after every costed recipe. `$recipes` narrows the
     * matrix to those recipe spell ids. The whole matrix is kept for `scarlet.crafting_cache_seconds`, whatever the order or page.
     *
     * @param  list<int>|null  $recipes
     * @return array{rows: list<array<string, mixed>>, more: bool, total: int, costed: int, profitable: int, best: int|null, scanned_at: string|null}
     */
    public function handle(CraftingSort $sort, int $offset, int $limit, ?array $recipes = null): array
    {
        /** @var array{rows: list<array<string, mixed>>, scanned_at: string|null} $matrix */
        $matrix = Cache::remember(self::key(), (int) config('scarlet.crafting_cache_seconds'), fn (): array => $this->matrix());
        $rows = $matrix['rows'];
        if ($recipes !== null) {
            $own = array_flip($recipes);
            $rows = array_values(array_filter($rows, fn (array $row): bool => isset($own[$row['recipe']])));
        }
        $costed = array_filter($rows, fn (array $row): bool => $row['profit'] !== null);
        $profits = array_column($costed, 'profit');
        $rows = self::sorted($rows, $sort);
        $page = array_slice($rows, $offset, $limit + 1);

        return [
            'rows' => $this->named(array_slice($page, 0, $limit)),
            'more' => count($page) > $limit,
            'total' => count($rows),
            'costed' => count($costed),
            'profitable' => count(array_filter($profits, fn (int $profit): bool => $profit > 0)),
            'best' => $profits === [] ? null : max($profits),
            'scanned_at' => $matrix['scanned_at'],
        ];
    }

    private static function key(): string
    {
        return 'market-crafting';
    }

    /**
     * @return array{rows: list<array<string, mixed>>, scanned_at: string|null}
     */
    private function matrix(): array
    {
        $reagents = [];
        foreach (DB::table('recipe_reagents')->orderBy('recipe_spell_id')->orderBy('item_id')->get(['recipe_spell_id', 'item_id', 'quantity']) as $row) {
            $reagents[(int) $row->recipe_spell_id][] = ['item_id' => (int) $row->item_id, 'quantity' => (int) $row->quantity];
        }
        $recipes = DB::table('recipes')->whereNotNull('output_item_id')->orderBy('recipe_spell_id')->get(['recipe_spell_id', 'output_item_id', 'min_quantity']);

        $outputs = [];
        $needs = [];
        foreach ($recipes as $recipe) {
            $outputs[(int) $recipe->output_item_id] = (int) $recipe->output_item_id;
            foreach ($reagents[(int) $recipe->recipe_spell_id] ?? [] as $reagent) {
                $needs[$reagent['item_id']] = $reagent['item_id'];
            }
        }
        $outputs = array_values($outputs);
        $worth = [];
        $scanned = null;
        foreach (array_chunk($outputs, self::CHUNK) as $chunk) {
            $answer = $this->values->handle($chunk);
            $worth += $answer['values'];
            $scanned ??= $answer['scanned_at'];
        }
        $today = now('UTC')->toDateString();
        $cost = [];
        foreach (array_chunk(array_values($needs), self::CHUNK) as $chunk) {
            $cost += $this->reagentValues->handle(array_map(fn (int $id): array => [$id, $today], $chunk))['values'];
        }
        $sold = $this->volumes->handle($outputs);
        $trend = $this->trend($outputs);

        $rows = [];
        foreach ($recipes as $recipe) {
            $id = (int) $recipe->recipe_spell_id;
            $item = (int) $recipe->output_item_id;
            $quantity = max(1, (int) ($recipe->min_quantity ?? 1));
            $value = isset($worth[$item]) ? $worth[$item]['copper'] * $quantity : null;
            $inputs = array_map(fn (array $reagent): array => [...$reagent, 'copper' => $cost[$reagent['item_id']]['copper'] ?? null], $reagents[$id] ?? []);
            $total = $inputs === [] || in_array(null, array_column($inputs, 'copper'), true) ? null : array_sum(array_map(fn (array $input): int => $input['copper'] * $input['quantity'], $inputs));
            $costed = $value !== null && $total !== null && $total > 0;
            $rows[] = [
                'recipe' => $id,
                'item' => $item,
                'quantity' => $quantity,
                'worth' => $value,
                'cost' => $costed ? $total : null,
                'profit' => $costed ? $value - $total : null,
                'margin' => $costed ? round(($value - $total) / $total * 100, 1) : null,
                'volume' => isset($sold[$item]) ? $sold[$item] / 10 : null,
                'trend' => $trend[$item] ?? array_fill(0, self::TREND_DAYS, null),
                'reagents' => $inputs,
            ];
        }

        return ['rows' => $rows, 'scanned_at' => $scanned];
    }

    /**
     * The median market price of each item on each of the last 7 UTC days, today last: the median over the enabled
     * markets that priced it that day by the history rule (`MarketHistory`) of each market's median, null for a day none did. Raw select: `percentile_cont`
     * has no builder method.
     *
     * @param  list<int>  $ids
     * @return array<int, list<int|null>>
     */
    private function trend(array $ids): array
    {
        $days = [];
        for ($ago = self::TREND_DAYS - 1; $ago >= 0; $ago--) {
            $days[] = now('UTC')->subDays($ago)->toDateString();
        }
        $trend = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $rows = MarketHistory::apply(DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id'))
                ->where('p.median', '>', 0)->whereIn('p.item_id', $chunk)->where('p.day', '>=', $days[0])
                ->selectRaw('p.item_id, p.day::date as day, percentile_cont(0.5) within group (order by p.median) as copper')
                ->groupBy('p.item_id', 'day')->get();
            foreach ($rows as $row) {
                $at = array_search((string) $row->day, $days, true);
                if ($at === false) {
                    continue;
                }
                $trend[(int) $row->item_id] ??= array_fill(0, self::TREND_DAYS, null);
                $trend[(int) $row->item_id][$at] = (int) round((float) $row->copper);
            }
        }

        return array_map(array_values(...), $trend);
    }

    /**
     * Best first under the sort, ties by recipe id, an uncosted recipe after every costed one, an unknown figure last.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sorted(array $rows, CraftingSort $sort): array
    {
        $column = match ($sort) {
            CraftingSort::Profit => 'profit',
            CraftingSort::Margin => 'margin',
            CraftingSort::Volume => 'volume',
        };
        $key = fn (array $row): array => [$row['profit'] === null ? 1 : 0, -($row[$column] ?? -INF), $row['recipe']];
        usort($rows, fn (array $a, array $b): int => $key($a) <=> $key($b));

        return $rows;
    }

    /**
     * The page's rows with the names of their recipes, outputs and reagents, and the page each links to.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function named(array $rows): array
    {
        $recipes = $this->names->handle(NameKind::Spell, array_map(fn (array $row): int => $row['recipe'], $rows));
        $items = [];
        foreach ($rows as $row) {
            $items[] = $row['item'];
            foreach ($row['reagents'] as $reagent) {
                $items[] = $reagent['item_id'];
            }
        }
        $items = $this->names->handle(NameKind::Item, $items);

        return array_map(fn (array $row): array => [
            ...$row,
            'recipe_name' => $recipes[$row['recipe']] ?? 'Spell '.$row['recipe'],
            'item_name' => $items[$row['item']] ?? 'Item '.$row['item'],
            'reagents' => array_map(fn (array $reagent): array => [...$reagent, 'name' => $items[$reagent['item_id']] ?? 'Item '.$reagent['item_id']], $row['reagents']),
        ], $rows);
    }
}
