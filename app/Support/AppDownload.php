<?php

namespace App\Support;

/**
 * The downloadable builds of the Scarlet desktop app, picked from the GitHub releases of the app: the newest stable
 * build and the newest beta that is ahead of it. Also the cache keys of the one answer that holds the download and the
 * release notes ({@see AppNotes}) read from the same releases.
 *
 * @phpstan-type Build array{version: string|null, prerelease: bool, date: string|null, installer: string|null, installer_size: int|null, zip: string|null, sums: string|null, releases: string}
 * @phpstan-type Download array{version: string|null, prerelease: bool, date: string|null, installer: string|null, installer_size: int|null, zip: string|null, sums: string|null, releases: string, beta: Build|null}
 */
final class AppDownload
{
    public const string REPO = 'Medalink/scarlet-app';

    /** The release that only carries the beta update feed. It has no installer. */
    public const string FEED_TAG = 'beta-channel';

    public static function freshKey(): string
    {
        return 'app-releases:fresh';
    }

    public static function lastGoodKey(): string
    {
        return 'app-releases:last-good';
    }

    public static function waitKey(): string
    {
        return 'app-releases:wait';
    }

    public static function releasesUrl(): string
    {
        return 'https://github.com/'.self::REPO.'/releases';
    }

    /**
     * What the pages show when GitHub has not been reachable yet: the releases page and no files.
     *
     * @return Download
     */
    public static function fallback(): array
    {
        return ['version' => null, 'prerelease' => false, 'date' => null, 'installer' => null, 'installer_size' => null, 'zip' => null, 'sums' => null, 'releases' => self::releasesUrl(), 'beta' => null];
    }

    /**
     * The newest stable release that has an installer, with the newest pre-release that is ahead of it as `beta`
     * (semver order: 1.1.8-beta.1 is ahead of 1.1.7, 1.1.8 is ahead of 1.1.8-beta.1). With no stable release the
     * newest pre-release is the main entry and `beta` is null. Drafts and the feed release are skipped.
     *
     * @param  array<mixed>  $releases  the decoded `GET /repos/{repo}/releases`
     * @return Download|null
     */
    public static function newest(array $releases): ?array
    {
        $stable = null;
        $beta = null;
        foreach ($releases as $release) {
            if (! is_array($release) || ($release['draft'] ?? false) === true || ($release['tag_name'] ?? null) === self::FEED_TAG) {
                continue;
            }
            $found = self::describe($release);
            if ($found === null) {
                continue;
            }
            if ($found['prerelease']) {
                $beta = self::ahead($found, $beta) ? $found : $beta;

                continue;
            }
            if (self::ahead($found, $stable)) {
                $stable = $found;
            }
        }
        if ($stable === null) {
            return $beta === null ? null : [...$beta, 'beta' => null];
        }

        return [...$stable, 'beta' => $beta !== null && self::ahead($beta, $stable) ? $beta : null];
    }

    /**
     * @param  Build  $build
     * @param  Build|null  $other
     */
    private static function ahead(array $build, ?array $other): bool
    {
        return $other === null || version_compare((string) $build['version'], (string) $other['version'], '>');
    }

    /**
     * @param  array<mixed>  $release
     * @return Build|null
     */
    private static function describe(array $release): ?array
    {
        $tag = $release['tag_name'] ?? null;
        $assets = $release['assets'] ?? null;
        if (! is_string($tag) || ! is_array($assets)) {
            return null;
        }
        $found = ['installer' => null, 'zip' => null, 'sums' => null];
        $size = null;
        foreach ($assets as $asset) {
            $name = is_array($asset) ? ($asset['name'] ?? null) : null;
            $url = is_array($asset) ? ($asset['browser_download_url'] ?? null) : null;
            if (! is_string($name) || ! is_string($url) || ! str_starts_with($url, 'https://github.com/'.self::REPO.'/releases/download/')) {
                continue;
            }
            if (preg_match('/^Scarlet_.+_x64-setup\.exe$/', $name) === 1) {
                $found['installer'] = $url;
                $size = is_int($asset['size'] ?? null) ? $asset['size'] : null;
            }
            if (preg_match('/^Scarlet-.+\.zip$/', $name) === 1) {
                $found['zip'] = $url;
            }
            if ($name === 'SHA256SUMS.txt') {
                $found['sums'] = $url;
            }
        }
        if ($found['installer'] === null) {
            return null;
        }
        $published = $release['published_at'] ?? null;

        return [
            'version' => ltrim($tag, 'v'),
            'prerelease' => ($release['prerelease'] ?? false) === true,
            'date' => is_string($published) ? $published : null,
            'installer' => $found['installer'],
            'installer_size' => $size,
            'zip' => $found['zip'],
            'sums' => $found['sums'],
            'releases' => self::releasesUrl(),
        ];
    }
}
