<?php

namespace App\Actions\Ingest;

use App\Support\AddonErrorKind;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StoreAddonErrors
{
    public function __construct(private readonly MarkPartsDecoded $markDecoded) {}

    /**
     * Replace the errors of one session of one character with a fresh decode of its `errors` parts: one row per kind,
     * place and message, with the highest count any line of the session gave it, so a part that a later upload
     * replaced never counts twice. The parts the rows came from are marked decoded. A character is locked while this
     * runs, as for a session. Safe to run twice.
     *
     * @param  list<array<string, mixed>>  $rows  rows of `scarlet-part decode --errors`
     * @param  list<string>  $partIds  lower-case hex ids of the `errors` parts `$rows` came from, marked decoded
     */
    public function handle(int $characterId, int $sessionStart, array $rows, array $partIds): void
    {
        DB::transaction(function () use ($characterId, $sessionStart, $rows, $partIds): void {
            if (! DB::table('characters')->where('id', $characterId)->lockForUpdate()->exists()) {
                return;
            }

            DB::table('addon_errors')->where('character_id', $characterId)->where('session_start', $sessionStart)->delete();

            $stored = [];
            foreach ($rows as $row) {
                $stored[] = [
                    'character_id' => $characterId,
                    'session_start' => $sessionStart,
                    'kind' => AddonErrorKind::from((string) $row['kind'])->value,
                    'place' => (string) $row['where'],
                    'message' => (string) $row['message'],
                    'count' => (int) $row['count'],
                    'first_at' => Carbon::createFromTimestampMsUTC((int) $row['first_at']),
                    'last_at' => Carbon::createFromTimestampMsUTC((int) $row['last_at']),
                    'stack' => (string) $row['stack'],
                ];
            }
            if ($stored !== []) {
                DB::table('addon_errors')->insert($stored);
            }

            $this->markDecoded->handle($characterId, $sessionStart, $partIds);
        });
    }
}
