<?php

namespace App\Actions\Public;

use App\Models\Market;
use App\Models\MarketSource;
use App\Support\NameKind;
use App\Support\Rollup;
use App\Support\RollupRead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The "Azeroth today" facts of the front page (docs/DESIGN.md, Pages, `/`): six facts for each of two windows, the last 24
 * hours and the last 7 days. A fact the window has no data for is null. Every figure that counts characters is kept under
 * `config('scarlet.min_characters')`.
 */
class WorldPulse
{
    public const string DAY = 'day';

    public const string WEEK = 'week';

    /** The custom items of WoW Forever have ids above this. */
    public const int CUSTOM_ITEM_FROM = 270000;

    private const int MIN_QUANTITY = 10;

    private const int MIN_MEDIAN = 500;

    public function __construct(private readonly RollupRead $read) {}

    /**
     * @return array<string, array<string, array<string, mixed>|null>> window => fact => its figures, or null
     */
    public function handle(): array
    {
        $now = now();
        $windows = [self::DAY => $now->copy()->subHours(24), self::WEEK => $now->copy()->subDays(7)];
        $answer = [];
        foreach ($windows as $window => $since) {
            $answer[$window] = [
                'busiest' => $this->busiest($since),
                'deadliest' => $this->deadliest($since),
                'dungeon' => $this->dungeon($since),
                'mover' => $this->mover($since, $window === self::DAY),
                'item' => $this->item($since),
                'hardcore' => $this->hardcore($since),
            ];
        }

        return $answer;
    }

    /** @return array{id: int, name: string, seconds: float}|null */
    private function busiest(Carbon $since): ?array
    {
        $query = $this->read->from(Rollup::PlayHourlyRuleset, null)
            ->selectRaw('zone_id, (select z.name from zones z where z.id = zone_id) as zone, (sum(ms) / 1000.0)::float as seconds')
            ->where('bucket', '>=', $since)
            ->whereNotNull('zone_id')
            ->groupBy('zone_id')
            ->orderByRaw('sum(ms) desc')
            ->orderBy('zone_id')
            ->limit(1);
        $row = $this->read->rows($this->read->shown($query))[0] ?? null;

        return $row === null ? null : ['id' => (int) $row['zone_id'], 'name' => (string) ($row['zone'] ?? 'Zone '.$row['zone_id']), 'seconds' => (float) $row['seconds']];
    }

    /** @return array{id: int, name: string, deaths: int}|null */
    private function deadliest(Carbon $since): ?array
    {
        $row = DB::table('deaths')
            ->where('counted', true)
            ->where('at', '>=', $since)
            ->whereNotNull('zone_id')
            ->selectRaw('zone_id, (select z.name from zones z where z.id = zone_id) as zone, count(*) as deaths')
            ->groupBy('zone_id')
            ->havingRaw('count(distinct character_id) >= ?', [$this->threshold()])
            ->orderByRaw('count(*) desc')
            ->orderBy('zone_id')
            ->first();

        return $row === null ? null : ['id' => (int) $row->zone_id, 'name' => (string) ($row->zone ?? 'Zone '.$row->zone_id), 'deaths' => (int) $row->deaths];
    }

    /** @return array{instance: int, name: string, runs: int}|null */
    private function dungeon(Carbon $since): ?array
    {
        $row = DB::table('dungeon_runs')
            ->where('counted', true)
            ->where('continues_previous', false)
            ->where('at', '>=', $since)
            ->selectRaw('instance_id, coalesce(mode() within group (order by name), (select z.name from zones z where z.instance_id = dungeon_runs.instance_id order by z.id limit 1)) as name, count(*) as runs')
            ->groupBy('instance_id')
            ->havingRaw('count(distinct character_id) >= ?', [$this->threshold()])
            ->orderByRaw('count(*) desc')
            ->orderBy('instance_id')
            ->first();

        return $row === null ? null : ['instance' => (int) $row->instance_id, 'name' => (string) ($row->name ?? 'Dungeon '.$row->instance_id), 'runs' => (int) $row->runs];
    }

