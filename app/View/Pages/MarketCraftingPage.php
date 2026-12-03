<?php

namespace App\View\Pages;

use App\Actions\Market\CraftingMatrix;
use App\Support\CraftingSort;
use App\Support\Cursor;
use App\View\Format;
use Illuminate\Support\HtmlString;

/** The data of the crafting matrix (docs/comps/market-crafting.html) from the answer of App\Actions\Market\CraftingMatrix. */
final class MarketCraftingPage
{
    public const string PATH = '/market/crafting';

    private const int SPARK_WIDTH = 80;

    private const int SPARK_HEIGHT = 18;

    /**
     * @param  array{rows: list<array<string, mixed>>, more: bool, total: int, costed: int, profitable: int, best: int|null, scanned_at: string|null}  $matrix
     * @return array<string, mixed>
     */
    public static function from(CraftingSort $sort, array $matrix, int $offset, int $limit, bool $own = false, bool $signedIn = false): array
    {
        $rows = $matrix['rows'];
        $shown = count($rows);
        $params = self::params($sort, $limit, $own);
        $empty = $own ? 'None of your characters has crafted a recipe yet.' : 'No recipe is recorded yet.';

        return [
            'scopes' => $signedIn ? [
                ['label' => 'All recipes', 'href' => self::url(self::params($sort, $limit, false)), 'on' => ! $own],
                ['label' => 'Recipes my characters crafted', 'href' => self::url(self::params($sort, $limit, true)), 'on' => $own],
            ] : null,
            'sub' => $matrix['total'] === 0
                ? 'Output price minus reagent cost for each recipe.'
                : 'Output price minus reagent cost for '.Format::count($matrix['total'], 'recipe').($own ? ' your characters have crafted' : '').', '.Format::number($matrix['costed']).' costed.',
            'figures' => $matrix['total'] === 0 ? [] : [
                ['label' => 'Recipes', 'value' => Format::number($matrix['total'])],
                ['label' => 'Costed', 'value' => Format::number($matrix['costed'])],
                ['label' => 'In profit', 'value' => Format::number($matrix['profitable'])],
                ['label' => 'Best profit', 'value' => $matrix['best'] === null ? self::none() : Format::money($matrix['best'])],
            ],
            'columns' => self::columns($sort, $limit, $own),
            'rows' => array_map(fn (array $row, int $i): array => self::row($row, $offset + $i + 1), $rows, array_keys($rows)),
            'prev' => $offset > 0 ? self::url([...$params, 'cursor' => $offset - $limit > 0 ? Cursor::encode($offset - $limit) : null]) : null,
            'next' => $matrix['more'] ? self::url([...$params, 'cursor' => Cursor::encode($offset + $limit)]) : null,
            'step' => $limit,
            'range' => $shown === 0 ? '' : ($offset + 1).' to '.($offset + $shown).' of '.Format::number($matrix['total']),
            'credit' => MarketCredit::line($matrix['scanned_at'], history: true),
            'empty' => $empty,
            'days' => CraftingMatrix::TREND_DAYS,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function columns(CraftingSort $sort, int $limit, bool $own): array
    {
        $sorted = fn (CraftingSort $by): array => [
            'label' => $by->label(), 'numeric' => true, 'href' => self::url(self::params($by, $limit, $own)), 'on' => $sort === $by,
        ];

        return [
            ['label' => '#', 'class' => 'rk'], ['label' => 'Recipe'], ['label' => 'Makes'], ['label' => 'Worth', 'numeric' => true], ['label' => 'Cost', 'numeric' => true],
            $sorted(CraftingSort::Profit), $sorted(CraftingSort::Margin), $sorted(CraftingSort::Volume),
            ['label' => CraftingMatrix::TREND_DAYS.' days', 'numeric' => true],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function row(array $row, int $rank): array
    {
        $none = self::none();
        $profit = $row['profit'];
        $margin = $row['margin'];

        return ['cells' => [
            ['text' => (string) $rank, 'class' => 'rk'],
            ['text' => $row['recipe_name'], 'href' => '/spells/'.$row['recipe']],
            ['text' => ($row['quantity'] > 1 ? $row['quantity'].' × ' : '').$row['item_name'], 'href' => '/items/'.$row['item']],
            ['text' => $row['worth'] === null ? $none : Format::money($row['worth'])],
            ['text' => $row['cost'] === null ? $none : Format::money($row['cost'])],
            ['text' => $profit === null ? $none : Format::money($profit, true)],
            ['text' => $margin === null ? $none : ($margin < 0 ? '−' : '').Format::number(abs($margin)).'%'],
            ['text' => $row['volume'] === null ? $none : Format::number($row['volume'], 1)],
            ['text' => self::line($row['trend'])],
        ]];
    }

    private static function none(): HtmlString
    {
        return new HtmlString('<span class="mut">–</span>');
    }

    /**
     * The 7 day line of an output's price: a run of days with a price is one line, a day with none is a gap, and the newest
     * price has a dot. An output no market priced has no line.
     *
     * @param  list<int|null>  $values
     */
    private static function line(array $values): HtmlString|string
    {
        $known = array_values(array_filter($values, fn (?int $value): bool => $value !== null));
        if ($known === []) {
            return '';
        }
        $low = min($known);
        $span = max(1, max($known) - $low);
        $last = count($values) - 1;
        $runs = [];
        $run = [];
        $newest = null;
        foreach ($values as $at => $value) {
            if ($value === null) {
                $runs[] = $run;
                $run = [];

                continue;
            }
            $point = [3 + $at / $last * (self::SPARK_WIDTH - 6), (self::SPARK_HEIGHT - 3) - ($value - $low) / $span * (self::SPARK_HEIGHT - 6)];
            $run[] = $point;
            $newest = $point;
        }
        $runs[] = $run;
        $marks = '';
        foreach ($runs as $points) {
            if (count($points) > 1) {
                $marks .= '<polyline points="'.implode(' ', array_map(fn (array $p): string => round($p[0], 1).','.round($p[1], 1), $points)).'" fill="none" stroke="rgba(255,255,255,0.55)" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/>';
            }
        }
        $label = 'Output price on each of the last '.count($values).' days, '.Format::moneyText($known[0]).' to '.Format::moneyText($known[count($known) - 1]);

        return new HtmlString('<svg class="sc-spark" viewBox="0 0 '.self::SPARK_WIDTH.' '.self::SPARK_HEIGHT.'" width="'.self::SPARK_WIDTH.'" height="'.self::SPARK_HEIGHT.'" role="img" aria-label="'.e($label).'">'.$marks.'<circle cx="'.round($newest[0] ?? 0, 1).'" cy="'.round($newest[1] ?? 0, 1).'" r="2.2" fill="#ff2d55"/></svg>');
    }

    /** @return array<string, string|null> */
    private static function params(CraftingSort $sort, int $limit, bool $own): array
    {
        return [
            'scope' => $own ? 'mine' : null,
            'sort' => $sort === CraftingSort::Profit ? null : $sort->value,
            'limit' => $limit === CraftingMatrix::DEFAULT_LIMIT ? null : (string) $limit,
        ];
    }

    /** @param  array<string, string|null>  $params */
    private static function url(array $params): string
    {
        $params = array_filter($params, fn (mixed $value): bool => $value !== null);

        return self::PATH.($params === [] ? '' : '?'.http_build_query($params));
    }
}
