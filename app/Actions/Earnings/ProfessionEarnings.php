<?php

namespace App\Actions\Earnings;

use App\Models\Account;
use App\Support\EarningsAnswer;
use App\Support\EarningsDays;
use App\Support\EarningsQuery;
use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\GatherKind;
use App\Support\PriceBasis;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\SortDirection;
use App\Support\TabReads;
use Illuminate\Support\Carbon;

class ProfessionEarnings
{
    public function __construct(
        private readonly ResolveEarningsSubject $subject,
        private readonly RankedPlaces $ranked,
        private readonly EarningsPrices $prices,
        private readonly GatheredWorth $gathered,
        private readonly CraftedWorth $crafted,
        private readonly GatherPlaces $places,
        private readonly EarningsItems $items,
        private readonly EarningsItemDetail $detail,
        private readonly ItemSalesHoldings $sold,
        private readonly ItemMarketDays $marketDays,
    ) {}

    /**
     * What one tab of the earnings page shows for the characters of the account, or of the one named: null when the name
     * is not one of the account's characters.
     */
    public function handle(Account $account, EarningsQuery $query): ?EarningsAnswer
    {
        $subject = $this->subject->handle($account, $query->character, $query->period);
        if ($subject === null) {
            return null;
        }
        $own = $subject->own;
        $scope = $subject->scope;
        $prices = $this->prices->handle($scope);
        $basis = $query->prices;
        $gathered = $this->gathered->handle($scope, $prices, $basis);
        $crafted = $this->crafted->handle($scope, $prices, $basis);
        $professions = $this->professions($gathered, $crafted);
        $profession = $query->profession();
        $tab = new TabReads($gathered['days'], $crafted['days'], $profession);
        $places = $profession?->gatherKind() === null ? null : $this->ranked->handle($scope, $prices, $basis, $profession->gatherKind(), $query->placeSort, $query->page);
        $crafting = $profession !== null && $profession->gatherKind() === null;
        $items = $this->itemsPage($scope, $prices, $basis, $query, $profession, $crafting);
        $characters = $this->characters($tab, $own);
        $days = EarningsDays::build($tab->madeByDay(), $query->period, Carbon::now('UTC')->startOfDay());

        return new EarningsAnswer(
            names: array_values($own),
            character: $subject->character(),
            scannedAt: $prices->scannedAt,
            empty: $professions === [],
            professions: $professions,
            figures: $this->figures($tab, $gathered, $crafted, $professions, $profession, $places['total'] ?? 0),
            noRecipe: $tab->noRecipe(),
            unpriced: $tab->unpriced(),
            characters: $characters,
            days: $days['list'],
            weekly: $days['weekly'],
            places: $places,
            items: $items,
            calls: [
                'place' => $this->bestPlace($scope, $prices, $basis, $profession),
                'item' => $this->bestItem($scope, $prices, $basis, $profession, $crafting),
                'profession' => $profession === null && $professions !== [] ? $professions[0] : null,
                'character' => count($characters) > 1 ? $this->bestCharacter($characters) : null,
            ],
            detail: $query->item === null ? null : $this->detail($scope, $prices, $basis, $profession, $query->item, $own),
        );
    }

    /**
     * @param  array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>}  $gathered
     * @param  array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>}  $crafted
     * @return list<array{slug: string, label: string, made: int, crafting: bool, seconds: float, rate: float|null}>
     */
    private function professions(array $gathered, array $crafted): array
    {
        $worth = [];
        foreach ($gathered['days'] as $day) {
            $worth[$day['kind']] = ($worth[$day['kind']] ?? 0) + $day['worth'];
        }
        $profit = [];
        foreach ($crafted['days'] as $day) {
            $profit[$day['line']] = ($profit[$day['line']] ?? 0) + $day['profit'];
        }
        $rows = [];
        foreach (Profession::withPages() as $profession) {
            $kind = $profession->gatherKind();
            $line = $profession->skillLine();
            if ($kind !== null && ! isset($gathered['kinds'][$kind->value]) && ! isset($worth[$kind->value])) {
                continue;
            }
            if ($kind === null && ($line === null || ! isset($profit[$line]))) {
                continue;
            }
            $made = $kind === null ? $profit[$line] : ($worth[$kind->value] ?? 0);
            $seconds = $kind === null ? 0.0 : ($gathered['kinds'][$kind->value]['seconds'] ?? 0.0);
            $rows[] = ['slug' => (string) $profession->slug(), 'label' => $profession->value, 'made' => $made, 'crafting' => $kind === null, 'seconds' => $seconds, 'rate' => $this->rate($made, $seconds)];
        }
        usort($rows, fn (array $a, array $b): int => [$b['made'], $a['label']] <=> [$a['made'], $b['label']]);

        return $rows;
    }

