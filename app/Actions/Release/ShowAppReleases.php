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
    public function __construct(private readonly FetchAppReleases $fetch) {}

    /**
     * The download and the release notes of the Scarlet desktop app and addon, from the GitHub releases of the app. A page
     * view never waits for GitHub once one answer is kept: the schedule reads the releases again before
     * `scarlet.app_download.fresh_seconds` run out, and a visitor who finds the fresh answer gone is shown the last good
     * one while a job reads them. Before there is an answer, the first visitor reads them, and when GitHub does not
     * answer the link to the releases page is shown with no notes.
     *
     * @return array{download: Download, notes: list<AppNote>}
     */
    public function handle(): array
    {
        $fresh = $this->cached(AppDownload::freshKey());
        if ($fresh !== null) {
            return $fresh;
        }
        $kept = $this->cached(AppDownload::lastGoodKey());
        $waiting = Cache::has(AppDownload::waitKey());
        if ($kept !== null) {
            if (! $waiting) {
                RefreshAppReleases::dispatch();
            }

            return $kept;
        }
        if ($waiting) {
            return ['download' => AppDownload::fallback(), 'notes' => []];
        }

        return $this->fetch->handle() ?? ['download' => AppDownload::fallback(), 'notes' => []];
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
