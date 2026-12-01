<?php

namespace App\Actions\Ingest;

use App\Support\FactSpans;
use Illuminate\Support\Facades\DB;

class CheckSessionPlausibility
{
    /** The flags this action owns: the ones only ingest or a character's other sessions can show. The decoder never writes them. */
    private const array INGEST_FLAGS = ['distance_rate', 'session_date_impossible', 'session_overlap', 'played_counter_jump'];

    /** Two sessions of one character may overlap by this much: a reload writes the next session before the last one's end. */
    private const int OVERLAP_SLACK_MS = 60_000;

    /** The played counter may run this far ahead of the wall clock between two sessions. */
    private const int COUNTER_SLACK_MS = 300_000;

    /** The longest walk a second can hold, in world widths, and what a short session may add on top. */
    private const float DISTANCE_PER_SECOND = 0.015;

    private const float DISTANCE_BURST = 2.5;

    /**
     * Judge every session of a character against its neighbours (docs/ROWS.md, "Plausibility flags"): a session whose
     * measured distance is more than a character can cover, two sessions that overlap by more than a minute (both are
     * flagged), and a session whose played counter gained more between two sessions than the clock allows. A session
     * that carries any flag is not counted; its fact rows follow it. The flags the decoder wrote stay as they are.
     * Safe to run twice.
     *
     * @return array{from: int, until: int}|null epoch seconds of the sessions that started or stopped counting
     */
    public function handle(int $characterId): ?array
    {
        $rows = DB::table('sessions')->where('character_id', $characterId)->orderBy('session_start')->orderBy('id')
            ->selectRaw('session_start, played_ms, flags, counted, distance, counter_start_ms, counter_end_ms, fact_spans')
            ->selectRaw('(extract(epoch from start_at) * 1000)::bigint as start_ms, (extract(epoch from end_at) * 1000)::bigint as end_ms, (extract(epoch from decoded_at) * 1000)::bigint as decoded_ms, extract(epoch from updated_at)::bigint as written')
            ->get();

        $sessions = [];
        foreach ($rows as $row) {
            $stored = json_decode((string) $row->flags, true, flags: JSON_THROW_ON_ERROR);
            $sessions[] = [
                'start' => (int) $row->session_start,
                'start_ms' => (int) $row->start_ms,
                'end_ms' => (int) $row->end_ms,
                'decoded_ms' => (int) $row->decoded_ms,
                'played_ms' => (int) $row->played_ms,
                'counter_start' => $row->counter_start_ms === null ? null : (int) $row->counter_start_ms,
                'counter_end' => $row->counter_end_ms === null ? null : (int) $row->counter_end_ms,
                'distance' => $row->distance === null ? null : (float) $row->distance,
                'counted' => (bool) $row->counted,
                'spans' => FactSpans::fromColumn($row->fact_spans, (int) $row->written),
                'stored' => is_array($stored) ? array_values(array_map('strval', $stored)) : [],
            ];
        }

        $found = $this->found($sessions);
        $range = null;
        foreach ($sessions as $at => $session) {
            $base = array_values(array_diff($session['stored'], self::INGEST_FLAGS));
            $flags = array_values(array_unique([...$base, ...$found[$at]]));
            sort($flags);
            $stored = $session['stored'];
            sort($stored);
            $counted = $flags === [];
            if ($flags === $stored && $counted === $session['counted']) {
                continue;
            }

            $this->update($characterId, $session['start'], $flags, $counted, $counted !== $session['counted'] ? $session['spans'] : null);
            if ($counted !== $session['counted']) {
                $range = $this->union($range, ['from' => intdiv($session['start_ms'], 1000), 'until' => intdiv($session['end_ms'], 1000) + 1]);
            }
        }

        return $range;
    }

    /**
     * @param  list<array{start: int, start_ms: int, end_ms: int, decoded_ms: int, played_ms: int, counter_start: int|null, counter_end: int|null, distance: float|null, counted: bool, stored: list<string>}>  $sessions
     * @return list<list<string>> the flags of this action each session earns, in the order of `$sessions`
     */
    private function found(array $sessions): array
    {
        $minMs = (int) config('scarlet.ingest.plausible_session_min') * 1000;
        $futureMs = (int) config('scarlet.ingest.plausible_session_future') * 1000;
        $found = array_fill(0, count($sessions), []);
        $open = [];
        $clean = null;
        foreach ($sessions as $at => $session) {
            $dateBad = $session['start_ms'] < $minMs || $session['start_ms'] > $session['decoded_ms'] + $futureMs;
            if ($dateBad) {
                $found[$at][] = 'session_date_impossible';
            }
            if ($session['distance'] !== null && $session['distance'] > ($session['played_ms'] / 1000.0) * self::DISTANCE_PER_SECOND + self::DISTANCE_BURST) {
                $found[$at][] = 'distance_rate';
            }
            if ($dateBad) {
                continue;
            }

            $open = array_filter($open, fn (int $other): bool => $sessions[$other]['end_ms'] - self::OVERLAP_SLACK_MS > $session['start_ms']);
            foreach ($open as $other) {
                $found[$at][] = 'session_overlap';
                $found[$other][] = 'session_overlap';
            }
            $open[] = $at;

            if (array_diff($session['stored'], self::INGEST_FLAGS) !== []) {
                continue;
            }
            if ($clean !== null && $this->counterJumped($sessions[$clean], $session)) {
                $found[$at][] = 'played_counter_jump';
            }
            $clean = $at;
        }

        return array_map(fn (array $flags): array => array_values(array_unique($flags)), $found);
    }

    /**
     * @param  array{end_ms: int, counter_end: int|null}  $before
     * @param  array{start_ms: int, counter_start: int|null}  $after
     */
    private function counterJumped(array $before, array $after): bool
    {
        if ($before['counter_end'] === null || $after['counter_start'] === null) {
            return false;
        }

        return max(0, $after['start_ms'] - $before['end_ms']) + self::COUNTER_SLACK_MS < $after['counter_start'] - $before['counter_end'];
    }

    /**
     * @param  list<string>  $flags
     * @param  FactSpans|null  $flipped  where the fact rows of the session are, when `counted` changed and they follow it
     */
    private function update(int $characterId, int $sessionStart, array $flags, bool $counted, ?FactSpans $flipped): void
    {
        DB::table('sessions')->where('character_id', $characterId)->where('session_start', $sessionStart)
            ->update(['flags' => json_encode($flags, JSON_THROW_ON_ERROR), 'counted' => $counted, 'updated_at' => now()]);
        if ($flipped === null) {
            return;
        }
        foreach ($flipped->tables() as $table) {
            $rows = DB::table($table->value)->where('character_id', $characterId)->where('session_start', $sessionStart);
            $flipped->bound($rows, $table)->update(['counted' => $counted]);
        }
    }

    /**
     * @param  array{from: int, until: int}|null  $a
     * @param  array{from: int, until: int}  $b
     * @return array{from: int, until: int}
     */
    private function union(?array $a, array $b): array
    {
        return $a === null ? $b : ['from' => min($a['from'], $b['from']), 'until' => max($a['until'], $b['until'])];
    }
}
