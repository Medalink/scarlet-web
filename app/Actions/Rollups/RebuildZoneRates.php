<?php

namespace App\Actions\Rollups;

use App\Models\Character;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites `zone_rates_bracket`: the quartiles of the XP an hour that the plausible characters of each ruleset and class made in each zone, by ten-level
 * bracket, over the last {@see self::WINDOW_DAYS} days. A character counts in a zone and bracket over its counted play spans and XP gains there, and only
 * with {@see self::MIN_PLAYED_MS} played in it. The window keeps the nightly read to the recent chunks of both hypertables.
 * Raw SQL for the percentiles and the joins over the fact tables, with bindings for values.
 */
class RebuildZoneRates
{
    public const int MIN_PLAYED_MS = 900_000;

    public const int WINDOW_DAYS = 90;

    /** @return int rows written */
    public function handle(): int
    {
        return DB::transaction(function (): int {
            DB::table('zone_rates_bracket')->delete();

            return DB::affectingStatement(
                'with played as (select p.ruleset_id, c.class, (p.level / 10) * 10 as bracket, p.character_id, p.zone_id, sum(p.ms) as ms '
                .'from play_spans p join characters c on c.id = p.character_id '
                .'where p.at >= now() - make_interval(days => ?) '
                .'and p.counted and p.level is not null and p.zone_id is not null and c.plausibility = ? and c.class is not null '
                .'group by p.ruleset_id, c.class, (p.level / 10) * 10, p.character_id, p.zone_id having sum(p.ms) >= ?), '
                .'gained as (select ruleset_id, character_id, zone_id, (level / 10) * 10 as bracket, sum(amount) as xp '
                .'from xp_gains where at >= now() - make_interval(days => ?) and counted and level is not null and zone_id is not null '
                .'group by ruleset_id, character_id, zone_id, (level / 10) * 10), '
                .'per as (select p.ruleset_id, p.class, p.bracket, p.zone_id, coalesce(g.xp, 0) / (p.ms / 3600000.0) as value '
                .'from played p left join gained g on g.ruleset_id = p.ruleset_id and g.character_id = p.character_id and g.zone_id = p.zone_id and g.bracket = p.bracket) '
                .'insert into zone_rates_bracket (ruleset_id, class, bracket, zone_id, n, q1, median, q3, updated_at) '
                .'select ruleset_id, class, bracket, zone_id, count(*), '
                .'percentile_cont(0.25) within group (order by value), percentile_cont(0.5) within group (order by value), percentile_cont(0.75) within group (order by value), now() '
                .'from per group by ruleset_id, class, bracket, zone_id',
                [self::WINDOW_DAYS, Character::PLAUSIBLE, self::MIN_PLAYED_MS, self::WINDOW_DAYS],
            );
        });
    }
}
