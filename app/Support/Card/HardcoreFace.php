<?php

namespace App\Support\Card;

use App\Actions\Public\HardcoreDeaths;
use App\Actions\Rollups\RulesetSummaries;
use App\Models\Ruleset;
use App\Models\RulesetKind;
use App\View\Format;

/** The card of the hardcore ruleset's /stats/hardcore page: how many deaths are recorded and the deaths at each level, as the page's chart shows them. No death is named. Key: the ruleset slug `hardcore`. */
final class HardcoreFace implements CardFace
{
    private const int BARS_TOP = 372;

    private const int BARS_BOTTOM = 500;

    public function __construct(private readonly HardcoreDeaths $deaths) {}

    public function stamp(string $key): ?string
    {
        if (! $this->known($key)) {
            return null;
        }

        return substr(md5(json_encode($this->deaths->handle()) ?: ''), 0, 12);
    }

    public function paint(string $key, Canvas $canvas): void
    {
        if (! $this->known($key)) {
            return;
        }
        $deaths = $this->deaths->handle();
        CardSheet::draw($canvas, 'Hardcore');

        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $canvas->text('Hardcore deaths', CardSheet::LEFT, 226, 104, CardFont::Display, CardColor::FG, 800);
        $sub = $deaths['total'] === 0 ? 'No hardcore deaths recorded yet.' : Format::count($deaths['total'], 'death').' recorded, each counted once.';
        $canvas->text($sub, CardSheet::LEFT, 282, 34, CardFont::Body, CardColor::TEXT);
        if ($deaths['levels'] === []) {
            return;
        }

        $top = max(RulesetSummaries::TARGET_LEVEL, ...array_keys($deaths['levels']));
        $peak = max(1, ...array_values($deaths['levels']));
        $canvas->text('Deaths at each level', CardSheet::LEFT, 350, 22, CardFont::Body, CardColor::MUTED);
        $canvas->rect(CardSheet::LEFT, self::BARS_BOTTOM, $width, 2, CardColor::LINE, 0.13);
        $column = $width / $top;
        for ($level = 1; $level <= $top; $level++) {
            $count = $deaths['levels'][$level] ?? 0;
            if ($count === 0) {
                continue;
            }
            $height = max(3.0, $count / $peak * (self::BARS_BOTTOM - self::BARS_TOP));
            $canvas->rect(CardSheet::LEFT + ($level - 1) * $column + 1, self::BARS_BOTTOM - $height, $column - 2, $height, CardColor::ACCENT);
        }
        foreach ([1, 20, 40, RulesetSummaries::TARGET_LEVEL] as $level) {
            $x = CardSheet::LEFT + ($level - 0.5) * $column;
            $label = (string) $level;
            $canvas->text($label, min($x - $canvas->width($label, 20, CardFont::Mono) / 2, CardSheet::RIGHT - $canvas->width($label, 20, CardFont::Mono)), 530, 20, CardFont::Mono, CardColor::MUTED);
        }
    }

    private function known(string $key): bool
    {
        return $key === RulesetKind::Hardcore->value && Ruleset::query()->whereNull('merged_into')->where('key', $key)->exists();
    }
}
