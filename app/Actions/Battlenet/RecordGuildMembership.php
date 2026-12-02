<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetGuild;
use App\Models\BnetGuildMember;
use App\Support\Battlenet\Profile;
use Illuminate\Support\Facades\DB;

class RecordGuildMembership
{
    /**
     * Makes the guild a profile names the character's only one: the guild and the member row are upserted, and the row
     * of any other guild of the region is deleted, as is every row when the profile names no guild. A member's rank,
     * which only a roster says, is kept.
     */
    public function handle(BnetCharacter $character, Profile $profile): void
    {
        DB::transaction(function () use ($character, $profile): void {
            $others = BnetGuildMember::query()->ofCharacter($character);
            $guild = $profile->guild;
            if ($guild === null) {
                $others->delete();

                return;
            }
            $now = now();
            BnetGuild::query()->upsert(
                [['region' => $character->region, 'battlenet_id' => $guild->id, 'slug' => $guild->slug, 'name' => $guild->name, 'created_at' => $now, 'updated_at' => $now]],
                ['region', 'battlenet_id'],
                ['slug', 'name', 'updated_at'],
            );
            $guildId = (int) BnetGuild::query()->where('region', $character->region)->where('battlenet_id', $guild->id)->value('id');
            $others->where('guild_id', '<>', $guildId)->delete();
            BnetGuildMember::query()->upsert(
                [['guild_id' => $guildId, 'name_key' => $character->name_key, 'name' => $character->name, 'battlenet_id' => $profile->id, 'level' => $profile->level, 'class_id' => $profile->classId, 'race_id' => $profile->raceId]],
                ['guild_id', 'name_key'],
                ['name', 'battlenet_id', 'level', 'class_id', 'race_id'],
            );
        });
    }
}
