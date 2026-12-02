<?php

namespace App\Actions\Admin;

use Illuminate\Support\Facades\DB;

/**
 * The errors of Scarlet's own code for /admin/errors, newest first (docs/DESIGN.md, Scarlet errors). A signature is
 * the kind, the place and the message. Its total adds the highest count each session wrote, which is how the addon
 * counts a repeat (1, 2, 4, ...), so a count is never added to itself. `again` lists the reported addon versions at or
 * after the fix's version: the fix did not hold there. Read on each request and never cached: the text is for the admin
 * and the operator's error watch alone.
 */
class ListAddonErrors
{
    public const int SHOWN = 100;

    /**
     * @return array{
     *     totals: array{signatures: int, count: int, sessions: int, characters: int},
     *     rows: list<array{fix: array{version: string, commit: string}|null, again: list<string>, kind: string, place: string, message: string, count: int, sessions: int, characters: int, versions: list<string>, first_at: string, last_at: string, stack: string}>
     * }
     */
    public function handle(): array
    {
        $totals = DB::table('addon_errors')->selectRaw(
            'count(distinct (kind, place, message)) as signatures, coalesce(sum(count), 0) as count, count(distinct (character_id, session_start)) as sessions, count(distinct character_id) as characters',
        )->first();

        $rows = DB::table('addon_errors as e')
            ->leftJoin('sessions as s', fn ($join) => $join->on('s.character_id', '=', 'e.character_id')->on('s.session_start', '=', 'e.session_start'))
            ->groupBy('e.kind', 'e.place', 'e.message')
            ->orderByRaw('max(e.last_at) desc')->orderBy('e.kind')->orderBy('e.place')->orderBy('e.message')
            ->limit(self::SHOWN)
            ->selectRaw(
                "e.kind, e.place, e.message, sum(e.count) as count, count(*) as sessions, count(distinct e.character_id) as characters,
                coalesce(jsonb_agg(distinct s.extra->>'addon_version') filter (where coalesce(s.extra->>'addon_version', '') <> ''), '[]')::text as versions,
                min(e.first_at)::text as first_at, max(e.last_at)::text as last_at, (array_agg(e.stack order by e.last_at desc))[1] as stack",
            )->get();

        $fixes = self::fixes();

        return [
            'totals' => [
                'signatures' => (int) ($totals->signatures ?? 0),
                'count' => (int) ($totals->count ?? 0),
                'sessions' => (int) ($totals->sessions ?? 0),
                'characters' => (int) ($totals->characters ?? 0),
            ],
            'rows' => array_values($rows->map(function (object $row) use ($fixes): array {
                $fix = $fixes[self::key((string) $row->kind, (string) $row->place, (string) $row->message)] ?? null;
                $versions = self::versions((string) $row->versions);

                return [
                    'fix' => $fix,
                    'again' => $fix === null ? [] : array_values(array_filter($versions, fn (string $v): bool => version_compare($v, $fix['version']) >= 0)),
                    'kind' => (string) $row->kind,
                    'place' => (string) $row->place,
                    'message' => (string) $row->message,
                    'count' => (int) $row->count,
                    'sessions' => (int) $row->sessions,
                    'characters' => (int) $row->characters,
                    'versions' => $versions,
                    'first_at' => (string) $row->first_at,
                    'last_at' => (string) $row->last_at,
                    'stack' => (string) $row->stack,
                ];
            })->all()),
        ];
    }

    private static function key(string $kind, string $place, string $message): string
    {
        return $kind."\0".$place."\0".$message;
    }

    /**
     * The rows of config/addon_errors.json by signature. A row that lacks one of its five keys as a non-empty string
     * fails the page.
     *
     * @return array<string, array{version: string, commit: string}>
     */
    private static function fixes(): array
    {
        $fixes = [];
        foreach ((array) config('addon_errors.fixes') as $i => $fix) {
            $values = [];
            foreach (['kind', 'place', 'message', 'version', 'commit'] as $name) {
                $value = is_array($fix) ? ($fix[$name] ?? null) : null;
                if (! is_string($value) || $value === '') {
                    throw new \UnexpectedValueException("config/addon_errors.json fixes[{$i}]: '{$name}' must be a non-empty string");
                }
                $values[$name] = $value;
            }
            $fixes[self::key($values['kind'], $values['place'], $values['message'])] = ['version' => $values['version'], 'commit' => $values['commit']];
        }

        return $fixes;
    }

    /**
     * @return list<string> the versions of a JSON list, oldest first
     */
    private static function versions(string $json): array
    {
        /** @var list<string> $versions */
        $versions = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        usort($versions, fn (string $a, string $b): int => version_compare($a, $b));

        return $versions;
    }
}
