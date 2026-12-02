<?php

namespace App\Actions\Ingest;

use App\Support\DecodedSession;
use App\Support\FactTable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UpsertCharacterStats
{
    /**
     * Write the stats a session read into `character_stats`, one row per key: the last value of the key in the session. A
     * row replaces the stored one when its `at` is newer, or on the same `at` when its value is higher, so sessions stored in
     * any order or twice leave the same rows. A value is never dated after `$receivedMs`, the server's time of the session's parts,
     * so a client clock in the future cannot pin a row. The caller holds the character's lock.
     */
    public function handle(int $characterId, DecodedSession $decoded, int $receivedMs): void
    {
        $reads = [];
        foreach ($decoded->stats as $row) {
            $reads[(string) $row['key']] = ['value' => (float) $row['value'], 'at' => min((int) $row['at'], $receivedMs)];
        }
        if ($reads === []) {
            return;
        }

        $stored = DB::table('character_stats')->where('character_id', $characterId)->whereIn('key', array_keys($reads))->get(['key', 'value', 'at'])->keyBy('key');
        $write = [];
        foreach ($reads as $key => $read) {
            $current = $stored->get($key);
            if ($current === null || $this->replaces($read, (float) $current->value, Carbon::parse($current->at)->getTimestampMs())) {
                $write[] = ['character_id' => $characterId, 'key' => $key, 'value' => $read['value'], 'at' => FactTable::instant($read['at'])];
            }
        }
        if ($write !== []) {
            DB::table('character_stats')->upsert($write, ['character_id', 'key'], ['value', 'at']);
        }
    }

    /** @param  array{value: float, at: int}  $read */
    private function replaces(array $read, float $value, int $at): bool
    {
        if ($read['at'] !== $at) {
            return $read['at'] > $at;
        }

        return $read['value'] > $value;
    }
}
