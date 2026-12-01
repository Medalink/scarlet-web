<?php

namespace App\Support;

use App\Models\PlaySession;
use Illuminate\Support\Facades\DB;

class SessionRows
{
    /** The decoder's `sessions` keys that have a column; the rest go to `extra`. */
    private const array COLUMNS = [
        'played_ms', 'lines', 'has_start', 'ended', 'class', 'race', 'faction', 'level_start', 'level_end', 'xp_total', 'kills',
        'deaths', 'quests_done', 'copper_earned', 'copper_spent', 'money_start', 'money_end', 'zones', 'dungeon_runs', 'tp_total_s', 'counter_start_ms', 'counter_end_ms', 'xp_off', 'decoder_version',
    ];

    /** The keys that are bookkeeping of the row itself, not facts about the session. */
    private const array NOT_EXTRA = ['t', 'session', 'start', 'end', 'groups', 'flags', 'played_s'];

    /**
     * The counters each sharing group fills. Without the group's part they are null (docs/ROWS.md, "Missing groups"),
     * so removing the group from the server nulls them too.
     */
    public const array GROUP_COUNTERS = [
        SharingGroup::ECONOMY => ['money_end', 'copper_earned', 'copper_spent'],
        SharingGroup::COMBAT => ['kills', 'deaths', 'dungeon_runs'],
        SharingGroup::QUESTS => ['quests_done'],
        SharingGroup::XP => ['xp_total'],
        SharingGroup::MOVEMENT => ['distance'],
    ];

    /** The keys of `sessions.extra` each sharing group fills; removing the group takes them out. */
    public const array GROUP_EXTRA_KEYS = [
        SharingGroup::XP => ['xp', 'xp_max'],
    ];

    /**
     * Write the session row from the decoder's summary (docs/ROWS.md, `sessions`), with where the decode put its fact rows
     * (`fact_spans`) and the second of this write in both `updated_at` and the spans, so a row written again without
     * them is told apart (`FactSpans`).
     *
     * @param  array<string, mixed>  $summary
     * @return array{from: int, until: int} the span of the session in epoch seconds
     */
    public function write(int $characterId, int $sessionStart, int $rulesetId, bool $counted, array $summary, FactSpans $spans): array
    {
        $writtenAt = now()->getTimestamp();
        $row = [
            'character_id' => $characterId,
            'session_start' => $sessionStart,
            'ruleset_id' => $rulesetId,
            'start_at' => FactTable::instant((int) $summary['start']),
            'end_at' => FactTable::instant((int) $summary['end']),
            'groups' => json_encode($summary['groups'] ?? [], JSON_THROW_ON_ERROR),
            'flags' => json_encode($summary['flags'] ?? [], JSON_THROW_ON_ERROR),
            'counted' => $counted,
            'extra' => json_encode(self::extra($summary), JSON_THROW_ON_ERROR),
            'fact_spans' => $spans->toColumn($writtenAt),
            'decoded_at' => now(),
            'created_at' => now(),
            'updated_at' => FactTable::instant($writtenAt * 1000),
        ];
        foreach (self::COLUMNS as $column) {
            $row[$column] = $summary[$column] ?? null;
        }
        $row['names_counted'] = $counted;

        PlaySession::query()->upsert([$row], ['character_id', 'session_start'], array_values(array_diff(array_keys($row), ['character_id', 'session_start', 'created_at', 'decoded_at'])));

        return ['from' => intdiv((int) $summary['start'], 1000), 'until' => intdiv((int) $summary['end'], 1000) + 1];
    }

    /**
     * The summary keys that have no column, without the keys of a sharing group the session did not send: the `S` line
     * is core's and carries the experience bar, which belongs to `xp`.
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private static function extra(array $summary): array
    {
        $extra = array_diff_key($summary, array_flip([...self::COLUMNS, ...self::NOT_EXTRA]));
        $sent = is_array($summary['groups'] ?? null) ? $summary['groups'] : [];
        foreach (self::GROUP_EXTRA_KEYS as $group => $keys) {
            if (! in_array($group, $sent, true)) {
                $extra = array_diff_key($extra, array_flip($keys));
            }
        }

        return $extra;
    }

    public function delete(int $characterId, int $sessionStart): void
    {
        PlaySession::query()->where('character_id', $characterId)->where('session_start', $sessionStart)->delete();
    }

    /** The stored row of a session, read once: its span, whether its names were counted and where its fact rows are. */
    public function stored(int $characterId, int $sessionStart): ?StoredSession
    {
        $row = DB::table('sessions')
            ->where('character_id', $characterId)
            ->where('session_start', $sessionStart)
            ->selectRaw('extract(epoch from start_at) as first, extract(epoch from end_at) as last, names_counted, fact_spans, extract(epoch from updated_at)::bigint as written')
            ->first();

        if ($row === null) {
            return null;
        }

        return new StoredSession(
            ['from' => (int) floor((float) $row->first), 'until' => (int) ceil((float) $row->last)],
            (bool) $row->names_counted,
            FactSpans::fromColumn($row->fact_spans, (int) $row->written),
        );
    }
}
