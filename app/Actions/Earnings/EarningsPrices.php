<?php

namespace App\Actions\Earnings;

use App\Actions\Public\ItemValues;
use App\Support\EarningsScope;
use App\Support\PriceBook;
use App\Support\RollupRead;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EarningsPrices
{
    public function __construct(private readonly RollupRead $read, private readonly ItemValues $items, private readonly ReagentValues $reagents) {}

    /** What every item gathered or crafted in the scope, and every reagent of its recipes, is worth today. */
    public function handle(EarningsScope $scope): PriceBook
    {
        /** @var array{items: array<int, array{copper: int, from: string}>, reagents: array<int, array{copper: int, from: string}>, scanned_at: string|null} $read */
        $read = $this->read->kept('earnings-prices', $scope->inputs(), function () use ($scope): array {
            $items = $this->items->handle($this->ids($this->gathered($scope)->union($this->crafted($scope))));
            $reagents = $this->reagents->handle($this->ids($this->reagentItems($scope)));

            return [
                'items' => $items['values'],
                'reagents' => $reagents['values'],
                'scanned_at' => max($items['scanned_at'] ?? '', $reagents['scanned_at'] ?? '') ?: null,
            ];
        });

        return new PriceBook($read['items'], $read['reagents'], $read['scanned_at']);
    }

    /** @return list<int> */
    private function ids(Builder $query): array
    {
        return array_values(array_map(fn (mixed $id): int => (int) $id, $query->pluck('item_id')->all()));
    }

    private function gathered(EarningsScope $scope): Builder
    {
        return DB::table('gather_items')->where('counted', true)->whereIn('character_id', $scope->characters)
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $scope->since))
            ->select('item_id')->distinct();
    }

    private function crafted(EarningsScope $scope): Builder
    {
        return DB::table('crafts')->where('counted', true)->whereNotNull('item_id')->whereIn('character_id', $scope->characters)
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('at', '>=', $scope->since))
            ->select('item_id')->distinct();
    }

    private function reagentItems(EarningsScope $scope): Builder
    {
        return DB::table('crafts as c')->join('recipe_reagents as r', 'r.recipe_spell_id', '=', 'c.recipe_id')
            ->where('c.counted', true)->whereIn('c.character_id', $scope->characters)
            ->when($scope->since !== null, fn (Builder $query): Builder => $query->where('c.at', '>=', $scope->since))
            ->select('r.item_id')->distinct();
    }
}
