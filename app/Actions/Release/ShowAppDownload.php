<?php

namespace App\Actions\Release;

use App\Support\AppDownload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** @phpstan-import-type Download from AppDownload */
class ShowAppDownload
{
    /**
     * The newest stable build of the Scarlet desktop app and its files, with the newer beta as `beta` when there is
     * one, read from the GitHub releases of the app. A cached answer from before `beta` existed reads as no beta. The answer
     * is cached for `scarlet.app_download.fresh_seconds`, so page views never reach GitHub. When GitHub does not
     * answer, the last good answer is shown, and before there is one the link to the releases page.
     *
     * @return Download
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

        return $this->cached(AppDownload::lastGoodKey()) ?? AppDownload::fallback();
    }

    /** @return Download|null */
    private function cached(string $key): ?array
    {
        /** @var array<string, mixed>|null $value */
        $value = Cache::get($key);
        if ($value === null) {
            return null;
        }

        /** @var Download */
        return ['beta' => null, ...$value];
    }

    /** @return Download|null */
    private function fetch(): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withUserAgent('scarletweb.io')
                ->timeout((int) config('scarlet.app_download.timeout_seconds'))
                ->get('https://api.github.com/repos/'.AppDownload::REPO.'/releases', ['per_page' => 30]);
        } catch (Throwable) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }
        $releases = $response->json();

        return is_array($releases) ? AppDownload::newest($releases) : null;
    }
}
