<?php

namespace App\Actions\Battlenet;

use App\Models\AuctionHouse;
use App\Models\HouseMapping;
use App\Models\Market;
use App\Models\MarketSource;
use App\Support\Battlenet\Outcome;
use Generator;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MapAuctionHouses
{
    private const int DEADLINE_MARGIN_SECONDS = 100;

    public function __construct(private readonly ReadAuctionHouse $read) {}

    /**
     * Maps each unmapped house to the market cell whose AHledger prices it matches (docs/DESIGN.md, Auctions). A house,
     * or a sum of up to `auction_max_siblings` houses of one faction, is held against the units for sale of each free
     * AHledger cell of that faction: the share of the items both list whose units for sale agree within
     * `auction_tolerance` is its score. It maps when its best score is at least `auction_min_share` and
     * `auction_margin` above the next cell's. Two scans of one market a few minutes apart rarely agree to the unit, so
     * exact equality is too strict. Houses and cells that are mapped already are left alone. A house this run read that
     * is still unmapped at its end (it matched no cell, listed nothing or was refused) records `match_failed_at` and is
     * not read again for `auction_retry_hours`; a read that ends transient, or reaches the deadline that keeps the reads inside the job's timeout, stops the
     * run and records nothing. A house
     * whose faction has no free AHledger cell (Blackwater's neutral houses before AHledger has a neutral market) is not
     * read at all.
     *
     * @return int how many houses were mapped
     */
    public function handle(): int
    {
        $region = (string) config('scarlet.battlenet.region');
        $houses = AuctionHouse::query()->where('region', $region)->whereNull('ruleset')
            ->where(fn (Builder $query) => $query->whereNull('match_failed_at')->orWhere('match_failed_at', '<=', now()->subHours((int) config('scarlet.battlenet.auction_retry_hours'))))
            ->get();
        $cells = $this->cells($region);
        $houses = $houses->filter(fn (AuctionHouse $house): bool => isset($cells[$house->faction->value]));
        if ($houses->isEmpty()) {
            return 0;
        }

        $listed = [];
        $deadline = microtime(true) + (int) config('scarlet.battlenet.auction_map_timeout') - self::DEADLINE_MARGIN_SECONDS;
        foreach ($houses as $house) {
            $read = $this->read->handle($house->house_id, null, $deadline);
            if ($read->outcome === Outcome::Transient) {
                return 0;
            }
            if ($read->outcome === Outcome::Ok && $read->book !== null && ! $read->book->isEmpty()) {
                $listed[$house->house_id] = $read->book->quantities();
            }
        }

        $mapped = 0;
        foreach ($houses->groupBy(fn (AuctionHouse $house): string => $house->faction->value) as $faction => $group) {
            $free = array_intersect_key($listed, array_flip($group->pluck('house_id')->all()));
            $mapped += $this->mapFaction((string) $faction, $free, $cells[$faction] ?? []);
        }
        AuctionHouse::query()->whereIn('house_id', $houses->pluck('house_id'))->whereNull('ruleset')->update(['match_failed_at' => now()]);

        return $mapped;
    }

    /**
     * @param  array<int, array<int, int>>  $free  units for sale by item, for each unmapped house of the faction
     * @param  array<string, array<int, int>>  $cells  units for sale by item, for each free cell of the faction, by ruleset
     */
    private function mapFaction(string $faction, array $free, array $cells): int
    {
        $mapped = 0;
        $score = 0;
        for ($size = 1; $size <= (int) config('scarlet.battlenet.auction_max_siblings'); $size++) {
            foreach ($this->combinations(array_keys($free), $size) as $combination) {
                if ($cells === [] || array_diff($combination, array_keys($free)) !== []) {
                    continue;
                }
                $ruleset = $this->bestCell($this->sum(array_map(fn (int $id): array => $free[$id], $combination)), $cells, $score);
                if ($ruleset === null) {
                    continue;
                }
                foreach ($combination as $id) {
                    $this->save($id, $ruleset, $score);
                    unset($free[$id]);
                    $mapped++;
                }
                unset($cells[$ruleset]);
            }
        }

        return $mapped;
    }

    /**
     * @param  array<int, int>  $quantities
     * @param  array<string, array<int, int>>  $cells
     *
     * @param-out int $score
     */
    private function bestCell(array $quantities, array $cells, ?int &$score): ?string
    {
        $scores = array_map(fn (array $cell): float => $this->score($quantities, $cell), $cells);
        arsort($scores);
        $best = (float) reset($scores);
        $second = (float) (array_values($scores)[1] ?? 0.0);
        if ($best < (float) config('scarlet.battlenet.auction_min_share') || $best - $second < (float) config('scarlet.battlenet.auction_margin')) {
            return null;
        }
        $score = (int) round($best * 100);

        return (string) array_key_first($scores);
    }

    /**
     * @param  array<int, int>  $house
     * @param  array<int, int>  $cell
     */
    private function score(array $house, array $cell): float
    {
        $shared = 0;
        $agree = 0;
        $tolerance = (float) config('scarlet.battlenet.auction_tolerance');
        foreach ($cell as $item => $units) {
            if (! isset($house[$item])) {
                continue;
            }
            $shared++;
            $agree += abs($house[$item] - $units) <= max(1.0, $tolerance * $units) ? 1 : 0;
        }

        return $shared < (int) config('scarlet.battlenet.auction_min_items') ? 0.0 : $agree / $shared;
    }

    /**
     * @param  list<array<int, int>>  $books
     * @return array<int, int>
     */
    private function sum(array $books): array
    {
        $sum = [];
        foreach ($books as $book) {
            foreach ($book as $item => $units) {
                $sum[$item] = ($sum[$item] ?? 0) + $units;
            }
        }

        return $sum;
    }

    /**
     * @param  list<int>  $ids
     * @return Generator<int, list<int>>
     */
    private function combinations(array $ids, int $size): Generator
    {
        if ($size === 0) {
            yield [];

            return;
        }
        foreach ($ids as $i => $id) {
            foreach ($this->combinations(array_slice($ids, $i + 1), $size - 1) as $rest) {
                yield [$id, ...$rest];
            }
        }
    }

    private function save(int $houseId, string $ruleset, int $score): void
    {
        AuctionHouse::query()->whereKey($houseId)->update([
            'ruleset' => $ruleset,
            'score' => $score,
            'mapped_by' => HouseMapping::Fingerprint,
            'mapped_at' => now(),
            'match_failed_at' => null,
        ]);
    }

    /**
     * The free AHledger cells of the region with a recent scan, with the units for sale of each item on the market's
     * latest day: by faction, then ruleset.
     *
     * @return array<string, array<string, array<int, int>>>
     */
    private function cells(string $region): array
    {
        $taken = AuctionHouse::query()->where('region', $region)->whereNotNull('ruleset')->get(['ruleset', 'faction'])
            ->map(fn (AuctionHouse $house): string => $house->faction->value.'.'.$house->ruleset)->all();
        $markets = Market::query()
            ->where('source', MarketSource::Ahledger->value)->where('pulled', true)->where('region', $region)
            ->where('scanned_at', '>=', now()->subHours((int) config('scarlet.battlenet.auction_match_hours')))
            ->orderBy('id')->get(['id', 'ruleset', 'faction']);

        $cells = [];
        foreach ($markets as $market) {
            if (in_array($market->faction.'.'.$market->ruleset, $taken, true)) {
                continue;
            }
            $day = DB::table('market_price_days')->where('market_id', $market->id)->max('day');
            $cells[$market->faction][$market->ruleset] = DB::table('market_price_days')->where('market_id', $market->id)->where('day', $day)->pluck('quantity', 'item_id')
                ->map(fn (mixed $units): int => (int) $units)->all();
        }

        return $cells;
    }
}
