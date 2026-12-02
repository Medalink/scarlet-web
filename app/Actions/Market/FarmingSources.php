<?php

namespace App\Actions\Market;

use App\Support\FarmingFilter;
use App\Support\GameObjects;
use Illuminate\Support\Facades\DB;

class FarmingSources
{
    /** The longest a window is credited: the seconds since the same character's previous window. */
    public const int WINDOW_SECONDS = 120;

    /** The days of loot the board reads. */
    public const int DAYS = 30;

    /** A source is ranked from this many windows. */
    public const int MIN_WINDOWS = 10;

    /** A source is ranked from this many seconds of credited time. */
    public const int MIN_SECONDS = 600;

    /** A source is ranked from this many sessions (a character and a session start). */
    public const int MIN_SESSIONS = 3;

    /** The key of the totals over every kind of source. */
    public const string ALL = 'all';

    /**
     * The solo reads of the last 30 UTC days that the filters leave, with the seconds each is credited. The lag runs over
     * every solo window of a character's session before a filter drops any, so a filtered window keeps the time it took. A
     * window is a loot, skin, herb or ore read of a creature or object, or a fishing read, counted, not personal loot and not
     * a group's (group size 0 or 1). Its first read of a corpse or object counts, and so does every strike of an herb or a
     * vein (`first_read` is false for the second). Raw SQL for the window function and the named reads.
     */
    private const string WINDOWS = <<<'SQL'
        with p as (
            select cast(:since as timestamptz) as since
        ), base as (
            select o.character_id, o.session_start, o.at, o.ruleset_id, o.level, o.zone_id, o.source_kind, o.source_id, o.read,
                   case when lag(o.at) over walk is null then null else least(:window_seconds, extract(epoch from o.at - lag(o.at) over walk)) end as secs
            from loot_opens o
            where o.at >= (select since from p) and o.counted and (o.first_read is not false or o.read in ('herb', 'ore'))
              and o.loot_rule <> 'personal' and (o.group_size is null or o.group_size <= 1)
              and (o.read = 'fish' or (o.read in ('loot', 'skin', 'herb', 'ore') and o.source_kind in ('c', 'g') and o.source_id is not null and o.source_id <> :bobber))
            window walk as (partition by o.character_id, o.session_start order by o.at)
        ), w as materialized (
            select b.*, coalesce(b.secs, 0) as s
            from base b
            join characters c on c.id = b.character_id
            where b.ruleset_id = any(coalesce(cast(:rulesets as int[]), array[b.ruleset_id]))
              and coalesce(b.level, 0) between :level_from and :level_to
              and c.faction is not distinct from coalesce(cast(:faction as text), c.faction)
        )
        SQL;

    /**
     * Each source of every kind with its windows, credited seconds, sessions and characters, the levels of its looters, the zone
     * with most of its windows and the items its windows held, one row for each source and item. A source under the minimums is
     * left out. A window counts for its creature, object or fishing zone and, unless it is fishing, for its zone. The totals of
     * every kind and of all of them are worked out from the same windows.
     */
    private const string SOURCES = <<<'SQL'
        , s as materialized (
            select k.kind, k.id, w.*
            from w
            cross join lateral (values
                (case when w.read = 'fish' then 'fishing' when w.source_kind = 'c' then 'creature' else 'object' end, case when w.read = 'fish' then w.zone_id else w.source_id end),
                (case when w.read = 'fish' then null else 'zone' end, w.zone_id)
            ) as k(kind, id)
            where k.kind is not null and k.id is not null
        ), src as materialized (
            select kind, id, count(*) as windows, sum(s) as seconds, count(distinct (character_id, session_start)) as sessions,
                   count(distinct character_id) as characters, min(level) as level_min, max(level) as level_max,
                   mode() within group (order by zone_id) as zone_id
            from s
            group by kind, id
            having count(*) >= :min_windows and sum(s) >= :min_seconds
               and count(distinct (character_id, session_start)) >= :min_sessions and count(distinct character_id) >= :min_characters
        ), wd as materialized (
            select w.character_id, w.session_start, w.read, w.zone_id, w.source_kind, w.source_id, d.item_id, d.quantity
            from w
            join loot_drops d on d.character_id = w.character_id and d.session_start = w.session_start and d.at = w.at
                and d.source_kind is not distinct from w.source_kind and d.source_id is not distinct from w.source_id
            where d.at >= (select since from p) and d.counted and d.via = 'window' and (d.first_read is not false or w.read in ('herb', 'ore'))
        ), qty as (
            select k.kind, k.id, wd.item_id, sum(wd.quantity) as quantity
            from wd
            cross join lateral (values
                (case when wd.read = 'fish' then 'fishing' when wd.source_kind = 'c' then 'creature' else 'object' end, case when wd.read = 'fish' then wd.zone_id else wd.source_id end),
                (case when wd.read = 'fish' then null else 'zone' end, wd.zone_id)
            ) as k(kind, id)
            join src on src.kind = k.kind and src.id = k.id
            group by k.kind, k.id, wd.item_id
        ), tot as (
            select 'all' as kind, count(*) as windows, coalesce(sum(s), 0) as seconds, count(distinct character_id) as characters,
                   to_char(min(at) at time zone 'UTC', 'YYYY-MM-DD') as first_at, to_char(max(at) at time zone 'UTC', 'YYYY-MM-DD') as last_at
            from w
            union all
            select kind, count(*), coalesce(sum(s), 0), count(distinct character_id),
                   to_char(min(at) at time zone 'UTC', 'YYYY-MM-DD'), to_char(max(at) at time zone 'UTC', 'YYYY-MM-DD')
            from s
            group by kind
        )
        SQL;