    private function rate(int|float $worth, float $seconds): ?float
    {
        return $seconds >= GatherPlaces::MIN_SECONDS ? $worth / ($seconds / 3600) : null;
    }

    /**
     * @param  array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>}  $gathered
     * @param  array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, no_recipe: int, unpriced: int, costed: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>}  $crafted
     * @param  list<array{slug: string, label: string, made: int, crafting: bool, seconds: float, rate: float|null}>  $professions
     * @return array<string, int|float|null>
     */
    private function figures(TabReads $tab, array $gathered, array $crafted, array $professions, ?Profession $profession, int $places): array
    {
        $seconds = $tab->seconds($gathered['kinds']);
        $kind = $profession?->gatherKind();
        if ($profession === null) {
            return ['earned' => $tab->gatheredWorth() + $tab->profit(), 'gathered' => $tab->gatheredWorth(), 'profit' => $tab->profit(), 'rate' => $this->rate($tab->gatheredWorth(), $seconds), 'seconds' => $seconds, 'professions' => count($professions)];
        }
        if ($kind !== null) {
            return ['gathered' => $tab->gatheredWorth(), 'rate' => $this->rate($tab->gatheredWorth(), $seconds), 'seconds' => $seconds, 'nodes' => $gathered['kinds'][$kind->value]['nodes'] ?? 0, 'places' => $places, 'characters' => $tab->characterCount()];
        }

        return ['worth' => $tab->craftedWorth(), 'cost' => $tab->cost(), 'profit' => $tab->profit(), 'costed' => $tab->costed(), 'items' => $tab->craftedItems(), 'recipes' => $crafted['recipes'][(int) $profession->skillLine()] ?? 0, 'ups' => $tab->ups()];
    }

    /**
     * @param  array<int, string>  $own
     * @return list<array{name: string, made: int}>
     */
    private function characters(TabReads $tab, array $own): array
    {
        $rows = [];
        foreach ($tab->madeByCharacter() as $id => $made) {
            if (isset($own[$id])) {
                $rows[] = ['name' => $own[$id], 'made' => $made];
            }
        }
        usort($rows, fn (array $a, array $b): int => [$b['made'], $a['name']] <=> [$a['made'], $b['name']]);

        return $rows;
    }

    /** @return array{total: int, page: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null, from: string|null}>} */
    private function itemsPage(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, EarningsQuery $query, ?Profession $profession, bool $crafting): array
    {
        $page = $query->itemPage;
        $sort = $query->itemSort($crafting);
        $read = $this->items->handle($scope, $prices, $basis, $profession, $query->search, $sort, $query->dir, $page, EarningsQuery::ITEMS_PER_PAGE);
        if ($read['rows'] === [] && $page > 1) {
            $page = 1;
            $read = $this->items->handle($scope, $prices, $basis, $profession, $query->search, $sort, $query->dir, $page, EarningsQuery::ITEMS_PER_PAGE);
        }

        return ['total' => $read['total'], 'page' => $page, 'rows' => $this->withSource($read['rows'], $prices)];
    }

    /**
     * @param  list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null}>  $rows
     * @return list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null, from: string|null}>
     */
    private function withSource(array $rows, PriceBook $prices): array
    {
        return array_map(fn (array $row): array => [...$row, 'from' => $prices->from($row['item_id'])], $rows);
    }

    /**
     * The place of the best gold per hour among the places of the tab, read once for every gathering kind of the All tab; null on a crafting tab.
     *
     * @return array<string, mixed>|null
     */
    private function bestPlace(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?Profession $profession): ?array
    {
        if ($profession !== null && $profession->gatherKind() === null) {
            return null;
        }
        $row = $this->places->handle($scope, $prices, $basis, $profession?->gatherKind(), EarningsSort::Rate, 1, 1)['rows'][0] ?? null;

        return $row === null || $row['rate'] === null ? null : $row;
    }

    /** @return array<string, mixed>|null */
    private function bestItem(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?Profession $profession, bool $crafting): ?array
    {
        $sort = $crafting ? EarningsSort::Profit : EarningsSort::Worth;
        $row = $this->items->handle($scope, $prices, $basis, $profession, '', $sort, SortDirection::Desc, 1, 1)['rows'][0] ?? null;
        if ($row === null) {
            return null;
        }
        $value = $crafting ? $row['profit'] : $row['worth'];

        return $value === null || $value <= 0 ? null : [...$row, 'from' => $prices->from($row['item_id'])];
    }

