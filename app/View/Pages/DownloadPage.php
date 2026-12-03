<?php

namespace App\View\Pages;

use App\Support\AppDownload;
use App\Support\Feat;
use App\View\DateForm;
use App\View\Dates;

/**
 * The data of /download: the Release and Beta download channels read from the GitHub releases, and the invented
 * examples (a character, a session, four feats, an upgrade) that the app preview and the callouts show. The preview
 * window starts its recording clock at `clock` and streams `tape`, lines of scarlet.txt without a clock.
 *
 * @phpstan-import-type Download from AppDownload
 * @phpstan-import-type Build from AppDownload
 *
 * @phpstan-type Channel array{key: string, label: string, version: string|null, tabHref: string, pill: string, buttonLabel: string, href: string, isBeta: bool, meta: string, links: list<array{label: string, href: string}>}
 * @phpstan-type Preview array{character: array{name: string, line: string, progressPct: int, nextLevel: string, pace: string, treasury: string}, xpLevels: list<list<int>>, toast: array{key: string, glyph: string, tier: int, tierLabel: string, name: string, desc: string}, trail: array{zone: string, summary: string, tape: list<string>}, clock: string, tape: list<string>, feats: list<array{key: string, glyph: string, name: string, tier: int, tierLabel: string, pct: int}>}
 */
final class DownloadPage
{
    /**
     * @param  Download  $app
     * @return array<string, mixed>
     */
    public static function data(array $app, ?string $channel = null): array
    {
        $channels = [self::channel(ReleaseNotesPage::CHANNEL_RELEASE, $app, $app['prerelease'], $app['releases'], 'All releases on GitHub', '/download')];
        if ($app['beta'] !== null) {
            $channels[] = self::channel(ReleaseNotesPage::CHANNEL_BETA, $app['beta'], true, '/download?channel='.ReleaseNotesPage::CHANNEL_BETA.'#release-notes', 'Beta release notes', '/download?channel='.ReleaseNotesPage::CHANNEL_BETA);
        }
        $selected = $channel === ReleaseNotesPage::CHANNEL_BETA && isset($channels[1]) ? $channels[1] : $channels[0];

        return [
            'channels' => $channels,
            'selected' => $selected,
            'featCount' => count(Feat::cases()),
            'preview' => self::preview(),
            'impact' => self::impact(),
            'privacy' => self::privacy(),
        ];
    }

    /**
     * @param  Build  $build
     * @return Channel
     */
    private static function channel(string $key, array $build, bool $isBeta, string $linkHref, string $linkLabel, string $tabHref): array
    {
        $links = [];
        if ($build['zip'] !== null) {
            $links[] = ['label' => 'Addon zip', 'href' => $build['zip']];
        }
        if ($build['sums'] !== null) {
            $links[] = ['label' => 'SHA256SUMS.txt', 'href' => $build['sums']];
        }
        $links[] = ['label' => $linkLabel, 'href' => $linkHref];
        $installer = $build['installer'];
        $day = $build['date'] === null ? '' : ' · '.Dates::text($build['date'], DateForm::Day);
        $version = (string) $build['version'];
        $size = $build['installer_size'] === null ? '' : ' · '.number_format($build['installer_size'] / 1048576, 1).' MB';
        $signed = $key === ReleaseNotesPage::CHANNEL_RELEASE ? ' · Signed with Authenticode' : '';

        return [
            'key' => $key,
            'label' => $key === ReleaseNotesPage::CHANNEL_BETA ? 'Beta' : 'Release',
            'version' => $build['version'],
            'tabHref' => $tabHref,
            'pill' => match (true) {
                $installer === null => 'Windows desktop app & addon',
                $isBeta => "v{$version}{$day} · Early access build",
                default => "v{$version}{$day} · Signed & ready",
            },
            'buttonLabel' => match (true) {
                $installer === null => 'Download from GitHub',
                $isBeta => 'Download beta for Windows',
                default => 'Download for Windows',
            },
            'href' => $installer ?? $build['releases'],
            'isBeta' => $isBeta,
            'meta' => $installer === null
                ? 'The newest version could not be looked up just now.'
                : ($isBeta ? 'Beta version' : 'Version')." {$version}{$day} · Windows only{$size}{$signed}",
            'links' => $links,
        ];
    }

