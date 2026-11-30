<?php

namespace App\Support;

/**
 * The gathered and crafted day rows of one tab of the earnings page and the sums the tab shows. The All tab holds every
 * row, a gathering tab the rows of its kind, a crafting tab the rows of its skill line.
 */
final class TabReads
{
    /** @var list<array{kind: string, character_id: int, day: string, worth: int}> */
    private array $gathered;

    /** @var list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int}> */
    private array $crafted;

    /**
     * @param  list<array{kind: string, character_id: int, day: string, worth: int}>  $gathered
     * @param  list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int}>  $crafted
     */
    public function __construct(array $gathered, array $crafted, private readonly ?Profession $profession)
    {
        $kind = $profession?->gatherKind();
        $line = $profession?->skillLine();
        $this->gathered = array_values(array_filter($gathered, fn (array $row): bool => $profession === null || $row['kind'] === $kind?->value));
        $this->crafted = array_values(array_filter($crafted, fn (array $row): bool => $profession === null || ($kind === null && $row['line'] === $line)));
    }

    public function gatheredWorth(): int
    {
        return array_sum(array_column($this->gathered, 'worth'));
    }

    public function profit(): int
    {
        return array_sum(array_column($this->crafted, 'profit'));
    }

    public function craftedWorth(): int
    {
        return array_sum(array_column($this->crafted, 'worth'));
    }

    public function cost(): int
    {
        return array_sum(array_column($this->crafted, 'cost'));
    }

    public function craftedItems(): int
    {
        return array_sum(array_column($this->crafted, 'items'));
    }

    public function ups(): int
    {
        return array_sum(array_column($this->crafted, 'ups'));
    }

    /** The crafts with no recipe on record, which cost and profit leave out. */
    public function noRecipe(): int
    {
        return array_sum(array_column($this->crafted, 'no_recipe'));
    }

    /** The crafts of a recipe with a reagent of no value, or of an item with no value, which cost and profit leave out. */
    public function unpriced(): int
    {
        return array_sum(array_column($this->crafted, 'unpriced'));
    }

    /** The crafts with a cost and a worth, whose cost and profit the tab counts. */
    public function costed(): int
    {
        return array_sum(array_column($this->crafted, 'costed'));
    }

    public function characterCount(): int
    {
        return count(array_unique(array_column($this->gathered, 'character_id')));
    }

    /**
     * The time of the tab's gathering: every kind on the All tab, the tab's kind, or none on a crafting tab.
     *
     * @param  array<string, array{nodes: int, seconds: float}>  $kinds
     */
    public function seconds(array $kinds): float
    {
        $kind = $this->profession?->gatherKind();
        if ($this->profession !== null && $kind === null) {
            return 0.0;
        }

        return array_sum(array_column($kind === null ? $kinds : array_intersect_key($kinds, [$kind->value => true]), 'seconds'));
    }

    /**
     * What each character made on the tab: gathered worth and crafting profit.
     *
     * @return array<int, int>
     */
    public function madeByCharacter(): array
    {
        $made = [];
        foreach ($this->gathered as $row) {
            $made[$row['character_id']] = ($made[$row['character_id']] ?? 0) + $row['worth'];
        }
        foreach ($this->crafted as $row) {
            $made[$row['character_id']] = ($made[$row['character_id']] ?? 0) + $row['profit'];
        }

        return $made;
    }

    /**
     * The worth gathered and the profit crafted on each UTC day, oldest first.
     *
     * @return array<string, int>
     */
    public function madeByDay(): array
    {
        $worth = [];
        foreach ($this->gathered as $row) {
            $worth[$row['day']] = ($worth[$row['day']] ?? 0) + $row['worth'];
        }
        foreach ($this->crafted as $row) {
            $worth[$row['day']] = ($worth[$row['day']] ?? 0) + $row['profit'];
        }
        ksort($worth);

        return $worth;
    }
}
