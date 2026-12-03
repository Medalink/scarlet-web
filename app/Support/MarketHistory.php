<?php

namespace App\Support;

use App\Models\MarketSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which market's rows answer a past day of a cell (docs/DESIGN.md, Imported market prices): the enabled market's when it
 * has that day, else the cell's AHledger market's, the one scanned last when the cell has more than one. A day is one
 * source's rows for a cell, so a cell that switched to Blizzard keeps its older days and a price is never a mix of two
 * sources. An enabled AHledger market has every day by definition; an enabled Blizzard market has the days
 * `bnet_market_days` lists. Readers of a price now keep to the enabled market.
 *
 * `CONDITION` reads the aliases `p` (`market_price_days`) and `m` (`markets`) and takes `bindings()`, which chooses each
 * cell's fallback once, so the condition reads no other market row.
 */
final class MarketHistory
{
    public const string CONDITION = '(
        (m.enabled and (m.source = ? or exists (select 1 from bnet_market_days c where c.market_id = m.id and c.day = p.day)))
        or exists (
            select 1 from unnest(?::text[], ?::text[]) f(fallback, active)
            where f.fallback = m.id and not exists (select 1 from bnet_market_days c where c.market_id = f.active and c.day = p.day)
        )
    )';

    /** @return list<string> */
    public static function bindings(): array
    {
        $fallbacks = self::fallbacks();

        return [MarketSource::Ahledger->value, self::textArray(array_map(strval(...), array_keys($fallbacks))), self::textArray(array_values($fallbacks))];
    }

    /** The rows of `market_price_days as p` joined to `markets as m` that answer their day. */
    public static function apply(Builder $query): Builder
    {
        return $query->whereRaw(self::CONDITION, self::bindings());
    }

    /**
     * Every market whose rows answer some day: the enabled markets and the fallback of each cell whose enabled market
     * is not AHledger's.
     *
     * @return list<string>
     */
    public static function markets(): array
    {
        $enabled = DB::table('markets')->where('enabled', true)->orderBy('id')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        return array_values(array_unique([...$enabled, ...array_map(strval(...), array_keys(self::fallbacks()))]));
    }

    /**
     * For each cell whose enabled market is not AHledger's, its AHledger market scanned last and the enabled market.
     *
     * @return array<string, string> the enabled market's id, by the fallback's id
     */
    private static function fallbacks(): array
    {
        $ahledger = MarketSource::Ahledger->value;

        return DB::table('markets as e')
            ->join('markets as a', fn ($join) => $join->on('a.ruleset', '=', 'e.ruleset')->on('a.faction', '=', 'e.faction')->on('a.region', '=', 'e.region'))
            ->where('a.source', $ahledger)->where('a.enabled', false)
            ->where('e.enabled', true)->where('e.source', '<>', $ahledger)
            ->distinct(['a.ruleset', 'a.faction', 'a.region'])
            ->orderBy('a.ruleset')->orderBy('a.faction')->orderBy('a.region')->orderByRaw('a.scanned_at desc nulls last')->orderBy('a.id')
            ->select(['a.id as fallback', 'e.id as active'])
            ->pluck('active', 'fallback')
            ->mapWithKeys(fn (mixed $active, mixed $fallback): array => [(string) $fallback => (string) $active])
            ->all();
    }

    /** @param  list<string>  $values */
    private static function textArray(array $values): string
    {
        return '{'.implode(',', array_map(fn (string $value): string => '"'.addcslashes($value, '"\\').'"', $values)).'}';
    }
}