    /**
     * @return Preview
     */
    private static function preview(): array
    {
        return [
            'character' => ['name' => 'Maren Ashlow', 'line' => 'Lv 38 Warrior · 4d 0h played', 'progressPct' => 64, 'nextLevel' => '3h 59m', 'pace' => '12.8k XP/h', 'treasury' => '68g 24s'],
            'xpLevels' => [[3, 1, 2, 1], [4, 1, 3, 1], [4, 2, 3, 2], [5, 2, 3, 2], [5, 3, 4, 2], [6, 3, 4, 3], [6, 4, 5, 3], [7, 4, 5, 3], [7, 5, 5, 4], [8, 5, 6, 4], [8, 6, 6, 4], [9, 6, 7, 5], [9, 7, 7, 5], [10, 7, 8, 5], [10, 8, 8, 6], [11, 8, 9, 6]],
            'toast' => ['key' => 'unbroken', 'glyph' => 'shield', 'tier' => 3, 'tierLabel' => 'EPIC', 'name' => 'Unbroken', 'desc' => '35 levels reached without dying'],
            'trail' => [
                'zone' => 'Stranglethorn Vale · 38m session',
                'summary' => '126 kills · +8,100 XP · Lv 38',
                'tape' => ['30:24 Q Quest turned in +3,450 XP', '31:10 L Level 38 reached', '33:26 TF Flight path to Stormwind'],
            ],
            'clock' => '33:26',
            'tape' => [
                'LO 4 copper · loot window',
                'K Stranglethorn Vale +212 XP',
                'LO 11 copper · loot window',
                'L Level 38 reached',
                'K Stranglethorn Vale +218 XP',
                'Q Quest turned in +3,450 XP',
                'LO 7 copper · loot window',
                'K Stranglethorn Vale +205 XP',
                'TF Flight path to Stormwind',
            ],
            'feats' => [
                ['key' => 'trailblazer', 'glyph' => 'distance', 'name' => 'Trailblazer', 'tier' => 1, 'tierLabel' => 'UNCOMMON', 'pct' => 100],
                ['key' => 'summit', 'glyph' => 'level', 'name' => 'Summit', 'tier' => 2, 'tierLabel' => 'RARE', 'pct' => 100],
                ['key' => 'unbroken', 'glyph' => 'shield', 'name' => 'Unbroken', 'tier' => 3, 'tierLabel' => 'EPIC', 'pct' => 88],
                ['key' => 'veteran', 'glyph' => 'hours', 'name' => 'Veteran', 'tier' => 2, 'tierLabel' => 'RARE', 'pct' => 64],
            ],
        ];
    }

    /**
     * @return list<array{label: string, from: string, to: string, change: string}>
     */
    private static function impact(): array
    {
        return [
            ['label' => 'Damage per second', 'from' => '84.2', 'to' => '102.6', 'change' => '+21.8%'],
            ['label' => 'Time to kill', 'from' => '14.8s', 'to' => '11.9s', 'change' => '-2.9s'],
            ['label' => 'Downtime between pulls', 'from' => '6.4s', 'to' => '4.1s', 'change' => '-36%'],
        ];
    }

    /**
     * @return array{highlights: list<array{what: string, kept: string, wrap: bool}>, more: list<array{what: string, kept: string, wrap: bool}>}
     */
    private static function privacy(): array
    {
        return [
            'highlights' => [
                ['what' => 'Chat text and whispers', 'kept' => 'Message and word counts per channel.', 'wrap' => false],
                ['what' => 'Mail subjects and bodies', 'kept' => 'Who sent or received it, the money and the items.', 'wrap' => false],
                ['what' => 'Other players\' account names and account friend tags', 'kept' => 'Character names, with their guild where the game shows it: players you group, trade, mail or roll against, friends and ignored players, players you inspect and the gear they wear, players a /who search lists, other rows of a battleground scoreboard, and the character a hardcore death notice names. For players in your fights, the character GUID the combat log gives too.', 'wrap' => true],
            ],
            'more' => [
                ['what' => 'Screenshot images', 'kept' => 'The file name and the time. Scarlet takes screenshots only if you turn on "Take screenshots at key moments" in Settings. The app shows your screenshots on your PC and keeps small copies there; no image is uploaded.', 'wrap' => true],
                ['what' => 'Auction notification text', 'kept' => 'The item, the count and the price.', 'wrap' => false],
                ['what' => 'The text of UI errors', 'kept' => 'The error\'s name and how often it appeared.', 'wrap' => false],
                ['what' => 'Support ticket and report text, and who a report was about', 'kept' => 'That a report was sent, and its type.', 'wrap' => false],
                ['what' => 'Guild notes, the message of the day and rank names', 'kept' => 'Your rank number, and whether you are an officer or the leader.', 'wrap' => false],
                ['what' => 'Calendar titles, friend notes and group finder comments', 'kept' => 'Counts: invites waiting, list sizes, listings found.', 'wrap' => false],
            ],
        ];
    }
}
