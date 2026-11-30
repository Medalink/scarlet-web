<?php

namespace App\Actions\Earnings;

use App\Support\EarningsScope;
use App\Support\EarningsSql;
use App\Support\NameKind;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class EarningsItemDetail
{
    public function __construct(private readonly RollupRead $read) {}

    /**
     * One item of the page in detail: its name and quality, how many each character gathered and crafted of it with the
     * worth, and the reagents of the recipe that crafted it most, each with its quantity, value and cost.
     *
     * @return array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, cost: int|null}>}
     */
    public function handle(EarningsScope $scope, PriceBook $prices, int $item): array
    {
        /** @var array{name: string|null, quality: int|null, characters: list<array{character_id: int, quantity: int, worth: int|null}>, reagents: list<array{item_id: int, name: string|null, quantity: int, each: int|null, cost: int|null}>} */
        return $this->read->kept('earnings-item', [...$scope->inputs(), 'prices' => $prices->key(), 'item' => $item], function () use ($scope, $prices, $item): array {
            $row = DB::table('items')->where('item_id', $item)->first(['quality']);

            return [
                'name' => $this->name($item),
                'quality' => $row === null || $row->quality === null ? null : (int) $row->quality,
                'characters' => $this->characters($scope, $prices, $item),
                'reagents' => $this->reagents($scope, $prices, $item),
            ];
        });
    }

    private function name(int $item): ?string
    {
        $name = DB::table('names')->where('kind', NameKind::Item->value)->where('id', $item)->orderByDesc('votes')->orderBy('name')->value('name');

        return $name === null ? null : (string) $name;
    }

    /** @return list<array{character_id: int, quantity: int, worth: int|null}> */
    private function characters(EarningsScope $scope, PriceBook $prices, int $item): array
    {
        $gathered = DB::select(<<<'SQL'
            select i.character_id, sum(i.quantity) as quantity
            from gather_items i
            SQL.' '.EarningsSql::PRODUCER.<<<'SQL'

            where i.counted and i.item_id = :item and i.character_id = any(:chars::bigint[])
              and (:since::timestamptz is null or (i.at >= :since::timestamptz and coalesce(pr.at, i.at) >= :since::timestamptz))
            group by i.character_id
            SQL, [...$scope->bindings(), 'item' => $item]);
        $crafted = DB::table('crafts')->where('counted', true)->where('item_id', $item)->whereIn('character_id', $scope->characters)
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $scope->since))
            ->groupBy('character_id')->selectRaw('character_id, sum(coalesce(quantity, 1)) as quantity');
        $each = $prices->copper($item);
        $totals = [];
        foreach ([...$gathered, ...$crafted->get()] as $row) {
            $totals[(int) $row->character_id] = ($totals[(int) $row->character_id] ?? 0) + (int) $row->quantity;
        }
        arsort($totals);

        return array_map(fn (int $id, int $quantity): array => ['character_id' => $id, 'quantity' => $quantity, 'worth' => $each === null ? null : $each * $quantity], array_keys($totals), $totals);
    }

    /** @return list<array{item_id: int, name: string|null, quantity: int, each: int|null, cost: int|null}> */
    private function reagents(EarningsScope $scope, PriceBook $prices, int $item): array
    {
        $recipe = DB::table('crafts')->where('counted', true)->where('item_id', $item)->whereNotNull('recipe_id')->whereIn('character_id', $scope->characters)
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $scope->since))
            ->groupBy('recipe_id')->orderByRaw('count(*) desc')->orderBy('recipe_id')->value('recipe_id');
        if ($recipe === null) {
            return [];
        }
        $rows = DB::table('recipe_reagents as r')->where('r.recipe_spell_id', $recipe)
            ->selectRaw('r.item_id, r.quantity, (select n.name from names n where n.kind = ? and n.id = r.item_id order by n.votes desc, n.name limit 1) as name', [NameKind::Item->value])
            ->orderBy('r.item_id')->get();

        return array_values(array_map(function (stdClass $row) use ($prices): array {
            $each = $prices->reagents[(int) $row->item_id]['copper'] ?? null;

            return ['item_id' => (int) $row->item_id, 'name' => $row->name === null ? null : (string) $row->name, 'quantity' => (int) $row->quantity, 'each' => $each, 'cost' => $each === null ? null : $each * (int) $row->quantity];
        }, $rows->all()));
    }
}
