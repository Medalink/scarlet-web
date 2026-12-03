<?php

namespace App\Actions\Battlenet;

use App\Models\BnetGuild;
use App\Models\CharacterClaim;
use App\Models\RulesetKind;

class ListGuildRosters
{
    /**
     * The guilds of the region by Blizzard's guild id, each with its stored members as `[name, level, class, race,
     * rank]` in name order; a member whose player hid the name is left out.
     *
     * @param  list<int>  $guildIds
     * @return list<array<string, mixed>>
     */
    public function handle(array $guildIds): array
    {
        if ($guildIds === []) {
            return [];
        }
        $guilds = BnetGuild::query()->where('region', (string) config('scarlet.battlenet.region'))->whereIn('battlenet_id', $guildIds)->orderBy('battlenet_id')
            ->with(['members' => fn ($members) => $members
                ->whereNotIn('name_key', CharacterClaim::query()->where('hidden', true)->select('name_key'))
                ->orderBy('name_key')])
            ->get();

        return array_values($guilds->map(fn (BnetGuild $guild): array => [
            ...array_filter([
                'id' => $guild->battlenet_id,
                'name' => $guild->name,
                'faction' => $guild->faction,
                'ruleset' => $guild->ruleset_id === null ? null : RulesetKind::fromBattlenet($guild->ruleset_id)?->value,
            ], fn (mixed $value): bool => $value !== null),
            'members' => $guild->members->map(fn ($member): array => [$member->name, $member->level, $member->class_id, $member->race_id, $member->rank])->all(),
        ])->all());
    }
}
