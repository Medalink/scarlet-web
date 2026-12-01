<?php

namespace App\Actions\Release;

use App\Support\AppDownload;

/** @phpstan-import-type Download from AppDownload */
class ShowAppDownload
{
    public function __construct(private readonly ShowAppReleases $releases) {}

    /**
     * The newest stable build of the Scarlet desktop app and its files, with the newer beta as `beta` when there is
     * one, read from the GitHub releases of the app by {@see ShowAppReleases}, which caches them so page views never
     * reach GitHub. When GitHub does not answer, the last good answer is shown, and before there is one the link to the
     * releases page.
     *
     * @return Download
     */
    public function handle(): array
    {
        return $this->releases->handle()['download'];
    }
}
