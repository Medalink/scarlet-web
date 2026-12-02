<?php

namespace App\Actions\Ingest;

use App\Support\Database\Conflict;
use App\Support\DecodedSession;
use App\Support\FactSpans;
use App\Support\FactTable;
use App\Support\WorldPlacement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InsertFactRows
{
    /** The keys every decoder fact row starts with; the job fills the columns of the same names itself. */
    private const array COMMON = ['t', 'session', 'at', 'level', 'zone_id'];

    /** PostgreSQL allows 65535 bound values in one statement. */
    private const int MAX_BINDINGS = 60000;

    public function __construct(private readonly WorldPlacement $placement) {}

    /**
     * Insert the fact rows of one decoded session, with the columns every fact row carries.
     * The tables go in FactTable declaration order, the order DeleteSessionFacts walks, so concurrent
     * decodes of different sessions take every table's lock in the same order and cannot deadlock.
     *
     * All tables go in one savepoint. When a statement fails, PostgreSQL rolls back to it and the tables go in again
     * with a savepoint per batch and per row (`flush`), so a row its columns cannot keep is skipped.
     *
     * @return FactSpans the `at` span of every row sent, also one a failing insert skipped: a wider span is safe
     */
    public function handle(int $characterId, int $sessionStart, int $rulesetId, bool $counted, DecodedSession $decoded): FactSpans
    {
        try {
            return DB::transaction(fn (): FactSpans => $this->insertTables($characterId, $sessionStart, $rulesetId, $counted, $decoded, false));
        } catch (QueryException $e) {
            if (Conflict::lost($e)) {
                throw $e;
            }
        }

        return $this->insertTables($characterId, $sessionStart, $rulesetId, $counted, $decoded, true);
    }

    private function insertTables(int $characterId, int $sessionStart, int $rulesetId, bool $counted, DecodedSession $decoded, bool $guarded): FactSpans
    {
        $spans = FactSpans::none();

        foreach (FactTable::cases() as $table) {
            if (! $decoded->hasRows($table)) {
                continue;
            }
            $rows = $decoded->rows($table);
            $renames = $table->renames();
            $skip = array_flip([...self::COMMON, ...$table->dropped()]);
            $instants = array_flip($table->instants());
            $width = 0;
            $batch = [];

            foreach ($rows as $row) {
                $spans->note($table, (int) $row['at']);
                $out = [
                    'at' => FactTable::instant((int) $row['at']),
                    'character_id' => $characterId,
                    'session_start' => $sessionStart,
                    'ruleset_id' => $rulesetId,
                    'level' => $row['level'],
                    'zone_id' => $row['zone_id'],
                    'counted' => $counted,
                ];
                foreach ($row as $key => $value) {
                    if (isset($skip[$key])) {
                        continue;
                    }
                    $column = $renames[$key] ?? $key;
                    $out[$column] = match (true) {
                        is_array($value) => json_encode($value, JSON_THROW_ON_ERROR),
                        $value !== null && isset($instants[$column]) => FactTable::instant((int) $value),
                        default => $value,
                    };
                }
                if (WorldPlacement::places($table)) {
                    $world = $this->placement->forRow($table, $row);
                    $out['u'] = $world['u'] ?? null;
                    $out['v'] = $world['v'] ?? null;
                }
                if ($table === FactTable::Flights) {
                    $end = $this->placement->flightEnd($row);
                    $out['to_u'] = $end['u'] ?? null;
                    $out['to_v'] = $end['v'] ?? null;
                }
                $width = count($out);
                $batch[] = $out;

                if (count($batch) >= intdiv(self::MAX_BINDINGS, $width)) {
                    $this->flush($table, $batch, $guarded);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $this->flush($table, $batch, $guarded);
            }
        }

        return $spans;
    }

    /**
     * Unguarded, insert the batch in one statement and let a failure escape to the caller's savepoint. Guarded,
     * insert it in one statement inside a savepoint; when that fails, PostgreSQL rolls back to
     * the savepoint (an unprotected failure would leave the session's transaction aborted, 25P02),
     * and the rows go in one by one inside a savepoint each, so a row its columns cannot keep is
     * skipped with a note in the log and the rest of the batch, and the session's transaction, carries on.
     *
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(FactTable $table, array $batch, bool $guarded): void
    {
        if (! $guarded) {
            DB::table($table->value)->insert($batch);

            return;
        }

        try {
            DB::transaction(fn (): bool => DB::table($table->value)->insert($batch));
        } catch (QueryException $e) {
            if (Conflict::lost($e)) {
                throw $e;
            }
            foreach ($batch as $row) {
                try {
                    DB::transaction(fn (): bool => DB::table($table->value)->insert($row));
                } catch (QueryException $e) {
                    if (Conflict::lost($e)) {
                        throw $e;
                    }
                    Log::warning('Fact row skipped.', ['table' => $table->value, 'error' => $e->getMessage()]);
                }
            }
        }
    }
}
