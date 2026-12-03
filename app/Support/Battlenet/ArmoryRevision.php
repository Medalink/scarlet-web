<?php

namespace App\Support\Battlenet;

use App\Models\Install;
use Illuminate\Support\Facades\DB;

/**
 * The tag of an install's armory answer, from a few aggregates over the rows the answer is made of and no body build:
 * the names, the stored profiles and sections of those names, their guilds and members' ranks, their claims and the set of
 * hidden names. A guild member's own level moves the tag with the next roster read, not before.
 */
final class ArmoryRevision
{
    private const int LENGTH = 12;

    public static function of(Install $install): string
    {
        $names = ArmoryNames::of($install);
        $keys = array_keys($names);
        $region = (string) config('scarlet.battlenet.region');

        $parts = [ArmoryAnswer::VERSION, $names, DB::table('character_claims')->where('hidden', true)->selectRaw('count(*) as n, coalesce(sum(hashtext(name_key)), 0) as h')->first()];
        if ($keys !== []) {
            $parts[] = DB::table('character_claims')->whereIn('name_key', $keys)->selectRaw('count(*) as n, max(claimed_at) as at, coalesce(sum(hashtext(profile::text)), 0) as h')->first();
            $parts[] = DB::table('bnet_characters')->where('region', $region)->whereIn('name_key', $keys)->selectRaw('count(*) as n, max(updated_at) as updated, max(checked_at) as checked')->first();
            $parts[] = DB::table('bnet_character_sections as s')->join('bnet_characters as c', 'c.id', '=', 's.character_id')
                ->where('c.region', $region)->whereIn('c.name_key', $keys)->selectRaw('count(*) as n, max(s.fetched_at) as at')->first();
            $parts[] = DB::table('bnet_guild_members as m')->join('bnet_guilds as g', 'g.id', '=', 'm.guild_id')
                ->where('g.region', $region)->whereIn('m.name_key', $keys)
                ->selectRaw("count(*) as n, max(g.updated_at) as updated, max(g.roster_at) as roster, coalesce(sum(hashtext(g.battlenet_id::text || ':' || coalesce(m.rank::text, ''))), 0) as h")->first();
        }

        return substr(sha1((string) json_encode($parts)), 0, self::LENGTH);
    }
}
