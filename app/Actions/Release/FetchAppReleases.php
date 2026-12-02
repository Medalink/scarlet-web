<?php

namespace App\Actions\Release;

use App\Support\AppDownload;
use App\Support\AppNotes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * @phpstan-import-type Download from AppDownload
 * @phpstan-import-type AppNote from AppNotes
 */
class FetchAppReleases
{
    private const int PER_PAGE = 100;

    private const int MAX_PAGES = 3;

    /**
     * Reads the GitHub releases of the app and keeps the answer as fresh and as the last good one. When GitHub does not
     * answer, nothing is kept and the next read waits `scarlet.app_download.retry_seconds`.
     *
     * @return array{download: Download, notes: list<AppNote>}|null
     */
    public function handle(): ?array
    {
        $found = $this->fetch();
        if ($found === null) {
            Cache::put(AppDownload::waitKey(), true, (int) config('scarlet.app_download.retry_seconds'));

            return null;
        }
        Cache::put(AppDownload::freshKey(), $found, (int) config('scarlet.app_download.fresh_seconds'));
        Cache::put(AppDownload::lastGoodKey(), $found, now()->addDays(30));

        return $found;
    }

    /** @return array{download: Download, notes: list<AppNote>}|null */
    private function fetch(): ?array
    {
        $releases = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            try {
                $response = Http::acceptJson()
                    ->withUserAgent('scarletweb.io')
                    ->timeout((int) config('scarlet.app_download.timeout_seconds'))
                    ->get('https://api.github.com/repos/'.AppDownload::REPO.'/releases', ['per_page' => self::PER_PAGE, 'page' => $page]);
            } catch (Throwable) {
                return null;
            }
            $chunk = $response->successful() ? $response->json() : null;
            if (! is_array($chunk)) {
                return null;
            }
            $releases = [...$releases, ...$chunk];
            if (count($chunk) < self::PER_PAGE) {
                break;
            }
        }
        $download = AppDownload::newest($releases);

        return $download === null ? null : ['download' => $download, 'notes' => AppNotes::from($releases)];
    }
}
