<?php

namespace App\Actions\Public;

use App\Support\RateSample;

class PriceLootTable
{
    public function __construct(private readonly ItemValues $values) {}

    /**
     * A drop table of SourceDrops with each row's `value` (copper for one item and where it comes from, or null) and the
     * table's `value`: what its items are worth a window, the sum of quantity times value over the table's windows, null
     * under the windows a rate is stated from or when no row has a value (docs/DESIGN.md, Imported market prices). Each
     * row's value is ItemValues'.
     *
     * @param  array{windows: int, rows: list<array<string, mixed>>}  $table
     * @return array{windows: int, rows: list<array<string, mixed>>, value: array{per_window: int|null, unpriced: int, scanned_at: string|null}}
     */
    public function handle(array $table): array
    {
        $priced = $this->values->handle(array_map(fn (array $row): int => (int) $row['item_id'], $table['rows']));

        $sum = 0.0;
        $unpriced = 0;
        $rows = [];
        foreach ($table['rows'] as $row) {
            $value = $priced['values'][(int) $row['item_id']] ?? null;
            if ($value === null) {
                $unpriced++;
            }
            $sum += $value === null ? 0 : $value['copper'] * (int) $row['quantity'];
            $rows[] = [...$row, 'value' => $value];
        }
        $table['rows'] = $rows;
        $table['value'] = [
            'per_window' => $unpriced < count($rows) && $table['windows'] >= RateSample::HOLLOW_FROM ? (int) round($sum / $table['windows']) : null,
            'unpriced' => $unpriced,
            'scanned_at' => $priced['scanned_at'],
        ];

        return $table;
    }
}
