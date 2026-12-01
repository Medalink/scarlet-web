<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** What the item page and the item card both need to know an item exists: the name most voted for it and its catalog row. */
final class ItemIdentity
{
    /**
     * @return array{name: string, item: array<string, mixed>|null}|null null when neither a name nor a catalog row is known by this id; a catalog row alone is named `Item {id}`
     */
    public static function find(int $id): ?array
    {
        $name = DB::table('names')->where('kind', NameKind::Item->value)->where('id', $id)->orderByDesc('votes')->orderBy('name')->value('name');
        $item = DB::table('items')->where('item_id', $id)->first();
        if (! is_string($name) && $item === null) {
            return null;
        }

        return ['name' => is_string($name) ? $name : 'Item '.$id, 'item' => $item === null ? null : (array) $item];
    }
}
