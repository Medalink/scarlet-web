<?php

namespace App\Support;

/**
 * What App\Actions\Earnings\ProfessionEarnings read for one visit, in copper, seconds and counts. Every list is already in
 * the order the page shows it, ranked at the basis the visit asked for (`prices`); every figure that has a price in it also
 * has its value at the other basis, under the key with an `other_` prefix.
 *
 * `professions`: the professions with rows, ranked by `made`: slug, label, made (gathered worth, or profit for crafting),
 * crafting, seconds (gathering time) and rate (copper an hour, null under five minutes).
 * `figures`: the tab's figure strip by key. `calls`: place, item, profession and character highlights, each null when
 * there is none. `detail`: the chosen item, null when none is chosen or the tab does not hold it.
 * `recordStart`: the first day of market prices on record, when the tab has a row before it.
 */
final readonly class EarningsAnswer
{
    /**
     * @param  list<string>  $names  every character of the account
     * @param  list<array{slug: string, label: string, made: int, other_made: int, crafting: bool, seconds: float, rate: float|null, other_rate: float|null}>  $professions
     * @param  array<string, int|float|null>  $figures
     * @param  list<array{name: string, made: int, other_made: int}>  $characters
     * @param  list<array{day: string, value: int, other: int}>  $days
     * @param  array{total: int, page: int, rows: list<array{rank: int, kind: string, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, other_worth: int, other_rate: float|null, other_rank: int|null, u: float|null, v: float|null}>}|null  $places
     * @param  array{total: int, page: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null, from: string|null}>}  $items
     * @param  array{place: array<string, mixed>|null, item: array<string, mixed>|null, profession: array<string, mixed>|null, character: array<string, mixed>|null}  $calls
     * @param  array<string, mixed>|null  $detail
     */
    public function __construct(
        public array $names,
        public ?string $character,
        public PriceBasis $prices,
        public ?string $scannedAt,
        public ?string $recordStart,
        public bool $empty,
        public array $professions,
        public array $figures,
        public int $noRecipe,
        public int $unpriced,
        public array $characters,
        public array $days,
        public bool $weekly,
        public ?array $places,
        public array $items,
        public array $calls,
        public ?array $detail,
    ) {}
}