    /**
     * The item whose newest median in the window is furthest from the median it is measured against: its 7 day median
     * for the day window, its 30 day median for the week. Raw SQL because `distinct on` picks each market's newest row of
     * an item and has no builder form; every value is a binding.
     *
     * @return array{item: int, name: string, market: string, label: string, was: int, now: int, change: float, scanned_at: string, credit: string, href: string|null}|null
     */
    private function mover(Carbon $since, bool $short): ?array
    {
        $rows = DB::select(<<<'SQL'
            select r.*, abs(r.median - r.base)::float / r.base as change
            from (
                select distinct on (p.market_id, p.item_id) p.market_id, m.label, m.source, p.item_id, p.scanned_at, p.median, p.quantity,
                       case when ? then p.median_7d else p.median_30d end as base
                from market_price_days p
                join markets m on m.id = p.market_id
                where m.enabled and p.day >= ? and p.scanned_at >= ? and p.quantity >= ?
                order by p.market_id, p.item_id, p.scanned_at desc
            ) r
            where r.base >= ?
            order by abs(r.median - r.base)::float / r.base desc, r.item_id, r.market_id
            limit 1
            SQL, [$short, $since->toDateString(), $since, self::MIN_QUANTITY, self::MIN_MEDIAN]);
        $row = $rows[0] ?? null;
        if ($row === null || (int) $row->median === (int) $row->base) {
            return null;
        }
        $item = (int) $row->item_id;
        $name = $this->itemName($item);

        return [
            'item' => $item,
            'name' => $name,
            'market' => (string) $row->market_id,
            'label' => (string) $row->label,
            'was' => (int) $row->base,
            'now' => (int) $row->median,
            'change' => ((int) $row->median - (int) $row->base) / (int) $row->base,
            'scanned_at' => Carbon::parse((string) $row->scanned_at)->utc()->toIso8601ZuluString(),
            'credit' => MarketSource::from((string) $row->source)->credit(),
            'href' => (string) $row->source === MarketSource::Ahledger->value ? Market::itemPage($item, $name, (string) $row->market_id) : null,
        ];
    }

    /** @return array{id: int, name: string, first: string}|null */
    private function item(Carbon $since): ?array
    {
        $query = $this->read->from(Rollup::LootItemsDaily, null)
            ->selectRaw('item_id, min(bucket) as first_day')
            ->where('item_id', '>', self::CUSTOM_ITEM_FROM)
            ->groupBy('item_id')
            ->havingRaw('min(bucket) >= ?', [$since->copy()->startOfDay()])
            ->orderByRaw('min(bucket) desc')
            ->orderByDesc('item_id')
            ->limit(1);
        $row = $this->read->rows($this->read->shown($query))[0] ?? null;
        if ($row === null) {
            return null;
        }
        $id = (int) $row['item_id'];

        return ['id' => $id, 'name' => $this->itemName($id), 'first' => Carbon::parse((string) $row['first_day'])->utc()->toDateString()];
    }

    /**
     * The newest hardcore death of the window and how many there were, each death counted once as `/hardcore-deaths`
     * counts it. The notice names players who may not upload, so no name leaves this method. Raw SQL for `distinct on`.
     *
     * @return array{level: int|null, at: string, deaths: int}|null
     */
    private function hardcore(Carbon $since): ?array
    {
        $rows = DB::select(<<<'SQL'
            select died_level, at, count(*) over () as deaths
            from (
                select distinct on (coalesce(who, notice), died_level, date_trunc('minute', at)) died_level, at
                from hardcore_deaths
                where counted and at >= ? and coalesce(who, notice) is not null
                order by coalesce(who, notice), died_level, date_trunc('minute', at), at
            ) d
            order by at desc
            limit 1
            SQL, [$since]);
        $row = $rows[0] ?? null;

        return $row === null ? null : [
            'level' => $row->died_level === null ? null : (int) $row->died_level,
            'at' => Carbon::parse((string) $row->at)->utc()->toIso8601ZuluString(),
            'deaths' => (int) $row->deaths,
        ];
    }

    private function itemName(int $id): string
    {
        $name = NameKind::Item->topName('n.id')->where('n.id', $id)->value('n.name');

        return is_string($name) ? $name : 'Item '.$id;
    }

    private function threshold(): int
    {
        return $this->read->threshold(null);
    }
}
