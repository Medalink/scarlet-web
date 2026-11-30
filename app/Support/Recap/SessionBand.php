<?php

namespace App\Support\Recap;

use App\Support\RateKind;

/**
 * One card of /account/sessions (Session bands in DESIGN.md): an account run with the facts the band draws, read without building a recap.
 * `cast` lists the characters of the run, the main one first, each with its level at the start and end and its own rate. `columns` is filled for the hero only.
 * `mates` is the `With` row: at most `BandMates::SHOWN` other players of the run and the count of the rest, or null when the run has none.
 */
final readonly class SessionBand
{
    /**
     * @param  array{rule: string, text: string}  $title
     * @param  array{name: string, more: int}|null  $zone
     * @param  array<string, mixed>|null  $map  RecapView::route with art
     * @param  list<array{name: string, class: string, level: array{0: int, 1: int}, played: int, rate: array{kind: RateKind, perHour: int}|null}>  $cast
     * @param  list<array{0: int, 1: string}>  $totals  a value and its label, a zero left out
     * @param  int  $earned  the copper the run took in, drawn with the totals when the rate counts gold
     * @param  int  $spent  the copper the run paid out
     * @param  list<int>  $columns
     * @param  array{top: list<array{name: string, class: string|null, friend: bool, guild: bool, secs: int}>, more: int}|null  $mates
     */
    public function __construct(
        public int $start,
        public int $end,
        public int $played,
        public string $href,
        public array $title,
        public ?array $zone,
        public ?array $map,
        public array $cast,
        public array $totals,
        public int $earned = 0,
        public int $spent = 0,
        public array $columns = [],
        public ?array $mates = null,
    ) {}

    /**
     * The rate of the main character, the figure of the card.
     *
     * @return array{kind: RateKind, perHour: int}|null
     */
    public function headline(): ?array
    {
        return $this->cast[0]['rate'];
    }
}
