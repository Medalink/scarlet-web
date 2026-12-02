<?php

namespace App\Actions\Runs;

use App\Support\HiddenPlayers;
use App\Support\MergedRuns;
use App\Support\SharedRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The other uploads of the same run, and the boss kills the uploads give together. */
class RunShared
{
    public function __construct(private readonly HiddenPlayers $hidden) {}

    /**
     * The viewed run and the runs of other characters that are the same run (`SharedRun::members`), the viewed run first, and each
     * boss any of them killed at its earliest kill, in seconds from the viewed run's entry. `name` is the character's name only when
     * its page is public; every member that is not public, or whose player hid the name, is `public: false` with no name, whoever asks.
     *
     * @param  array{at: CarbonImmutable, end_at: CarbonImmutable, character_id: int, instance_id: int, ruleset_id: int, run_token: string|null}  $run
     * @return array{members: list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable, self: bool, public: bool, economy: bool}>, bosses: list<array{name: string, encounter_id: int|null, seconds: int}>}
     */
    public function handle(array $run): array
    {
        $rows = $this->candidates($run);
        $kills = $this->kills($run, $rows);
        $runs = [];
        foreach ($rows as $row) {
            $runs[] = [
                'character_id' => (int) $row->character_id,
                'at' => CarbonImmutable::parse((string) $row->at, 'UTC')->getTimestamp(),
                'instance_id' => $run['instance_id'],
                'token' => $row->run_token === null ? null : (string) $row->run_token,
                'kills' => $kills[(int) $row->character_id.'@'.CarbonImmutable::parse((string) $row->at, 'UTC')->getTimestamp()] ?? [],
            ];
        }
        $own = ['character_id' => $run['character_id'], 'at' => $run['at']->getTimestamp(), 'instance_id' => $run['instance_id'], 'token' => $run['run_token'], 'kills' => $kills[$run['character_id'].'@'.$run['at']->getTimestamp()] ?? []];
        $ids = SharedRun::members($own, $runs);
        $joined = array_values(array_filter($runs, fn (array $one): bool => in_array($one['character_id'], $ids, true)));
        $characters = DB::table('characters')->whereIn('id', [$run['character_id'], ...$ids])->get(['id', 'name', 'is_public', 'show_economy'])->keyBy('id');

        $members = [['character_id' => $run['character_id'], 'at' => $run['at'], 'end_at' => $run['end_at'], 'self' => true]];
        foreach ($rows as $row) {
            if (in_array((int) $row->character_id, $ids, true)) {
                $members[] = ['character_id' => (int) $row->character_id, 'at' => CarbonImmutable::parse((string) $row->at, 'UTC'), 'end_at' => CarbonImmutable::parse((string) $row->end_at, 'UTC'), 'self' => false];
            }
        }

        return [
            'members' => array_map(function (array $member) use ($characters): array {
                $character = $characters->get($member['character_id']);
                $hidden = ! $member['self'] && $character !== null && $this->hidden->hides((string) $character->name);
                $public = ! $hidden && $character !== null && (bool) $character->is_public;

                return [...$member, 'name' => $character === null || $hidden ? null : (string) $character->name, 'public' => $public, 'economy' => $public && (bool) $character->show_economy];
            }, $members),
            'bosses' => array_map(
                fn (array $boss): array => ['name' => $boss['name'], 'encounter_id' => $boss['encounter_id'], 'seconds' => $boss['seconds']],
                SharedRun::bosses([$own['kills'], ...array_column($joined, 'kills')], $run['at']->getTimestamp()),
            ),
        ];
    }

    /**
     * The merged runs of the instance and ruleset that began within `SharedRun::ENTRY_SECONDS` of the run, and those that carry its
     * token whenever they began. `having` over the aggregate has no builder form, so it is raw, with bindings.
     *
     * @param  array{at: CarbonImmutable, ruleset_id: int, instance_id: int, run_token: string|null}  $run
     * @return Collection<int, object{character_id: int, at: string, end_at: string, run_token: string|null}>
     */
    private function candidates(array $run): Collection
    {
        $token = $run['run_token'];
        $window = [$run['at']->subSeconds(SharedRun::ENTRY_SECONDS), $run['at']->addSeconds(SharedRun::ENTRY_SECONDS)];
        $query = MergedRuns::query($run['ruleset_id'], $run['instance_id'], span: true)->havingRaw(
            $token === null ? 'min(at) between ? and ?' : '(min(at) between ? and ?) or (array_agg(run_token order by at desc, run_index desc) filter (where run_token is not null))[1] = ?',
            $token === null ? $window : [...$window, $token],
        );

        /** @var Collection<int, object{character_id: int, at: string, end_at: string, run_token: string|null}> */
        return $query->get();
    }

    /**
     * The boss kills inside each run, by `character_id@entry`, each name filled in from any kill of the same boss that has one.
     *
     * @param  array{ruleset_id: int, instance_id: int}  $run
     * @param  Collection<int, object{character_id: int, at: string, end_at: string, run_token: string|null}>  $rows
     * @return array<string, list<array{key: string, name: string, encounter_id: int|null, at: int}>>
     */
    private function kills(array $run, Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        /** @var Collection<int, object{character_id: int, encounter_id: int|null, name: string|null, at: string}> $found */
        $found = DB::table('boss_kills')
            ->whereIn('character_id', $rows->pluck('character_id')->all())->where('instance_id', $run['instance_id'])->where('ruleset_id', $run['ruleset_id'])->where('counted', true)
            ->whereBetween('at', [$rows->min('at'), $rows->max('end_at')])
            ->get(['character_id', 'encounter_id', 'name', 'at']);
        $names = [];
        foreach ($found as $kill) {
            $key = self::key($kill);
            if ($kill->name !== null && $key !== null) {
                $names[$key] ??= $kill->name;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $from = CarbonImmutable::parse((string) $row->at, 'UTC');
            $to = CarbonImmutable::parse((string) $row->end_at, 'UTC');
            foreach ($found as $kill) {
                $at = CarbonImmutable::parse((string) $kill->at, 'UTC');
                $key = self::key($kill);
                if ($key !== null && (int) $kill->character_id === (int) $row->character_id && $at >= $from && $at <= $to) {
                    $out[$row->character_id.'@'.$from->getTimestamp()][] = ['key' => $key, 'name' => $names[$key] ?? 'Boss', 'encounter_id' => $kill->encounter_id === null ? null : (int) $kill->encounter_id, 'at' => $at->getTimestamp()];
                }
            }
        }

        return $out;
    }

    /** @param  object{encounter_id: int|null, name: string|null}  $kill */
    private static function key(object $kill): ?string
    {
        if ($kill->encounter_id !== null) {
            return 'e'.$kill->encounter_id;
        }

        return $kill->name === null ? null : 'n'.mb_strtolower((string) $kill->name);
    }
}
