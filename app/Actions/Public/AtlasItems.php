<?php

namespace App\Actions\Public;

use App\Actions\Rollups\ItemSources;
use App\Contracts\AtlasReader;
use App\Support\Atlas\AtlasCursor;
use App\Support\Atlas\AtlasPage;
use App\Support\Atlas\AtlasSource;
use App\Support\ForeverItems;
use App\Support\LootSourceKind;
use App\Support\NameKind;
use App\Support\RateEstimate;
use Illuminate\Support\Facades\DB;

class AtlasItems implements AtlasReader
{
    /** The sources of an item that are read, ranked as `/items/{id}` ranks them, to find its first creature or object. */
    private const int SOURCES = 5;

    public function __construct(private readonly AtlasFirsts $firsts, private readonly ItemSources $sources) {}

    /**
     * Forever's own items (`ForeverItems::AFTER`), newest id first, a page after the cursor: the item with its stored
     * tooltip as lines, when it was first recorded in a loot window, a bag flow or a craft, and the creature or object whose
     * loot windows held it most, as `ItemSources` ranks them (a source under `min_characters` characters is not in its
     * answer). Rows are id, name, quality, lines, first (an AtlasFirst or null) and source (kind, id, name and estimate, or null).
     */
    public function handle(?AtlasCursor $cursor): AtlasPage
    {
        $items = DB::table('items')->where('item_id', '>', ForeverItems::AFTER)
            ->when($cursor !== null, fn ($query) => $query->where('item_id', '<', $cursor?->id))
            ->orderByDesc('item_id')->limit(AtlasPage::SIZE + 1)->get(['item_id', 'quality', 'tooltip'])->all();
        $more = count($items) > AtlasPage::SIZE;
        $items = array_slice($items, 0, AtlasPage::SIZE);
        $ids = array_map(fn (object $item): int => (int) $item->item_id, $items);
        $names = NameKind::Item->namesOf($ids);
        $firsts = $this->firsts->handle($ids, AtlasSource::ofItems());

        $rows = array_map(fn (object $item): array => [
            'id' => (int) $item->item_id,
            'name' => $names[(int) $item->item_id] ?? null,
            'quality' => $item->quality === null ? null : (int) $item->quality,
            'lines' => $item->tooltip === null ? [] : array_values(array_filter(array_map('trim', explode("\n", (string) $item->tooltip)), fn (string $line): bool => $line !== '')),
            'first' => $firsts[(int) $item->item_id] ?? null,
            'source' => $this->source((int) $item->item_id),
        ], $items);

        return new AtlasPage($rows, $more && $items !== [] ? new AtlasCursor((int) $items[count($items) - 1]->item_id) : null);
    }

    /** @return array{kind: LootSourceKind, id: int, name: string|null, estimate: RateEstimate}|null */
    private function source(int $id): ?array
    {
        foreach ($this->sources->handle($id, self::SOURCES) as $row) {
            $kind = LootSourceKind::from((string) $row['source_kind']);
            if ($kind === LootSourceKind::Creature || $kind === LootSourceKind::Object) {
                return ['kind' => $kind, 'id' => (int) $row['source_id'], 'name' => $row['source'], 'estimate' => $row['estimate']];
            }
        }

        return null;
    }
}
