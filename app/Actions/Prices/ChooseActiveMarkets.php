<?php

namespace App\Actions\Prices;

use App\Models\Market;
use App\Models\MarketSource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChooseActiveMarkets
{
    /**
     * Gives each market cell (ruleset, faction, region) one active market, or none (docs/DESIGN.md, Imported market
     * prices). The cell's Blizzard market wins while it is pulled, was scanned within `fresh_hours` (a market that is
     * already active stays until `stale_hours`, so a scan a little late does not flap it) and has rows on
     * `warm_days` of the last `warm_window` days; else its AHledger market wins while it is pulled; else the cell has
     * none. A cell's markets are locked in id order and the loser is turned off before the winner is turned on, so the
     * unique index never sees two. A cell whose flip meets the index (another run flipped it first) keeps what it has
     * and is chosen again by the next run.
     *
     * @return int how many markets changed
     */
    public function handle(): int
    {
        $markets = Market::query()->where(fn ($q) => $q->where('pulled', true)->orWhere('enabled', true))
            ->get(['id', 'ruleset', 'faction', 'region'])
            ->groupBy(fn (Market $market): string => implode('.', [$market->ruleset, $market->faction, $market->region]));
        $warm = $this->warmMarkets();

        $changed = 0;
        foreach ($markets as $cell) {
            try {
                $changed += DB::transaction(fn (): int => $this->choose(array_values($cell->map(fn (Market $market): string => $market->id)->all()), $warm));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $changed;
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, true>  $warm  the Blizzard markets with rows on enough recent days, by id
     */
    private function choose(array $ids, array $warm): int
    {
        $rows = Market::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        $winner = $this->winner($rows, $warm);

        $changed = 0;
        foreach ($rows->sortBy(fn (Market $market): int => $market->id === $winner?->id ? 1 : 0) as $market) {
            $active = $market->id === $winner?->id;
            if ($market->enabled === $active) {
                continue;
            }
            $market->enabled = $active;
            $market->save();
            $changed++;
        }

        return $changed;
    }

    /**
     * @param  Collection<int, Market>  $rows
     * @param  array<string, true>  $warm
     */
    private function winner(Collection $rows, array $warm): ?Market
    {
        $blizzard = $rows->first(fn (Market $market): bool => $market->source === MarketSource::Battlenet && $market->pulled && $this->fresh($market) && isset($warm[$market->id]));

        return $blizzard ?? $rows->first(fn (Market $market): bool => $market->source === MarketSource::Ahledger && $market->pulled);
    }

    private function fresh(Market $market): bool
    {
        $hours = $market->enabled ? (int) config('scarlet.battlenet.stale_hours') : (int) config('scarlet.battlenet.fresh_hours');

        return $market->scanned_at !== null && $market->scanned_at->greaterThanOrEqualTo(now()->subHours($hours));
    }

    /**
     * The Blizzard markets with rows on `warm_days` of the last `warm_window` UTC days, today included.
     *
     * @return array<string, true>
     */
    private function warmMarkets(): array
    {
        $since = now('UTC')->subDays((int) config('scarlet.battlenet.warm_window') - 1)->toDateString();
        $ids = DB::table('market_price_days as p')
            ->join('markets as m', 'm.id', '=', 'p.market_id')
            ->where('m.source', MarketSource::Battlenet->value)
            ->where('p.day', '>=', $since)
            ->groupBy('p.market_id')
            ->havingRaw('count(distinct p.day) >= ?', [(int) config('scarlet.battlenet.warm_days')])
            ->pluck('p.market_id');

        return array_fill_keys($ids->map(fn (mixed $id): string => (string) $id)->all(), true);
    }
}
