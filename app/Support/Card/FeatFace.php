<?php

namespace App\Support\Card;

use App\Actions\Feats\ExportCatalog;
use App\Actions\Feats\ReadFeatShares;
use App\Support\Feat;
use App\Support\FeatText;
use App\View\Pages\FeatsPage;

/** The card of /feats/{key}: the feat's name, what it counts and its five tiers with the share of characters at each, as the page's ladder shows them. No character is named. Key: the feat key. */
final class FeatFace implements CardFace
{
    public function __construct(private readonly ExportCatalog $catalog, private readonly ReadFeatShares $shares) {}

    public function open(string $key): ?CardSubject
    {
        $entry = $this->entry($key);

        return $entry === null ? null : new CardSubject($key, CardStamp::of($entry), $entry);
    }

    public function paint(CardSubject $subject, Canvas $canvas): void
    {
        /** @var array<string, mixed> $entry */
        $entry = $subject->entity;
        $feat = Feat::from((string) $entry['key']);
        CardSheet::draw($canvas, 'Feat');

        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $canvas->text($canvas->fit((string) $entry['name'], 112, CardFont::Display, $width), CardSheet::LEFT, 236, 112, CardFont::Display, CardColor::FG, 800);
        $canvas->text($canvas->fit((string) $entry['collection'], 28, CardFont::Body, $width), CardSheet::LEFT, 282, 28, CardFont::Body, CardColor::MUTED);
        foreach ($canvas->wrap($this->line($entry), 34, CardFont::Body, $width, 2) as $at => $line) {
            $canvas->text($line, CardSheet::LEFT, 340 + $at * 44, 34, CardFont::Body, CardColor::TEXT);
        }

        $thresholds = $entry['thresholds'];
        $column = $width / count(Feat::TIERS);
        foreach (Feat::TIERS as $at => $tier) {
            $x = CardSheet::LEFT + $at * $column;
            $top = $at === count(Feat::TIERS) - 1;
            $canvas->rect($x, 436, $column - 16, 3, $top ? CardColor::ACCENT : CardColor::LINE, $top ? 1.0 : 0.25);
            $canvas->text($tier, $x, 478, 24, CardFont::Body, $top ? CardColor::SOFT : CardColor::MUTED);
            $canvas->text($canvas->fit(FeatText::readable($feat, $thresholds[$at]), 56, CardFont::Display, $column - 20), $x, 538, 56, CardFont::Display, CardColor::FG, 800);
            $share = $entry['shares'][$at] ?? null;
            if ($share !== null) {
                $canvas->text(FeatsPage::percent((float) $share).' hold it', $x, 562, 18, CardFont::Mono, CardColor::MUTED);
            }
        }
    }

    /** @param  array<string, mixed>  $entry */
    private function line(array $entry): string
    {
        $spells = $entry['spells'] ?? [];
        if (is_array($spells) && $spells !== []) {
            return 'Counts casts of '.str_replace('*', '…', implode(', ', $spells)).'.';
        }

        return 'Counts '.$entry['many'].'.';
    }

    /** @return array<string, mixed>|null */
    private function entry(string $key): ?array
    {
        foreach ($this->catalog->handle()['feats'] as $entry) {
            if ($entry['key'] === $key) {
                return $entry + ['shares' => $this->shares->handle([$key])[$key] ?? null];
            }
        }

        return null;
    }
}
