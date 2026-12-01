<?php

namespace App\Actions\Runs;

use App\Actions\Public\ResolvePlayerName;
use App\Support\KillerKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The deaths of a character inside one run. */
class RunDeaths
{
    public function __construct(private readonly ResolvePlayerName $players) {}

    /**
     * Each counted death between the run's entry and its last leave, oldest first, as the seconds from entry, the killer and the
     * first boss the run killed after it (null after the last). A player killer is named as {@see ResolvePlayerName} names it for a
     * visitor, whoever asks; a death with no recap has no killer.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int}  $run
     * @param  list<array{name: string, seconds: float}>  $splits  the run's boss kills in the order killed
     * @return list<array{seconds: float, killer: string|null, before: string|null}>
     */
    public function handle(array $run, array $splits): array
    {
        $rows = DB::table('deaths')
            ->where('character_id', $run['character_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereBetween('at', [$run['at'], $run['end_at']])
            ->orderBy('at')->get(['at', 'killer_kind', 'killer']);
        $pseudonyms = [];
        foreach ($rows as $row) {
            if ($row->killer !== null && $row->killer_kind === KillerKind::Player->value) {
                $pseudonyms[] = (string) $row->killer;
            }
        }
        $names = $this->players->handle($run['character_id'], false, $pseudonyms);

        return array_values($rows->map(function (object $row) use ($run, $splits, $names): array {
            $seconds = (float) CarbonImmutable::parse((string) $row->at, 'UTC')->diffInSeconds($run['at'], true);
            $next = array_values(array_filter($splits, fn (array $split): bool => $split['seconds'] > $seconds))[0] ?? null;

            return [
                'seconds' => $seconds,
                'killer' => $row->killer === null ? null : ($row->killer_kind === KillerKind::Player->value ? ($names[(string) $row->killer] ?? ResolvePlayerName::UNKNOWN) : (string) $row->killer),
                'before' => $next['name'] ?? null,
            ];
        })->all());
    }
}
