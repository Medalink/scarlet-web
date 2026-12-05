<?php

namespace App\Actions\Release;

use App\Jobs\RefreshAppReleases;
use App\Support\AppDownload;
use App\Support\AppNotes;
use Illuminate\Support\Facades\Cache;

/**
 * @phpstan-import-type Download from AppDownload
 * @phpstan-import-type AppNote from AppNotes
 */
class ShowAppReleases
{
    /**
     * The download and the release notes of the Scarlet desktop app and addon, from the GitHub releases of the app. No
     * page view ever waits for GitHub: the schedule reads the releases again before `scarlet.app_download.fresh_seconds`
     * run out, a visitor who finds the fresh answer gone is shown the last good one while a job reads them, and before
     * any answer exists — right after the first deploy or a cache flush — the visitor is shown the link to the releases
     * page with no notes while the job reads them and the next answer keeps one.
     *
     * @return array{download: Download, notes: list<AppNote>}
     */
    public function handle(): array
    {
        $fresh = $this->cached(AppDownload::freshKey());
        if ($fresh !== null) {
            return $fresh;
        }
        if (! Cache::has(AppDownload::waitKey())) {
            RefreshAppReleases::dispatch();
        }

        return $this->cached(AppDownload::lastGoodKey()) ?? ['download' => AppDownload::fallback(), 'notes' => []];
    }

    /** @return array{download: Download, notes: list<AppNote>}|null */
    private function cached(string $key): ?array
    {
        $value = Cache::get($key);
        if (! is_array($value) || ! is_array($value['download'] ?? null) || ! is_array($value['notes'] ?? null)) {
            return null;
        }

        /** @var array{download: Download, notes: list<AppNote>} */
        return $value;
    }
}
