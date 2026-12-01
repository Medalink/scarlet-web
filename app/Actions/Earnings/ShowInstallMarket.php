<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Models\Market;
use App\Support\PackedAnswer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ShowInstallMarket
{
    /** A market's newest row older than this is left out, as `ItemValues` leaves it out. */
    private const int FRESH_DAYS = 7;

    private const int CHUNK = 5000;

    private const int KEPT_SECONDS = 21600;

    public function __construct(private readonly ItemValues $values, private readonly VendorAsks $asks) {}

    /**
     * The whole market table as the JSON body the app reads (docs/DESIGN.md, The market table), built once for each
     * price pull and kept gzipped under a key of the enabled markets' scan times.
     */
    public function handle(): string
    {
        $scans = $this->scans();
        $key = self::key($scans);
        $kept = PackedAnswer::unpack(Cache::get($key));
        if ($kept !== null) {
            return $kept;
        }
        $body = json_encode([
            'scanned_at' => $scans === [] ? null : Carbon::parse(max($scans))->utc()->toIso8601ZuluString(),
            'credit' => ['name' => Market::CREDIT, 'url' => Market::SITE],
            'items' => $this->items(),
            'recipes' => $this->recipes(),
        ], JSON_THROW_ON_ERROR);
        $packed = PackedAnswer::pack($body);
        if ($packed !== null) {
            Cache::put($key, $packed, self::KEPT_SECONDS);
        }

        return $body;
    }

    /** @return array<string, string> the scan time of each enabled market that has one, by market id */
    private function scans(): array
    {
        /** @var array<string, string> */
        return Market::query()->where('enabled', true)->whereNotNull('scanned_at')->orderBy('id')->pluck('scanned_at', 'id')
            ->map(fn (Carbon $at): string => $at->utc()->toIso8601ZuluString())->all();
    }

    /**
     * @param  array<string, string>  $scans
     */
    private static function key(array $scans): string
    {
        return 'market-table:'.sha1(json_encode($scans, JSON_THROW_ON_ERROR));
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
                    ($worth[$id]['from'] ?? null) === 'market' ? $worth[$id]['copper'] : 0,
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
            ->where('m.enabled', true)->where('p.day', '>=', now()->subDays(self::FRESH_DAYS)->toDateString())->select('p.item_id');
        $ids = DB::table('items')->where('sell_price', '>', 0)->select('item_id')
            ->union(DB::table('vendor_prices')->where('copper', '>', 0)->select('item_id'))
            ->union($priced);

        return array_values(array_map('intval', DB::query()->fromSub($ids, 'u')->orderBy('item_id')->pluck('item_id')->all()));
    }

    /**
     * Units sold a day times ten, summed over each enabled market's newest row of the week that has a figure. Raw
     * select: `distinct on` has no builder method.
     *
     * @return array<int, int>
     */
    private function sold(): array
    {
        $newest = DB::table('market_price_days as p')->join('markets as m', 'm.id', '=', 'p.market_id')
            ->selectRaw('distinct on (p.market_id, p.item_id) p.item_id, p.sold_x10')
            ->where('m.enabled', true)->whereNotNull('p.sold_x10')
            ->where('p.day', '>=', now()->subDays(self::FRESH_DAYS)->toDateString())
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
