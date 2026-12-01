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
class ShowAppReleases
{
    private const int PER_PAGE = 100;

    private const int MAX_PAGES = 3;

    /**
     * The download and the release notes of the Scarlet desktop app and addon, read from the GitHub releases of the
     * app. The answer is cached for `scarlet.app_download.fresh_seconds`, so page views never reach GitHub. When GitHub
     * does not answer, the last good answer is shown, and before there is one the link to the releases page and no notes.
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
            $found = $this->fetch();
            if ($found !== null) {
                Cache::put(AppDownload::freshKey(), $found, (int) config('scarlet.app_download.fresh_seconds'));
                Cache::put(AppDownload::lastGoodKey(), $found, now()->addDays(30));

                return $found;
            }
            Cache::put(AppDownload::waitKey(), true, (int) config('scarlet.app_download.retry_seconds'));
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
