<?php

namespace App\Actions\Earnings;

use App\Models\Account;
use App\Support\EarningsAnswer;
use App\Support\EarningsQuery;
use App\Support\EarningsScope;
use App\Support\EarningsSort;
use App\Support\GatherKind;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\SortDirection;
use App\Support\TabReads;
use Illuminate\Support\Carbon;

class ProfessionEarnings
{
    public function __construct(
        private readonly EarningsPrices $prices,
        private readonly GatheredWorth $gathered,
        private readonly CraftedWorth $crafted,
        private readonly GatherPlaces $places,
        private readonly EarningsItems $items,
        private readonly EarningsItemDetail $detail,
        private readonly ItemMarketDays $marketDays,
    ) {}

    /**
     * What one tab of the earnings page shows for the characters of the account, or of the one named: null when the name
     * is not one of the account's characters.
     */
    public function handle(Account $account, EarningsQuery $query): ?EarningsAnswer
    {
        /** @var array<int, string> $own */
        $own = $account->characters()->orderBy('name_key')->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all();
        $chosen = $query->character === null ? null : $this->idOf($own, $query->character);
        if ($query->character !== null && $chosen === null) {
            return null;
        }
        $scope = new EarningsScope($chosen === null ? array_keys($own) : [$chosen], $query->period->since());
        $prices = $this->prices->handle($scope);
        $gathered = $this->gathered->handle($scope, $prices);
        $crafted = $this->crafted->handle($scope, $prices);
        $professions = $this->professions($gathered, $crafted);
        $profession = $query->profession();
        $tab = new TabReads($gathered['days'], $crafted['days'], $profession);
        $kinds = $this->kinds($profession, $professions);
        $places = $profession?->gatherKind() === null ? null : $this->placesPage($scope, $prices, $query, $profession->gatherKind());
        $crafting = $profession !== null && $profession->gatherKind() === null;
        $items = $this->itemsPage($scope, $prices, $query, $profession, $crafting);
        $characters = $this->characters($tab, $own);

        return new EarningsAnswer(
            names: array_values($own),
            character: $chosen === null ? null : $own[$chosen],
            scannedAt: $prices->scannedAt,
            empty: $professions === [],
            professions: $professions,
            figures: $this->figures($tab, $gathered, $crafted, $professions, $profession, $places['total'] ?? 0),
            uncosted: $tab->uncosted(),
            characters: $characters,
            days: $this->days($tab, $query),
            places: $places,
            items: $items,
            calls: [
                'place' => $this->bestPlace($scope, $prices, $kinds),
                'item' => $this->bestItem($scope, $prices, $profession, $crafting),
                'profession' => $profession === null && $professions !== [] ? $professions[0] : null,
                'character' => count($characters) > 1 ? $this->bestCharacter($characters) : null,
            ],
            detail: $query->item === null ? null : $this->detail($scope, $prices, $profession, $query->item, $own),
        );
    }

