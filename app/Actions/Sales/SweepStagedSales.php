<?php

namespace App\Actions\Sales;

use App\Support\SalesInputs;
use Illuminate\Support\Facades\DB;

class SweepStagedSales
{
    /**
     * Delete the staged sales and holdings rows of every character that are `SalesInputs::STAGED_STALE_SECONDS` old
     * (docs/DESIGN.md, Sales and holdings). A build deletes its own rows when it ends, so rows this old are what a build
     * that died left; a live build is never this old. Running it twice is safe.
     *
     * @return int rows deleted
     */
    public function handle(): int
    {
        $cutoff = now()->subSeconds(SalesInputs::STAGED_STALE_SECONDS);
        $deleted = 0;
        foreach (SalesInputs::STAGING as $table) {
            $deleted += DB::table($table)->where('staged_at', '<', $cutoff)->delete();
        }

        return $deleted;
    }
}
