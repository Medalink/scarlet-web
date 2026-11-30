<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\NameKind;
use App\Support\PriceBook;
use App\Support\Profession;
use App\Support\RollupRead;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class EarningsItemDetail
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * One item of the page in detail: its name and quality, how many each character gathered and crafted of it in the
     * tab with the worth, and the reagents of every costed craft of it in the tab, scope and period, each with the
     * quantity those crafts used, its value and its cost. `$profession` is the open tab, null for All.
     *
     * @return array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, from: string|null, cost: int|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, int $item, ?Profession $profession): array
    {
        /** @var array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, from: string|null, cost: int|null}>} */
        return $this->read->kept('earnings-item', [...$scope->inputs(), 'prices' => $prices->key(), 'item' => $item, 'profession' => $profession?->value], function () use ($scope, $prices, $item, $profession): array {
            $row = DB::table('items')->where('item_id', $item)->first(['quality']);

            return [
                'name' => $this->name($item),
                'quality' => $row === null || $row->quality === null ? null : (int) $row->quality,
                'characters' => $this->characters($scope, $prices, $item, $profession),
                'reagents' => $this->reagents($scope, $prices, $item, $profession),
            ];
        });
    }

    private function name(int $item): ?string
    {
        $name = DB::table('names')->where('kind', NameKind::Item->value)->where('id', $item)->orderByDesc('votes')->orderBy('name')->value('name');

        return $name === null ? null : (string) $name;
    }

    /**
     * The characters' units of the item in the tab: gathered units of the tab's kind and crafted units of its skill line,
     * both on the All tab.
     *
     * Raw SQL: the attempt that produced a gathered item is a lateral join the builder cannot express.
     *
     * @return list<array{character_id: int, quantity: int, worth: int|null}>
     */
    private function characters(EarningsScope $scope, PriceBook $prices, int $item, ?Profession $profession): array
    {
        $kind = $profession?->gatherKind();
        $gathered = $profession === null || $kind !== null ? DB::select(<<<'SQL'
            select i.character_id, sum(i.quantity) as quantity
            from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

            where i.counted and i.item_id = :item and i.character_id = any(:chars::bigint[])
              and (:gkind::text is null or i.kind = :gkind::text)
              and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
            group by i.character_id
            SQL, [...$scope->bindings(), 'item' => $item, 'gkind' => $kind?->value]) : [];
        $crafted = $profession === null || $kind === null ? DB::select(<<<'SQL'
            select c.character_id, sum(coalesce(c.quantity, 1)) as quantity
            from crafts c
            where c.counted and c.item_id = :item and c.character_id = any(:chars::bigint[])
              and (:line::int is null or c.profession_id = :line::int)
              and (:since::timestamptz is null or c.at >= :since::timestamptz)
            group by c.character_id
            SQL, [...$scope->bindings(), 'item' => $item, 'line' => $profession?->skillLine()]) : [];
        $each = $prices->copper($item);
        $totals = [];
        foreach ([...$gathered, ...$crafted] as $row) {
            $totals[(int) $row->character_id] = ($totals[(int) $row->character_id] ?? 0) + (int) $row->quantity;
        }
        arsort($totals);

        return array_map(fn (int $id, int $quantity): array => ['character_id' => $id, 'quantity' => $quantity, 'worth' => $each === null ? null : $each * $quantity], array_keys($totals), $totals);
    }

    /**
     * The reagents of the costed crafts of the item in the tab: a craft is costed when its recipe has reagents on record,
     * so a recipe with an empty list counts as none. The quantity of a reagent is its quantity in the recipe times those
     * crafts, and the costs add up to the item's cost figure.
     *
     * @return list<array{item_id: int, name: string|null, quantity: int, each: int|null, from: string|null, cost: int|null}>
     */
    private function reagents(EarningsScope $scope, PriceBook $prices, int $item, ?Profession $profession): array
    {
        if ($profession?->gatherKind() !== null) {
            return [];
        }
        $rows = DB::table('crafts as c')->join('recipe_reagents as r', 'r.recipe_spell_id', '=', 'c.recipe_id')
            ->where('c.counted', true)->where('c.item_id', $item)->whereIn('c.character_id', $scope->characters)
            ->when($profession !== null, fn (Builder $query): Builder => $query->where('c.profession_id', $profession?->skillLine()))
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('c.at', '>=', $scope->since))
            ->groupBy('r.item_id')->orderBy('r.item_id')
            ->selectRaw('r.item_id, sum(r.quantity) as quantity, (select n.name from names n where n.kind = ? and n.id = r.item_id order by n.votes desc, n.name limit 1) as name', [NameKind::Item->value])
            ->get();

        return array_values(array_map(function (stdClass $row) use ($prices): array {
            $each = $prices->reagents[(int) $row->item_id]['copper'] ?? null;
            $quantity = (int) $row->quantity;

            return ['item_id' => (int) $row->item_id, 'name' => $row->name === null ? null : (string) $row->name, 'quantity' => $quantity, 'each' => $each, 'from' => $prices->reagents[(int) $row->item_id]['from'] ?? null, 'cost' => $each === null ? null : $each * $quantity];
        }, $rows->all()));
    }
}
