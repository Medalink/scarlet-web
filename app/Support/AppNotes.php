<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Medalink\AppVersion\Models\ReleaseNote;
use Medalink\AppVersion\ReleaseNotes\ReleaseNotesCompiler;

/**
 * The release notes of the Scarlet desktop app and addon, read from the bodies of the GitHub releases of the app
 * (what `scripts/release.ps1` writes there). One note per stable release, newest first, and above them one note for
 * the newest beta that is ahead of the newest stable, gathering the changes of every beta since that stable. A note is a
 * plain array so it can sit in the cache. Compiled when the releases are fetched, never when a page is viewed.
 *
 * @phpstan-type Group array{title: string, summary: string, sections: array<string, list<string>>}
 * @phpstan-type AppNote array{version: string, date: string|null, since: string|null, groups: list<Group>}
 * @phpstan-type Item array{subject: string, sha: string|null}
 */
final class AppNotes
{
    /** The groups a release body lists, by the word its heading starts with, and what each is about. */
    private const array GROUPS = [
        'App' => 'The Scarlet desktop app.',
        'Addon' => 'The Scarlet addon in the game.',
    ];

    private const int MAX_BODY = 65536;

    private const int MAX_SUBJECT = 300;

    /**
     * @param  array<mixed>  $releases  the decoded `GET /repos/{repo}/releases`
     * @return list<AppNote>
     */
    public static function from(array $releases): array
    {
        $stable = [];
        $betas = [];
        foreach ($releases as $release) {
            if (! is_array($release) || ($release['draft'] ?? false) === true || ($release['tag_name'] ?? null) === AppDownload::FEED_TAG) {
                continue;
            }
            $tag = $release['tag_name'] ?? null;
            $version = is_string($tag) ? self::version($tag) : null;
            if ($version === null) {
                continue;
            }
            $published = $release['published_at'] ?? null;
            $body = $release['body'] ?? null;
            $entry = [
                'version' => $version,
                'date' => is_string($published) ? $published : null,
                'body' => is_string($body) ? substr($body, 0, self::MAX_BODY) : '',
            ];
            if (($release['prerelease'] ?? false) === true) {
                $betas[] = $entry;

                continue;
            }
            $stable[] = $entry;
        }
        $byVersionDesc = static fn (array $a, array $b): int => version_compare($b['version'], $a['version']);
        usort($stable, $byVersionDesc);
        usort($betas, $byVersionDesc);

        $newestStable = $stable[0]['version'] ?? null;
        $ahead = array_values(array_filter($betas, static fn (array $beta): bool => $newestStable === null || version_compare($beta['version'], $newestStable, '>')));

        $notes = [];
        if ($ahead !== []) {
            $notes[] = [
                'version' => $ahead[0]['version'],
                'date' => $ahead[0]['date'],
                'since' => $newestStable,
                'groups' => self::groups(self::gather($ahead)),
            ];
        }
        foreach ($stable as $entry) {
            $parsed = self::parse($entry['body']);
            $notes[] = [
                'version' => $entry['version'],
                'date' => $entry['date'],
                'since' => $parsed['since'],
                'groups' => self::groups($parsed['items']),
            ];
        }

        return $notes;
    }

    /**
     * Reads a release body. Only bullets under an "App changes ..." or "Addon changes ..." heading count; anything else
     * is skipped.
     *
     * @return array{since: string|null, items: array<string, list<Item>>}
     */
    public static function parse(string $body): array
    {
        $since = null;
        $items = array_fill_keys(array_keys(self::GROUPS), []);
        $group = null;
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(App|Addon) changes (?:since (\S+)|in the latest commits)$/', $line, $heading) === 1) {
                $group = $heading[1];
                $since ??= isset($heading[2]) ? self::version($heading[2]) : null;

                continue;
            }
            if (! str_starts_with($line, '- ')) {
                $group = null;

                continue;
            }
            if ($group === null) {
                continue;
            }
            $subject = trim(substr($line, 2));
            $sha = null;
            if (preg_match('/^(.*?)\s+\(([0-9a-f]{7,40})\)$/', $subject, $tail) === 1) {
                $subject = trim($tail[1]);
                $sha = $tail[2];
            }
            if ($subject === '' || $subject === 'no commits') {
                continue;
            }
            $items[$group][] = ['subject' => mb_substr($subject, 0, self::MAX_SUBJECT), 'sha' => $sha];
        }

        return ['since' => $since, 'items' => $items];
    }

    /**
     * The changes of several releases, newest first, each commit once.
     *
     * @param  list<array{version: string, date: string|null, body: string}>  $releases
     * @return array<string, list<Item>>
     */
    private static function gather(array $releases): array
    {
        $items = array_fill_keys(array_keys(self::GROUPS), []);
        $seen = [];
        foreach ($releases as $release) {
            foreach (self::parse($release['body'])['items'] as $title => $group) {
                foreach ($group as $item) {
                    $key = $title.'|'.($item['sha'] ?? $item['subject']);
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $items[$title][] = $item;
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<string, list<Item>>  $items
     * @return list<Group>
     */
    private static function groups(array $items): array
    {
        $compiler = app(ReleaseNotesCompiler::class);
        $groups = [];
        foreach (self::GROUPS as $title => $summary) {
            $subjects = array_column($items[$title] ?? [], 'subject');
            if ($subjects === []) {
                continue;
            }
            $compiled = $compiler->compile($subjects);
            $sections = $compiled['generation_mode'] === ReleaseNote::GENERATION_MODE_FALLBACK ? ReleaseNote::emptySections() : $compiled['sections'];
            if (Arr::flatten($sections) === []) {
                continue;
            }
            $groups[] = ['title' => $title, 'summary' => $summary, 'sections' => $sections];
        }

        return $groups;
    }

    private static function version(string $tag): ?string
    {
        $version = ltrim($tag, 'v');

        return preg_match('/^[0-9][0-9A-Za-z.+-]{0,63}$/', $version) === 1 ? $version : null;
    }
}
