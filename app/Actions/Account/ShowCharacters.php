<?php

namespace App\Actions\Account;

use App\Models\Account;
use App\Models\Ruleset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShowCharacters
{
    /**
     * The account's characters by name, with what the account page lists and the privacy modal switches: the page's
     * three switches, the ruleset of the latest session, played time and, when asked, the time of the newest upload.
     * Sizes and part counts are not read here: they sum every part of the account and belong to /account/storage.
     * The ruleset and the newest upload are one index probe per character.
     *
     * @return list<array{id: int, name: string, class: string|null, race: string|null, level: int|null, ruleset: string|null, played_seconds: int, sessions: int, is_public: bool, show_economy: bool, show_sessions: bool, last_upload: string|null}>
     */
    public function handle(Account $account, bool $lastUpload = true): array
    {
        $characters = $account->characters()
            ->select(['characters.id', 'name', 'class', 'race', 'level', 'played_seconds', 'played_known', 'recorded_seconds', 'sessions_decoded', 'is_public', 'show_economy', 'show_sessions'])
            ->selectSub(DB::table('sessions')->select('ruleset_id')->whereColumn('sessions.character_id', 'characters.id')->orderByDesc('session_start')->limit(1), 'latest_ruleset_id')
            ->when($lastUpload, fn ($query) => $query->selectSub(DB::table('parts')->selectRaw('max(created_at)')->whereColumn('parts.character_id', 'characters.id'), 'last_upload'))
            ->orderBy('name')
            ->get();
        $rulesets = Ruleset::query()->whereIn('id', $characters->pluck('latest_ruleset_id')->filter()->unique()->all())->get()->keyBy('id');

        $rows = [];
        foreach ($characters as $character) {
            $rulesetId = $character->getAttribute('latest_ruleset_id');
            $uploaded = $character->getAttribute('last_upload');
            $rows[] = [
                'id' => $character->id,
                'name' => $character->name,
                'class' => $character->class,
                'race' => $character->race,
                'level' => $character->level ?: null,
                'ruleset' => $rulesetId === null ? null : $rulesets->get((int) $rulesetId)?->label(),
                'played_seconds' => (int) ($character->played_known ? $character->played_seconds : $character->recorded_seconds),
                'sessions' => (int) $character->sessions_decoded,
                'is_public' => (bool) $character->is_public,
                'show_economy' => (bool) $character->show_economy,
                'show_sessions' => (bool) $character->show_sessions,
                'last_upload' => $uploaded === null ? null : Carbon::parse((string) $uploaded, 'UTC')->toIso8601ZuluString(),
            ];
        }

        return $rows;
    }
}
