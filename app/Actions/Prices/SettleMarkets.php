<?php

namespace App\Actions\Prices;

use App\Actions\Earnings\BuildInstallMarket;
use App\Support\MarketScans;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SettleMarkets
{
    public function __construct(private readonly ChooseActiveMarkets $choose, private readonly BuildInstallMarket $build) {}

    /**
     * Ends a run of an importer (AHledger's table pull, or the hour's Blizzard cells): gives each market cell its one
     * active market once, then builds the install market table once when what it is built from changed since the last
     * build, a market flipped or an active market stored a scan (`MarketScans`). The build takes the table's lock, so a
     * request that finds the table missing and this run do not both build it; when the lock stays held past the wait,
     * this run builds nothing and the next run finds the fingerprint still changed.
     *
     * @return bool whether the table was built
     */
    public function handle(): bool
    {
        $this->choose->handle();
        if (MarketScans::fingerprint() === Cache::get(BuildInstallMarket::BUILT)) {
            return false;
        }
        try {
            Cache::lock(BuildInstallMarket::LOCK, BuildInstallMarket::LOCK_SECONDS)->block(BuildInstallMarket::WAIT_SECONDS, fn (): string => $this->build->handle());
        } catch (LockTimeoutException) {
            Log::warning('install market table not built: its build lock stayed held');

            return false;
        }

        return true;
    }
}
