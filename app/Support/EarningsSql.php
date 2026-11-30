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

    /**
     * The crafts of the scope, one row each, with what they made worth and what their recipe's reagents cost. A recipe's
     * cost is null when any reagent has no value, and a craft's worth is null when its item has none; `known` is false for a
     * craft with no recipe or none on record, and `costed` is true when both numbers exist, so the craft has a profit
     * (docs/DESIGN.md, Your professions).
     */
    public const string CRAFTED = <<<'SQL'
        recipe_cost as (
            select r.recipe_spell_id as recipe_id,
                   case when count(*) filter (where rp.copper is null) = 0 then sum(r.quantity * rp.copper)::bigint end as cost
            from recipe_reagents r
            left join unnest(:rids::bigint[], :rcopper::bigint[]) as rp(item_id, copper) on rp.item_id = r.item_id
            where r.recipe_spell_id in (
                select c.recipe_id from crafts c
                where c.counted and c.recipe_id is not null and c.character_id = any(:chars::bigint[])
                  and (:since::timestamptz is null or c.at >= :since::timestamptz)
            )
            group by 1
        ),
        crafted as (
            select c.at, c.character_id, c.profession_id, c.item_id, c.recipe_id, coalesce(c.skill_up, false) as skill_up,
                   coalesce(c.quantity, 1) as qty,
                   coalesce(c.quantity, 1) * p.copper as worth,
                   rc.cost, rc.recipe_id is not null as known, rc.cost is not null and p.copper is not null as costed
            from crafts c
            left join unnest(:ids::bigint[], :copper::bigint[]) as p(item_id, copper) on p.item_id = c.item_id
            left join recipe_cost rc on rc.recipe_id = c.recipe_id
            where c.counted and c.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
        )
        SQL;
}
