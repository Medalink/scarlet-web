<?php

namespace App\Support;

use App\Models\Market;
use App\Models\MarketSource;

/**
 * What the install market table is built from, as one string: the markets readers use, the AHledger markets its units
 * sold come from, whether each is enabled and pulled, and when each was last scanned.
 */
final class MarketScans
{
    public static function fingerprint(): string
    {
        $scans = Market::query()
            ->where(fn ($query) => $query->where('enabled', true)->orWhere(fn ($query) => $query->where('source', MarketSource::Ahledger->value)->where('pulled', true)))
            ->orderBy('id')->get(['id', 'enabled', 'pulled', 'scanned_at'])
            ->mapWithKeys(fn (Market $market): array => [$market->id => [$market->enabled, $market->pulled, $market->scanned_at?->utc()->toIso8601ZuluString()]])
            ->all();

        return md5(json_encode($scans, JSON_THROW_ON_ERROR));
    }
}
