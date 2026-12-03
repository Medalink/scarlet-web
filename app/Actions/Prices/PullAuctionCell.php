<?php

namespace App\Actions\Prices;

use App\Actions\Battlenet\ReadAuctionHouse;
use App\Models\AuctionHouse;
use App\Models\Market;
use App\Models\MarketSource;
use App\Support\Battlenet\AuctionBook;
use App\Support\Battlenet\Outcome;
use Illuminate\Support\Carbon;

class PullAuctionCell
{
    public function __construct(private readonly ReadAuctionHouse $read, private readonly StoreAuctionPrices $store) {}

    /**
     * Brings one Blizzard market cell (ruleset, faction, region) up to date from the auction houses mapped to it. A
     * cell of one house asks with If-Modified-Since and an unchanged house costs a 304; a cell of several houses needs
     * every house's listings to sum them, so it reads them all and stores only a scan newer than the market's. The reads
     * end within `auction_cell_seconds`, inside the job's timeout; a cell that runs out of time stores nothing and answers
     * `retry`. The
     * market's prices are stored under `bnet.{ruleset}.{faction}.{region}`, read by no page until `ChooseActiveMarkets`
     * turns the market on. Choosing the active markets and building the install market table are left to the one
     * `SettleMarkets` run that ends the hour's cells.
     *
     * @return string|null the status of the market, one of `Market::STATUS_*`; null when no house is mapped to the cell
     */
    public function handle(string $ruleset, string $faction, string $region): ?string
    {
        $houses = AuctionHouse::query()->where('region', $region)->where('ruleset', $ruleset)->where('faction', $faction)->orderBy('house_id')->get();
        if ($houses->isEmpty()) {
            return null;
        }
        $market = Market::query()->firstOrNew(['id' => Market::battlenetId($ruleset, $faction, $region)]);
        $market->fill(['ruleset' => $ruleset, 'faction' => $faction, 'region' => $region, 'label' => Market::battlenetLabel($ruleset, $faction, $region), 'source' => MarketSource::Battlenet, 'pulled' => true]);

        $deadline = microtime(true) + (int) config('scarlet.battlenet.auction_cell_seconds');
        $book = new AuctionBook;
        $scannedAt = null;
        foreach ($houses as $house) {
            $read = $this->read->handle($house->house_id, $houses->count() === 1 ? $house->modified_at?->toRfc7231String() : null, $deadline);
            if ($read->outcome !== Outcome::Ok || $read->book === null || $read->modifiedAt === null) {
                return $this->finish($market, $this->status($read->outcome));
            }
            $book->merge($read->book);
            $scannedAt = $scannedAt === null || $read->modifiedAt->greaterThan($scannedAt) ? $read->modifiedAt : $scannedAt;
            $house->modified_at = Carbon::instance($read->modifiedAt);
            $house->scanned_at = now();
        }
        if ($scannedAt === null || ($market->scanned_at !== null && ! $scannedAt->greaterThan($market->scanned_at))) {
            return $this->finish($market, Market::STATUS_SAME_SCAN);
        }
        if ($book->isEmpty()) {
            return $this->finish($market, Market::STATUS_UNREADABLE);
        }

        $market->save();
        $this->store->handle($market, $book, $scannedAt);
        $houses->each->save();

        return $this->finish($market, Market::STATUS_STORED);
    }

    private function status(Outcome $outcome): string
    {
        return match ($outcome) {
            Outcome::NotModified => Market::STATUS_UNCHANGED,
            Outcome::Transient => Market::STATUS_RETRY,
            default => Market::STATUS_REFUSED,
        };
    }

    private function finish(Market $market, string $status): string
    {
        $market->polled_at = now();
        $market->status = $status;
        $market->save();

        return $status;
    }
}