    /** @param  array<int, string>  $own */
    private function idOf(array $own, string $name): ?int
    {
        foreach ($own as $id => $candidate) {
            if (strcasecmp($candidate, $name) === 0) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param  array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>}  $gathered
     * @param  array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, uncosted: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>}  $crafted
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
     * The gathering kinds the tab reads: its own, or every one with rows on the All tab.
     *
     * @param  list<array{slug: string, label: string, made: int, crafting: bool, seconds: float, rate: float|null}>  $professions
     * @return list<GatherKind>
     */
    private function kinds(?Profession $profession, array $professions): array
    {
        if ($profession !== null) {
            $kind = $profession->gatherKind();

            return $kind === null ? [] : [$kind];
        }
        $kinds = [];
        foreach ($professions as $row) {
            $kind = Profession::fromSlug($row['slug'])?->gatherKind();
            if ($kind !== null) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * @param  array{days: list<array{kind: string, character_id: int, day: string, worth: int}>, kinds: array<string, array{nodes: int, seconds: float}>}  $gathered
     * @param  array{days: list<array{line: int, character_id: int, day: string, crafts: int, items: int, ups: int, uncosted: int, worth: int, cost: int, profit: int}>, recipes: array<int, int>}  $crafted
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

    /**
     * What each day of the period made: the days of a week or a month, every one of them, or all time from the first day with rows.
     *
     * @return list<array{day: string, value: int}>
     */
    private function days(TabReads $tab, EarningsQuery $query): array
    {
        $byDay = $tab->madeByDay();
        $last = Carbon::now('UTC')->startOfDay();
        $first = $query->period->days() === null
            ? ($byDay === [] ? $last : Carbon::parse(array_key_first($byDay), 'UTC')->startOfDay())
            : $last->copy()->subDays($query->period->days() - 1);
        $rows = [];
        for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
            $rows[] = ['day' => $day->toDateString(), 'value' => $byDay[$day->toDateString()] ?? 0];
        }

        return $rows;
    }

    /** @return array{total: int, page: int, rows: list<array{rank: int, map: int, name: string|null, cx: int, cy: int, nodes: int, seconds: float, worth: int, rate: float|null, u: float, v: float}>} */
    private function placesPage(EarningsScope $scope, PriceBook $prices, EarningsQuery $query, GatherKind $kind): array
    {
        $page = $query->page;
        $read = $this->places->handle($scope, $prices, $kind, $query->placeSort, $page, EarningsQuery::PLACES_PER_PAGE);
        if ($read['rows'] === [] && $page > 1) {
            $page = 1;
            $read = $this->places->handle($scope, $prices, $kind, $query->placeSort, $page, EarningsQuery::PLACES_PER_PAGE);
        }
        $rows = [];
        foreach ($read['rows'] as $i => $row) {
            $rows[] = ['rank' => ($page - 1) * EarningsQuery::PLACES_PER_PAGE + $i + 1, ...$row];
        }

        return ['total' => $read['total'], 'page' => $page, 'rows' => $rows];
    }

    /** @return array{total: int, page: int, rows: list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, from: string|null}>} */
    private function itemsPage(EarningsScope $scope, PriceBook $prices, EarningsQuery $query, ?Profession $profession, bool $crafting): array
    {
        $page = $query->itemPage;
        $sort = $query->itemSort($crafting);
        $read = $this->items->handle($scope, $prices, $profession, $query->search, $sort, $query->dir, $page, EarningsQuery::ITEMS_PER_PAGE);
        if ($read['rows'] === [] && $page > 1) {
            $page = 1;
            $read = $this->items->handle($scope, $prices, $profession, $query->search, $sort, $query->dir, $page, EarningsQuery::ITEMS_PER_PAGE);
        }

        return ['total' => $read['total'], 'page' => $page, 'rows' => $this->withSource($read['rows'], $prices)];
    }

    /**
     * @param  list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null}>  $rows
     * @return list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null, from: string|null}>
     */
    private function withSource(array $rows, PriceBook $prices): array
    {
        return array_map(fn (array $row): array => [...$row, 'from' => $prices->from($row['item_id'])], $rows);
    }

    /**
     * @param  list<GatherKind>  $kinds
     * @return array<string, mixed>|null
     */
    private function bestPlace(EarningsScope $scope, PriceBook $prices, array $kinds): ?array
    {
        $best = null;
        foreach ($kinds as $kind) {
            $row = $this->places->handle($scope, $prices, $kind, EarningsSort::Rate, 1, 1)['rows'][0] ?? null;
            if ($row !== null && $row['rate'] !== null && ($best === null || $row['rate'] > $best['rate'])) {
                $best = [...$row, 'kind' => $kind->value];
            }
        }

        return $best;
    }

    /** @return array<string, mixed>|null */
    private function bestItem(EarningsScope $scope, PriceBook $prices, ?Profession $profession, bool $crafting): ?array
    {
        $sort = $crafting ? EarningsSort::Profit : EarningsSort::Worth;
        $row = $this->items->handle($scope, $prices, $profession, '', $sort, SortDirection::Desc, 1, 1)['rows'][0] ?? null;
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

        return $characters[0]['made'] <= 0 ? null : [...$characters[0], 'share' => $characters[0]['made'] / max(1, $total)];
    }

    /**
     * @param  array<int, string>  $own
     * @return array<string, mixed>|null
     */
    private function detail(EarningsScope $scope, PriceBook $prices, ?Profession $profession, int $item, array $own): ?array
    {
        $rows = $this->items->handle($scope, $prices, $profession, '', EarningsSort::Worth, SortDirection::Desc, 1, 8, $item)['rows'];
        if ($rows === []) {
            return null;
        }
        $read = $this->detail->handle($scope, $prices, $item);
        $crafted = array_values(array_filter($rows, fn (array $row): bool => GatherKind::tryFrom($row['prof']) === null));
        $costs = array_filter(array_column($crafted, 'cost'), fn (?int $cost): bool => $cost !== null);
        $profits = array_filter(array_column($crafted, 'profit'), fn (?int $profit): bool => $profit !== null);
        $quantity = array_sum(array_column($rows, 'quantity'));
        $worth = array_sum(array_column($rows, 'worth'));
        $days = $this->marketDays->handle($item);

        return [
            'item_id' => $item,
            'name' => $read['name'] ?? $rows[0]['name'],
            'quality' => $read['quality'] ?? $rows[0]['quality'],
            'quantity' => $quantity,
            'worth' => $worth,
            'each' => $prices->copper($item),
            'from' => $prices->from($item),
            'crafting' => $crafted !== [],
            'cost' => $costs === [] ? null : array_sum($costs),
            'profit' => $profits === [] ? null : array_sum($profits),
            'places' => $this->itemPlaces($scope, $prices, $rows, $item),
            'characters' => $this->itemCharacters($read['characters'], $own),
            'reagents' => $crafted === [] ? [] : $read['reagents'],
            'days' => $days,
        ];
    }

    /**
     * The places that gave the item, best gold per hour first.
     *
     * @param  list<array{prof: string, item_id: int, name: string|null, quality: int|null, quantity: int, each: int|null, worth: int|null, cost: int|null, profit: int|null}>  $rows
     * @return list<array<string, mixed>>
     */
    private function itemPlaces(EarningsScope $scope, PriceBook $prices, array $rows, int $item): array
    {
        $places = [];
        foreach ($rows as $row) {
            $kind = GatherKind::tryFrom($row['prof']);
            if ($kind === null) {
                continue;
            }
            foreach ($this->places->handle($scope, $prices, $kind, EarningsSort::Rate, 1, 5, $item)['rows'] as $place) {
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
