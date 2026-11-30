<?php

namespace App\Support;

/**
 * The SQL pieces the reads of App\Actions\Earnings share. Each is a common table expression or a join source with named
 * bindings: `:chars` and `:since` from EarningsScope, `:ids` and `:copper` (the items' values) and `:rids` and
 * `:rcopper` (the reagents') from PriceBook. No value is ever part of the text.
 */
final class EarningsSql
{
    /** The gather attempts of the scope with the time each took (docs/DESIGN.md, Your professions): its seconds plus the wait since the previous attempt of its run ended. */
    public const string ATTEMPTS = <<<'SQL'
        attempts as (
            select s.kind, s.map, s.x / 100 as cx, s.y / 100 as cy, s.u, s.v, s.at, s.character_id,
                   coalesce(s.seconds, 0) + case when s.prev_at is not null and s.at - s.prev_at <= interval '10 minutes'
                       then greatest(0, extract(epoch from s.at - s.prev_end)) else 0 end as t
            from (
                select g.kind, g.map, g.x, g.y, g.u, g.v, g.at, g.character_id, g.seconds,
                       lag(g.at) over w as prev_at,
                       lag(g.at + make_interval(secs => coalesce(g.seconds, 0))) over w as prev_end
                from gathers g
                where g.counted and g.character_id = any(:chars::bigint[])
                  and (:since::timestamptz is null or g.at >= :since::timestamptz - interval '10 minutes')
                window w as (partition by g.character_id, g.session_start, g.kind order by g.at)
            ) s
            where :since::timestamptz is null or s.at >= :since::timestamptz
        )
        SQL;

    /**
     * The attempt that produced a `gather_items` row aliased `i`, as the join `pr`: the last counted attempt of the same character and kind within 10
     * minutes before it. An item belongs to the period of `pr.at`, and to its own time only when `pr` is empty (docs/DESIGN.md, Your professions).
     */
    public const string PRODUCER = <<<'SQL'
        left join lateral (
            select g.at, g.map, g.x / 100 as cx, g.y / 100 as cy from gathers g
            where g.character_id = i.character_id and g.kind = i.kind and g.counted
              and g.at <= i.at and g.at >= i.at - interval '10 minutes'
            order by g.at desc limit 1
        ) pr on true
        SQL;

    /** The UTC day of a gathered item `i` with its producing attempt `pr` (see PRODUCER): the day its worth is priced on. */
    public const string GATHER_DAY = "(coalesce(pr.at, i.at) at time zone 'UTC')::date";

    /** The UTC day of a craft `c`: the day its worth and its reagents' cost are priced on. */
    public const string CRAFT_DAY = "(c.at at time zone 'UTC')::date";

    /** The book's items as the relation `p(item_id, day, copper, other)`, `copper` on the basis asked for and `other` on the other one. */
    public const string PRICES = 'unnest(:ids::bigint[], :days::date[], :copper::bigint[], :other::bigint[]) as p(item_id, day, copper, other)';

    /** The book's reagents as the relation `rp(item_id, day, copper, other)`, like PRICES. */
    public const string REAGENT_PRICES = 'unnest(:rids::bigint[], :rdays::date[], :rcopper::bigint[], :rother::bigint[]) as rp(item_id, day, copper, other)';

    /**
     * The crafts of the scope, one row each, with what they made worth and what their recipe's reagents cost on the basis
     * asked for and on the other one (`other_`). A recipe's cost on a day is null when any reagent has no value that day,
     * and a craft's worth is null when its item has none; `known` is false for a craft with no recipe or none on record,
     * and `costed` is true when both numbers exist, so the craft has a profit (docs/DESIGN.md, Your professions).
     */
    public const string CRAFTED = <<<'SQL'
        recipe_cost as (
            select d.recipe_id, d.day,
                   case when count(*) filter (where rp.copper is null) = 0 then sum(r.quantity * rp.copper)::bigint end as cost,
                   case when count(*) filter (where rp.other is null) = 0 then sum(r.quantity * rp.other)::bigint end as other_cost
            from (
                select distinct c.recipe_id,
        SQL.' '.self::CRAFT_DAY.<<<'SQL'

             as day
                from crafts c
                where c.counted and c.recipe_id is not null and c.character_id = any(:chars::bigint[])
                  and (:since::timestamptz is null or c.at >= :since::timestamptz)
            ) d
            join recipe_reagents r on r.recipe_spell_id = d.recipe_id
            left join
        SQL.' '.self::REAGENT_PRICES.<<<'SQL'

             on rp.item_id = r.item_id and rp.day = d.day
            group by d.recipe_id, d.day
        ),
        crafted as (
            select c.at, c.character_id, c.profession_id, c.item_id, c.recipe_id, coalesce(c.skill_up, false) as skill_up,
                   coalesce(c.quantity, 1) as qty,
                   coalesce(c.quantity, 1) * p.copper as worth, coalesce(c.quantity, 1) * p.other as other_worth,
                   rc.cost, rc.other_cost, rc.recipe_id is not null as known,
                   rc.cost is not null and p.copper is not null as costed,
                   rc.other_cost is not null and p.other is not null as other_costed
            from crafts c
            left join
        SQL.' '.self::PRICES.' on p.item_id = c.item_id and p.day = '.self::CRAFT_DAY.<<<'SQL'

            left join recipe_cost rc on rc.recipe_id = c.recipe_id and rc.day =
        SQL.' '.self::CRAFT_DAY.<<<'SQL'

            where c.counted and c.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
        )
        SQL;
}
