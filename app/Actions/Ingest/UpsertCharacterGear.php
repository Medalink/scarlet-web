<?php

namespace App\Actions\Ingest;

use App\Support\DecodedSession;
use App\Support\FactTable;
use App\Support\GearSlot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class UpsertCharacterGear
{
    private const array COLUMNS = ['item_id', 'suffix_id', 'enchant_id', 'gems', 'tooltip', 'at'];

    /**
     * Write the equipment slots a session's lines touched into `character_gear`, one row per slot. A reading replaces the
     * stored row whole when its `at` is newer; an older one changes nothing, and on the same `at` the reading whose fields
     * sort higher wins, so sessions stored in any order, or twice, leave the same rows. A reading is never dated after `$receivedMs`, the server's time of the session's parts, so a client
     * clock in the future cannot pin a row. The caller holds the character's lock.
     */
    public function handle(int $characterId, DecodedSession $decoded, int $receivedMs): void
    {
        $reads = [];
        foreach ($decoded->gear as $row) {
            $slot = GearSlot::tryFrom((int) $row['slot']);
            if ($slot !== null) {
                $reads[$slot->value] = [...$this->read($row), 'at' => min((int) $row['at'], $receivedMs)];
            }
        }
        if ($reads === []) {
            return;
        }

        $stored = DB::table('character_gear')->where('character_id', $characterId)->whereIn('slot', array_keys($reads))->get()->keyBy('slot');
        $write = [];
        foreach ($reads as $slot => $read) {
            $current = $stored->get($slot);
            if ($current === null || $this->replaces($read, $current)) {
                $write[] = ['character_id' => $characterId, 'slot' => $slot, ...$read, 'at' => FactTable::instant($read['at'])];
            }
        }
        if ($write !== []) {
            DB::table('character_gear')->upsert($write, ['character_id', 'slot'], self::COLUMNS);
        }
    }

    /**
     * @param  array{item_id: int|null, suffix_id: int|null, enchant_id: int|null, gems: string|null, tooltip: string|null, at: int}  $read
     */
    private function replaces(array $read, stdClass $current): bool
    {
        $at = Carbon::parse($current->at)->getTimestampMs();
        if ($read['at'] !== $at) {
            return $read['at'] > $at;
        }

        return strcmp($this->key($read), $this->key($this->read([...(array) $current, 'at' => $at]))) > 0;
    }

    /**
     * @param  array{item_id: int|null, suffix_id: int|null, enchant_id: int|null, gems: string|null, tooltip: string|null, at: int}  $row
     */
    private function key(array $row): string
    {
        return json_encode([$row['item_id'], $row['suffix_id'], $row['enchant_id'], $row['gems'], $row['tooltip']], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{item_id: int|null, suffix_id: int|null, enchant_id: int|null, gems: string|null, tooltip: string|null, at: int}
     */
    private function read(array $row): array
    {
        return [
            'item_id' => isset($row['item_id']) ? (int) $row['item_id'] : null,
            'suffix_id' => isset($row['suffix_id']) ? (int) $row['suffix_id'] : null,
            'enchant_id' => isset($row['enchant_id']) ? (int) $row['enchant_id'] : null,
            'gems' => isset($row['gems']) ? (string) $row['gems'] : null,
            'tooltip' => isset($row['tooltip']) ? (string) $row['tooltip'] : null,
            'at' => (int) $row['at'],
        ];
    }
}
