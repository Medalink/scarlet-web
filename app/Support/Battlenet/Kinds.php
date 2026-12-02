<?php

namespace App\Support\Battlenet;

use App\Models\RulesetKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;

/**
 * The kind Blizzard names for the characters of a query: the profile read of the name (`bnet_characters.ruleset_id`),
 * else the profile of its claim (`character_claims.profile`, which holds the ruleset when Blizzard's account list gave
 * one). It is the only place SQL reads the two.
 */
final class Kinds
{
    /** Left joins a query over the `$characters` table to the two sources, as `bnet_kind` and `claim_kind`. */
    public static function join(Builder $query, string $characters): Builder
    {
        return $query
            ->leftJoin('bnet_characters as bnet_kind', fn (JoinClause $join) => $join
                ->on('bnet_kind.name_key', '=', "{$characters}.name_key")
                ->where('bnet_kind.region', '=', (string) config('scarlet.battlenet.region')))
            ->leftJoin('character_claims as claim_kind', 'claim_kind.name_key', '=', "{$characters}.name_key");
    }

    /**
     * The kind of a joined row, null when neither source names one, named `$alias` when given.
     *
     * @param  literal-string|null  $alias
     * @return Expression<literal-string>
     */
    public static function named(?string $alias = null): Expression
    {
        return new Expression($alias === null ? self::sql() : self::sql().' as '.$alias);
    }

    /**
     * The kind of a joined row of `$characters` and `$realms`: declared, then Blizzard's, then the realm's.
     *
     * @param  literal-string  $characters
     * @param  literal-string  $realms
     * @return Expression<literal-string&non-falsy-string>
     */
    public static function resolved(string $characters, string $realms): Expression
    {
        return new Expression("coalesce({$characters}.declared_kind, ".self::sql().", {$realms}.kind)");
    }

    /** @return literal-string */
    private static function sql(): string
    {
        return 'coalesce('.RulesetKind::battlenetSql('bnet_kind.ruleset_id').', '.RulesetKind::battlenetSql("claim_kind.profile #>> '{ruleset,id}'").')';
    }
}
