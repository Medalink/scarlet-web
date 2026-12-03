<?php

namespace App\Actions\Earnings;

use App\Actions\Market\ShowMarketCredit;
use App\Actions\Public\ItemValues;
use App\Models\Market;
use App\Models\MarketSource;
use App\Support\ItemValueSource;
use App\Support\MarketScans;
use App\Support\PackedAnswer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BuildInstallMarket
{
    private const int CHUNK = 5000;

    private const int KEPT_SECONDS = 86400;

    public function __construct(private readonly ItemValues $values, private readonly VendorAsks $asks, private readonly ShowMarketCredit $credit) {}

    /** The cache key of the one gzipped table (`PackedAnswer`) this action keeps. */
    public const string KEY = 'market-table';

    /** The lock a read that finds the table missing builds it under, so one request builds it and the others wait. */
    public const string LOCK = 'market-table-build';

    /** How long the build lock lasts, and how long a read waits for another build to finish. */
    public const int LOCK_SECONDS = 120;

    public const int WAIT_SECONDS = 60;

    /** The cache key of what the kept table was built from (`MarketScans::fingerprint()`), read before the build so a scan that lands during it is built next time. */
    public const string BUILT = 'market-table-built';

    /**
     * The whole market table as the JSON body the app reads (docs/DESIGN.md, The market table), kept gzipped under
     * `KEY` in place of the table before it. `SettleMarkets` calls it once after a run that changed what it is built from.
     */
    public function handle(): string
    {
        $fingerprint = MarketScans::fingerprint();
        $scans = $this->scans();
        $body = json_encode([
            'scanned_at' => $scans === [] ? null : Carbon::parse(max($scans))->utc()->toIso8601ZuluString(),
            ...$this->credit->handle(volumes: true),
            'items' => $this->items(),
            'recipes' => $this->recipes(),
        ], JSON_THROW_ON_ERROR);
        $packed = PackedAnswer::pack($body);
        if ($packed === null) {
            Cache::forget(self::KEY);
            Cache::forget(self::BUILT);

            return $body;
        }
        Cache::put(self::KEY, $packed, self::KEPT_SECONDS);
        Cache::put(self::BUILT, $fingerprint, self::KEPT_SECONDS);

        return $body;
    }

    /** @return array<string, string> the scan time of each enabled market that has one, by market id */
    private function scans(): array
    {
        /** @var array<string, string> */
        return Market::query()->where('enabled', true)->whereNotNull('scanned_at')->orderBy('id')->pluck('scanned_at', 'id')
            ->map(fn (Carbon $at): string => $at->utc()->toIso8601ZuluString())->all();
    }

    /** @return list<array{int, int, int|null, int, int}> */
    private function items(): array
    {
        $sold = $this->sold();
        $rows = [];
        foreach (array_chunk($this->ids(), self::CHUNK) as $ids) {
            $worth = $this->values->handle($ids)['values'];
            $asks = $this->asks->handle($ids);
            $sells = DB::table('items')->whereIn('item_id', $ids)->pluck('sell_price', 'item_id');
            foreach ($ids as $id) {
                $row = [
                    $id,
                    ($worth[$id]['from'] ?? null) === ItemValueSource::Market->value ? $worth[$id]['copper'] : 0,
                    $sold[$id] ?? null,
                    (int) ($sells[$id] ?? 0),
                    $asks[$id] ?? 0,
                ];
                if ($row[1] > 0 || ($row[2] ?? 0) > 0 || $row[3] > 0 || $row[4] > 0) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * Every item that has a price in a market of the last week, a sale price or a vendor ask, lowest id first.
     *
     * @return list<int>
     */
    private function ids(): array
    {
        $priced = DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('m.enabled', true)->where('p.day', '>=', now()->subDays(ItemValues::FRESH_DAYS)->toDateString())->select('p.item_id');
        $ids = DB::table('items')->where('sell_price', '>', 0)->select('item_id')
            ->union(DB::table('vendor_prices')->where('copper', '>', 0)->select('item_id'))
            ->union($priced);

        return array_values(array_map('intval', DB::query()->fromSub($ids, 'u')->orderBy('item_id')->pluck('item_id')->all()));
    }

    /**
     * Units sold a day times ten, summed over each pulled AHledger market's newest row of the week that has a figure,
     * whichever source prices the cell: only AHledger counts sales. Raw select: `distinct on` has no builder method.
     *
     * @return array<int, int>
     */
    private function sold(): array
    {
        $newest = DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id')
            ->selectRaw('distinct on (p.market_id, p.item_id) p.item_id, p.sold_x10')
            ->where('m.source', MarketSource::Ahledger->value)->where('m.pulled', true)->whereNotNull('p.sold_x10')
            ->where('p.day', '>=', now()->subDays(ItemValues::FRESH_DAYS)->toDateString())
            ->orderBy('p.market_id')->orderBy('p.item_id')->orderByDesc('p.day');
        $sold = [];
        foreach (DB::query()->fromSub($newest, 'n')->selectRaw('item_id, sum(sold_x10) as sold')->groupBy('item_id')->get() as $row) {
            $sold[(int) $row->item_id] = (int) $row->sold;
        }

        return $sold;
    }

    /** @return list<array{int, int, int, list<array{int, int}>}> */
    private function recipes(): array
    {
        $reagents = [];
        foreach (DB::table('recipe_reagents')->orderBy('recipe_spell_id')->orderBy('item_id')->get(['recipe_spell_id', 'item_id', 'quantity']) as $row) {
            $reagents[(int) $row->recipe_spell_id][] = [(int) $row->item_id, (int) $row->quantity];
        }
        $recipes = [];
        foreach (DB::table('recipes')->whereNotNull('output_item_id')->orderBy('recipe_spell_id')->get(['recipe_spell_id', 'output_item_id', 'min_quantity']) as $row) {
            $recipes[] = [(int) $row->recipe_spell_id, (int) $row->output_item_id, max(1, (int) ($row->min_quantity ?? 1)), $reagents[(int) $row->recipe_spell_id] ?? []];
        }

        return $recipes;
    }
}
