<?php

namespace App\Actions\Public;

use App\Support\GearSlot;
use App\Support\NameKind;
use Illuminate\Support\Facades\DB;

/** What a character wears (`character_gear`), each slot with the stored facts of its item and gems, for the Gear section of its page. */
class CharacterGear
{
    /**
     * The slots with a row, by slot number; empty when the character has none.
     *
     * @return array<int, array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}>
     */
    public function handle(int $characterId): array
    {
        $rows = DB::table('character_gear')->where('character_id', $characterId)->whereIn('slot', array_map(fn (GearSlot $slot): int => $slot->value, GearSlot::cases()))->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $gems = [];
        foreach ($rows as $row) {
            $gems[(int) $row->slot] = $this->gemIds((string) $row->gems);
        }
        $itemIds = array_values(array_unique([...$rows->pluck('item_id')->filter()->map(fn (mixed $id): int => (int) $id)->all(), ...array_merge([], ...$gems)]));
        $names = NameKind::Item->namesOf($itemIds);
        $items = DB::table('items')->whereIn('item_id', $itemIds)->get(['item_id', 'class_id', 'subclass_id', 'equip_loc', 'item_level', 'required_level', 'sell_price', 'bind_type', 'quality', 'tooltip'])->keyBy('item_id');

        $gear = [];
        foreach ($rows as $row) {
            $slot = (int) $row->slot;
            $itemId = $row->item_id === null ? null : (int) $row->item_id;
            $gear[$slot] = [
                'item_id' => $itemId,
                'enchant_id' => $row->enchant_id === null ? null : (int) $row->enchant_id,
                'gems' => $gems[$slot],
                'tooltip' => $row->tooltip === null ? null : (string) $row->tooltip,
                'name' => $itemId === null ? null : ($names[$itemId] ?? null),
                'gem_names' => array_intersect_key($names, array_flip($gems[$slot])),
                'item' => $itemId === null ? null : $items->get($itemId),
            ];
        }

        return $gear;
    }

    /**
     * The gem ids of a stored list: at most four, each of 1 to 2147483647, since a row is not trusted to be what the decoder wrote.
     *
     * @return list<int>
     */
    private function gemIds(string $gems): array
    {
        return array_slice(array_values(array_filter(array_map('intval', explode(',', $gems)), fn (int $id): bool => $id > 0 && $id <= 2147483647)), 0, 4);
    }
}
