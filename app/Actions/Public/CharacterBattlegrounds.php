<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\HiddenPlayers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CharacterBattlegrounds
{
    /** Matches the page lists, the newest first. */
    public const int MATCHES = 10;

    /** Rows the page lists per match: the largest battleground holds 80 players, and a forged scoreboard holds up to 20,000. */
    public const int ROWS_PER_MATCH = 200;

    public function __construct(private readonly ResolveFormerNames $former, private readonly HiddenPlayers $hidden) {}

    /**
     * The matches of a character whose scoreboard its client read (`BO` rows), the newest first, each with the first
     * `ROWS_PER_MATCH` players of the scoreboard (by faction, killing blows, honor). A player's name is in the answer as the scoreboard gave it, to every viewer
     * (the current name when that player's character is public and was renamed); `public` says that player's own character is public, so the
     * page may link to it. A row without a name, or whose player hid the name, has a null name (the character's own row keeps it). The caller has checked that the
     * character is visible to this viewer.
     *
     * @return array{character: Character, owner: bool, matches: list<array<string, mixed>>}
     */
    public function handle(Character $character, ?int $viewerAccountId): array
    {
        $owner = $viewerAccountId !== null && $character->account_id === $viewerAccountId;

        $stamps = DB::table('battleground_scores')->where('character_id', $character->id)
            ->select('match_at')->distinct()->orderByDesc('match_at')->limit(self::MATCHES)->pluck('match_at')->map(fn (mixed $at): string => (string) $at)->all();
        /** @var array<string, list<array<string, mixed>>> $rows */
        $rows = [];
        foreach ($stamps as $stamp) {
            $rows[$stamp] = DB::table('battleground_scores')->where('character_id', $character->id)->where('match_at', $stamp)
                ->orderBy('faction')->orderByDesc('killing_blows')->orderByDesc('honor_gained')->orderBy('name')->limit(self::ROWS_PER_MATCH)
                ->get(['match_at', 'name', 'faction', 'class_file', 'killing_blows', 'honorable_kills', 'deaths', 'honor_gained', 'damage_done', 'healing_done'])
                ->map(fn (object $row): array => (array) $row)->all();
        }
        /** @var array<string, array<string, mixed>> $ended */
        $ended = $stamps === [] ? [] : DB::table('battleground_matches')->where('character_id', $character->id)->whereIn('at', $stamps)
            ->get(['at', 'zone_name', 'result', 'arena'])->map(fn (object $row): array => (array) $row)->keyBy('at')->all();

        $names = [];
        foreach ($rows as $group) {
            foreach ($group as $row) {
                $names[] = Character::keyFor((string) $row['name']);
            }
        }
        $public = [];
        $renamed = [];
        if ($names !== []) {
            $known = Character::query()->whereIn('name_key', array_values(array_unique($names)))->where('is_public', true)->pluck('name_key')->all();
            $public = array_fill_keys($known, 1);
            $renamed = array_map(fn (Character $character): string => $character->name, array_filter($this->former->handle(array_values(array_unique($names))), fn (Character $character): bool => $character->is_public));
        }

        $matches = [];
        foreach ($stamps as $stamp) {
            $stamp = (string) $stamp;
            $matches[] = [
                'at' => Carbon::parse($stamp, 'UTC'),
                'zone' => $ended[$stamp]['zone_name'] ?? null,
                'result' => $ended[$stamp]['result'] ?? null,
                'arena' => $ended[$stamp]['arena'] ?? null,
                'rows' => array_map(function (array $row) use ($public, $renamed, $character): array {
                    $key = $row['name'] === null ? null : Character::keyFor((string) $row['name']);
                    $name = $key === null ? null : ($renamed[$key] ?? (string) $row['name']);
                    $hidden = $name !== null && $key !== $character->name_key && ($this->hidden->hides($name) || $this->hidden->hides((string) $row['name']));
                    $shown = ! $hidden && $key !== null && (isset($public[$key]) || isset($renamed[$key]));

                    return [
                        'name' => $hidden ? null : $name,
                        'public' => $shown,
                        'faction' => $row['faction'],
                        'class' => $row['class_file'],
                        'killing_blows' => $row['killing_blows'],
                        'honorable_kills' => $row['honorable_kills'],
                        'deaths' => $row['deaths'],
                        'honor_gained' => $row['honor_gained'],
                        'damage_done' => $row['damage_done'],
                        'healing_done' => $row['healing_done'],
                    ];
                }, $rows[$stamp] ?? []),
            ];
        }

        return ['character' => $character, 'owner' => $owner, 'matches' => $matches];
    }
}
