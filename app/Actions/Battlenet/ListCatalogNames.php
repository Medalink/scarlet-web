<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCatalog;
use App\Support\Battlenet\CatalogKind;
use Illuminate\Database\Eloquent\Builder;

class ListCatalogNames
{
    /**
     * The catalog names of the ids, in one query. The ids go as one array binding for each kind, not one binding each,
     * since a character's achievements alone can pass the limit of a statement's bindings.
     *
     * @param  array<string, list<int>>  $ids  by `CatalogKind` value
     * @return array<string, array<int, string>> by kind, then id
     */
    public function handle(array $ids): array
    {
        $ids = array_filter($ids, fn (array $of): bool => $of !== []);
        if ($ids === []) {
            return [];
        }
        $rows = BnetCatalog::query()->where(function (Builder $query) use ($ids): void {
            foreach ($ids as $kind => $of) {
                $query->orWhereRaw('(kind = ? and id = any(?::bigint[]))', [CatalogKind::from($kind)->value, '{'.implode(',', array_unique($of)).'}']);
            }
        })->get(['kind', 'id', 'name']);

        $names = [];
        foreach ($rows as $row) {
            $names[$row->kind][$row->id] = $row->name;
        }

        return $names;
    }
}
