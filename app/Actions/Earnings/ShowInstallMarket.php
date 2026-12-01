<?php

namespace App\Actions\Earnings;

use App\Support\PackedAnswer;
use Illuminate\Support\Facades\Cache;

class ShowInstallMarket
{
    private const int LOCK_SECONDS = 120;

    private const int WAIT_SECONDS = 60;

    public function __construct(private readonly BuildInstallMarket $build) {}

    /**
     * The market table as the JSON body the app reads (docs/DESIGN.md, The market table): the one `prices:pull` kept.
     * With none kept (before the first pull after a deploy, or once it expired) one request builds it under a lock and
     * the others wait for it and read what it kept.
     */
    public function handle(): string
    {
        $kept = $this->kept();
        if ($kept !== null) {
            return $kept;
        }

        return Cache::lock(BuildInstallMarket::LOCK, self::LOCK_SECONDS)->block(self::WAIT_SECONDS, fn (): string => $this->kept() ?? $this->build->handle());
    }

    private function kept(): ?string
    {
        return PackedAnswer::unpack(Cache::get(BuildInstallMarket::KEY));
    }
}