    /** The sources with their items, and the totals of each kind and of all of them, in one statement: one scan of the windows serves both. */
    private const string READ = <<<'SQL'
        select 'source' as part, src.kind, src.id, src.windows, src.seconds, src.sessions, src.characters, src.level_min, src.level_max, src.zone_id,
               qty.item_id, qty.quantity, cast(null as text) as first_at, cast(null as text) as last_at
        from src
        left join qty on qty.kind = src.kind and qty.id = src.id
        union all
        select 'total', tot.kind, null, tot.windows, tot.seconds, null, tot.characters, null, null, null, null, null, tot.first_at, tot.last_at
        from tot
        SQL;

    /**
     * The sources of every kind that clear the minimums, one entry for each with its items, and the windows the filters leave for each
     * kind and for all of them (`ALL`): how many, the seconds credited, the characters and the first and last UTC day. A total made by
     * fewer than `max(1, scarlet.min_characters)` characters is null, as is the total of a kind with no window.
     *
     * @return array{sources: list<array{kind: string, id: int, windows: int, seconds: float, sessions: int, characters: int, level_min: int|null, level_max: int|null, zone_id: int|null, items: array<int, int>}>, totals: array<string, array{windows: int, seconds: float, characters: int, first_at: string, last_at: string}|null>}
     */
    public function handle(FarmingFilter $filter): array
    {
        $minimum = max(1, (int) config('scarlet.min_characters'));
        $bindings = [...$this->reading($filter), 'min_windows' => self::MIN_WINDOWS, 'min_seconds' => self::MIN_SECONDS, 'min_sessions' => self::MIN_SESSIONS, 'min_characters' => $minimum];
        $sources = [];
        $totals = [];
        foreach (DB::select(self::WINDOWS.self::SOURCES.self::READ, $bindings) as $row) {
            if ($row->part === 'total') {
                $totals[(string) $row->kind] = (int) $row->characters < $minimum || $row->first_at === null || $row->last_at === null ? null : [
                    'windows' => (int) $row->windows, 'seconds' => (float) $row->seconds, 'characters' => (int) $row->characters,
                    'first_at' => (string) $row->first_at, 'last_at' => (string) $row->last_at,
                ];

                continue;
            }
            $key = $row->kind.':'.$row->id;
            $sources[$key] ??= [
                'kind' => (string) $row->kind, 'id' => (int) $row->id, 'windows' => (int) $row->windows, 'seconds' => (float) $row->seconds,
                'sessions' => (int) $row->sessions, 'characters' => (int) $row->characters,
                'level_min' => $row->level_min === null ? null : (int) $row->level_min, 'level_max' => $row->level_max === null ? null : (int) $row->level_max,
                'zone_id' => $row->zone_id === null ? null : (int) $row->zone_id, 'items' => [],
            ];
            if ($row->item_id !== null) {
                $sources[$key]['items'][(int) $row->item_id] = (int) $row->quantity;
            }
        }

        return ['sources' => array_values($sources), 'totals' => $totals];
    }

    /** @return array<string, int|string|null> */
    private function reading(FarmingFilter $filter): array
    {
        $rulesets = $filter->rulesets();

        return [
            'since' => now('UTC')->startOfDay()->subDays(self::DAYS)->toDateTimeString(),
            'window_seconds' => self::WINDOW_SECONDS,
            'bobber' => GameObjects::FISHING_BOBBER,
            'rulesets' => $rulesets === null ? null : '{'.implode(',', $rulesets).'}',
            'level_from' => $filter->level?->lowest() ?? 0,
            'level_to' => $filter->level?->highest() ?? 32767,
            'faction' => $filter->faction?->stored(),
        ];
    }
}
