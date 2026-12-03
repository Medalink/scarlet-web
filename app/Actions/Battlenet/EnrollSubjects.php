<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\Character;
use App\Support\Battlenet\Subject;
use App\Support\HiddenPlayers;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EnrollSubjects
{
    private const int CHUNK = 1000;

    private const int NAME_LENGTH = 64;

    public function __construct(private readonly HiddenPlayers $hidden, private readonly BringForwardPlayedCharacters $bringForward) {}

    /**
     * Gives every character an install uploaded, and every combat log player seen lately, a row to read the profile
     * into, except a name whose player hid it; a name unhidden is enrolled by the next run. A name in both is an Uploader. `seen_at` is when the character was last seen playing: the newest counted
     * session of an Uploader, the newest combat log sighting of a Logged player. A Logged row not seen for
     * `subject_stale_days` is deleted with its sections and snapshots. A row seen after its last read is then brought
     * forward (`BringForwardPlayedCharacters`).
     *
     * @return array{uploaders: int, logged: int, dropped: int, moved: int}
     */
    public function handle(): array
    {
        $region = (string) config('scarlet.battlenet.region');
        $now = now();
        $logged = $this->logged($region, $now->toDateTimeString());
        $uploaders = $this->uploaders($region, $now->toDateTimeString());
        $dropped = BnetCharacter::query()
            ->where('tier', Subject::Logged->value)
            ->where('seen_at', '<', $now->copy()->subDays((int) config('scarlet.battlenet.subject_stale_days')))
            ->delete();

        return ['uploaders' => $uploaders, 'logged' => $logged, 'dropped' => $dropped, 'moved' => $this->bringForward->handle()];
    }

    private function uploaders(string $region, string $now): int
    {
        $count = 0;
        Character::query()->select(['id', 'name', 'name_key', 'guid', 'last_seen_at', 'created_at'])->chunkById(self::CHUNK, function ($characters) use ($region, $now, &$count): void {
            $rows = [];
            foreach ($characters as $character) {
                if (mb_strlen($character->name) > self::NAME_LENGTH || $this->hidden->hides($character->name)) {
                    continue;
                }
                $rows[$character->name_key] = $this->row($region, $character->name_key, $character->name, Subject::Uploader, $character->guid, (string) ($character->last_seen_at ?? $character->created_at ?? $now), $now);
            }
            $count += $this->store($rows, ['name', 'tier', 'seen_at' => $this->newerSeenAt(), 'updated_at']);
        });

        return $count;
    }

    private function logged(string $region, string $now): int
    {
        $count = 0;
        $since = now()->subDays((int) config('scarlet.battlenet.subject_stale_days'));
        DB::table('combatants')
            ->select(['id', 'guid', 'name', 'last_seen_at'])
            ->whereNotNull('name')
            ->where('last_seen_at', '>=', $since)
            ->chunkById(self::CHUNK, function ($combatants) use ($region, $now, &$count): void {
                $rows = [];
                foreach ($combatants as $combatant) {
                    $name = (string) $combatant->name;
                    if ($name === '' || mb_strlen($name) > self::NAME_LENGTH || $this->hidden->hides($name)) {
                        continue;
                    }
                    $key = Character::keyFor($name);
                    $rows[$key] = $this->row($region, $key, $name, Subject::Logged, $combatant->guid, (string) $combatant->last_seen_at, $now);
                }
                $count += $this->store($rows, ['seen_at' => $this->newerSeenAt(), 'expect_id', 'updated_at']);
            });

        return $count;
    }

    /** @return array<string, mixed> */
    private function row(string $region, string $key, string $name, Subject $tier, ?string $guid, string $seenAt, string $now): array
    {
        return [
            'region' => $region,
            'name_key' => $key,
            'name' => $name,
            'tier' => $tier->value,
            'expect_id' => $this->tail($guid),
            'seen_at' => $seenAt,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** A sighting never makes a row's `seen_at` older: the newer of the stored one and the combat log's or the character's wins. */
    private function newerSeenAt(): Expression
    {
        return DB::raw('greatest(bnet_characters.seen_at, excluded.seen_at)');
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<int|string, string|Expression>  $update
     */
    private function store(array $rows, array $update): int
    {
        if ($rows === []) {
            return 0;
        }
        BnetCharacter::query()->upsert(array_values($rows), ['region', 'name_key'], $update);

        return count($rows);
    }

    /** The id the game gives a character is the last eight hex digits of its GUID. */
    private function tail(?string $guid): ?int
    {
        if ($guid === null || preg_match(Character::GUID_PATTERN, $guid) !== 1) {
            return null;
        }

        return (int) hexdec(Str::afterLast($guid, '-'));
    }
}
