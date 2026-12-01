<?php

namespace App\Support\Compare;

/**
 * What one comparison read: the two sides and, for each figure with data on both, the rows of each side as
 * `['at' => level, source, feat or dungeon, 'value' => float, 'second' => float|null]`. A figure missing from `rows` has no data
 * on one side and is not drawn.
 */
final readonly class Comparison
{
    /**
     * @param  list<Side>  $sides
     * @param  array<string, array{0: list<array{at: int|string, value: float, second?: float}>, 1: list<array{at: int|string, value: float, second?: float}>}>  $rows  by `Figure` value
     */
    public function __construct(
        public Mode $mode,
        public array $sides,
        public array $rows,
    ) {}

    public function bothFound(): bool
    {
        return $this->sides[0]->found && $this->sides[1]->found;
    }
}
