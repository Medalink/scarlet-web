<?php

namespace App\Support\Card;

use App\Actions\Public\Character\SessionTotals;
use App\Actions\Rollups\RulesetSummaries;
use App\Models\Character;
use App\View\Format;
use App\View\Sc\ClassColor;

/** The card of /c/{name}: what the page's head shows a visitor, for a character who made their page public. */
final class CharacterFace implements CardFace
{
    public function __construct(private readonly SessionTotals $totals) {}

    public function open(string $key): ?CardSubject
    {
        $character = $this->find($key);

        return $character === null ? null : new CardSubject($character->name, substr(md5(implode('|', [
            $character->name, $character->class, $character->race, $character->level, $character->played_seconds, $character->recorded_seconds,
            $character->played_known, $character->sessions_decoded, $character->updated_at?->getTimestamp(),
        ])), 0, 12), $character);
    }

    public function paint(CardSubject $subject, Canvas $canvas): void
    {
        /** @var Character $character */
        $character = $subject->entity;
        $totals = $this->totals->handle($character->id);
        $color = ClassColor::of($character->class);
        CardSheet::draw($canvas, 'Character');

        $name = $canvas->fit(Format::characterName($character->name), 124, CardFont::Display, CardSheet::RIGHT - CardSheet::LEFT);
        $canvas->text($name, CardSheet::LEFT, 250, 124, CardFont::Display, $color, 800);
        $canvas->text(Format::character($character->level, $character->race, $character->class), CardSheet::LEFT, 306, 36, CardFont::Body, CardColor::TEXT);
        $this->rule($canvas, $character->level, $color);

        $seconds = $character->played_known ? $character->played_seconds : $character->recorded_seconds;
        $tiles = [['Played', Format::duration($seconds)], ['Kills', Format::number($totals['kills'])], ['Quests', Format::number($totals['quests'])], ['Deaths', Format::number($totals['deaths'])]];
        $column = (CardSheet::RIGHT - CardSheet::LEFT) / count($tiles);
        foreach ($tiles as $at => [$label, $value]) {
            $x = CardSheet::LEFT + $at * $column;
            $canvas->text($label, $x, 478, 24, CardFont::Body, CardColor::MUTED);
            $canvas->text($value, $x, 546, 72, CardFont::Display, CardColor::FG, 800);
        }
    }

    private function rule(Canvas $canvas, ?int $level, string $color): void
    {
        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $cap = RulesetSummaries::TARGET_LEVEL;
        $canvas->rect(CardSheet::LEFT, 372, $width, 2, CardColor::LINE, 0.13);
        foreach ([1, 20, 40, $cap] as $tick) {
            $x = CardSheet::LEFT + ($tick - 1) / ($cap - 1) * $width;
            $canvas->rect($x - 1, 364, 2, 18, CardColor::LINE, 0.25);
            $label = (string) $tick;
            $canvas->text($label, min($x - $canvas->width($label, 20, CardFont::Mono) / 2, CardSheet::RIGHT - $canvas->width($label, 20, CardFont::Mono)), 410, 20, CardFont::Mono, CardColor::MUTED);
        }
        if ($level === null || $level < 1) {
            return;
        }
        $at = CardSheet::LEFT + (min($level, $cap) - 1) / ($cap - 1) * $width;
        $canvas->rect(CardSheet::LEFT, 371, $at - CardSheet::LEFT, 4, $color);
        $canvas->dot($at, 373, 9, $color);
    }

    private function find(string $key): ?Character
    {
        $character = Character::query()->where('name_key', Character::keyFor($key))->first();

        return $character !== null && $character->visibleTo(null) ? $character : null;
    }
}
