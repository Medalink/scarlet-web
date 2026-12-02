<?php

namespace App\Actions\Public;

use App\Support\NameKind;
use Illuminate\Support\Facades\DB;

class ResolveNames
{
    /** @var array<string, array<int, string|null>> the names read so far in this request, null for an id with none */
    private array $read = [];

    /**
     * The shown name of each id: the one most uploads agree on. An id read before in the request is not read again.
     *
     * @param  list<int|null>  $ids
     * @return array<int, string>
     */
    public function handle(NameKind $kind, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (mixed $id): bool => $id !== null)));
        if ($ids === []) {
            return [];
        }
        $this->read[$kind->value] ??= [];
        $known = &$this->read[$kind->value];
        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists($id, $known)));
        if ($missing !== []) {
            $found = [];
            foreach (DB::table('names')->where('kind', $kind->value)->whereIn('id', $missing)->orderBy('votes')->orderByDesc('name')->get(['id', 'name']) as $row) {
                $found[(int) $row->id] = (string) $row->name;
            }
            foreach ($missing as $id) {
                $known[$id] = $found[$id] ?? null;
            }
        }
        $names = [];
        foreach ($ids as $id) {
            if ($known[$id] !== null) {
                $names[$id] = $known[$id];
            }
        }

        return $names;
    }
}