    /**
     * @param  list<array{name: string, made: int}>  $characters
     * @return array<string, mixed>|null
     */
    private function bestCharacter(array $characters): ?array
    {
        $total = array_sum(array_column($characters, 'made'));
        $top = $characters[0]['made'];
        $share = $total > 0 ? $top / $total : null;

        return $top <= 0 ? null : [...$characters[0], 'share' => $share !== null && $share <= 1 ? $share : null];
    }

    /**
     * @param  array<int, string>  $own
     * @return array<string, mixed>|null
     */
    private function detail(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, ?Profession $profession, int $item, array $own): ?array
    {
        $rows = $this->items->handle($scope, $prices, $basis, $profession, '', EarningsSort::Worth, SortDirection::Desc, 1, 8, $item)['rows'];
        if ($rows === []) {
            return null;
        }
        $read = $this->detail->handle($scope, $prices, $basis, $item, $profession);
        $crafted = array_values(array_filter($rows, fn (array $row): bool => GatherKind::tryFrom($row['prof']) === null));
        $quantity = array_sum(array_column($rows, 'quantity'));
        $worth = $this->total($rows, 'worth');
        $otherWorth = $this->total($rows, 'other_worth');
        $days = $this->marketDays->handle($item);

        return [
            'item_id' => $item,
            'name' => $read['name'] ?? $rows[0]['name'],
            'quality' => $read['quality'] ?? $rows[0]['quality'],
            'quantity' => $quantity,
            'worth' => $worth,
            'other_worth' => $otherWorth,
            'each' => $worth === null || $quantity === 0 ? null : (int) round($worth / $quantity),
            'other_each' => $otherWorth === null || $quantity === 0 ? null : (int) round($otherWorth / $quantity),
            'from' => $prices->from($item),
            'crafting' => count($crafted) === count($rows),
            'mixed' => $crafted !== [] && count($crafted) < count($rows),
            'cost' => $this->total($crafted, 'cost'),
            'other_cost' => $this->total($crafted, 'other_cost'),
            'profit' => $this->total($crafted, 'profit'),
            'other_profit' => $this->total($crafted, 'other_profit'),
            'places' => $this->itemPlaces($scope, $prices, $basis, $rows, $item),
            'characters' => $this->itemCharacters($read['characters'], $own),
            'reagents' => $read['reagents'],
            'sold' => $this->sold->handle($scope, $prices, $basis, $item, $profession),
            'days' => $days,
        ];
    }

    /**
     * The sum of one figure over the rows that have it, null when none does.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function total(array $rows, string $key): ?int
    {
        $values = array_filter(array_column($rows, $key), fn (mixed $value): bool => $value !== null);

        return $values === [] ? null : (int) array_sum($values);
    }

    /**
     * The places that gave the item, best gold per hour first.
     *
     * @param  list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, other_each: int|null, other_worth: int|null, other_cost: int|null, other_profit: int|null}>  $rows
     * @return list<array<string, mixed>>
     */
    private function itemPlaces(EarningsScope $scope, PriceBook $prices, PriceBasis $basis, array $rows, int $item): array
    {
        $places = [];
        foreach ($rows as $row) {
            $kind = GatherKind::tryFrom($row['prof']);
            if ($kind === null) {
                continue;
            }
            foreach ($this->places->handle($scope, $prices, $basis, $kind, EarningsSort::Rate, 1, 5, $item)['rows'] as $place) {
                $places[] = [...$place, 'kind' => $kind->value];
            }
        }
        usort($places, fn (array $a, array $b): int => [$b['rate'] ?? -1.0, $b['worth']] <=> [$a['rate'] ?? -1.0, $a['worth']]);

        return array_slice($places, 0, 5);
    }

    /**
     * @param  list<array{character_id: int, quantity: int, worth: int|null}>  $rows
     * @param  array<int, string>  $own
     * @return list<array{name: string, quantity: int, worth: int|null}>
     */
    private function itemCharacters(array $rows, array $own): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (isset($own[$row['character_id']])) {
                $out[] = ['name' => $own[$row['character_id']], 'quantity' => $row['quantity'], 'worth' => $row['worth']];
            }
        }

        return $out;
    }
}
