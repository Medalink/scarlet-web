<?php

namespace App\Support\Battlenet;

use App\Models\Install;
use Illuminate\Support\Facades\DB;

/**
 * The tag of an install's armory answer, from a few aggregates over the rows the answer is made of and no body build:
 * the names, the stored profiles and sections of those names, their guilds and members' ranks, their claims, the set of
 * hidden names, and what the history is read from: the characters' uploaded sessions, last change and visibility, their
 * snapshots and the stored achievement meanings. The account that reads the answer is part of it, since its private
 * characters are. A guild member's own level moves the tag with the next roster read, not before.
 */
final class ArmoryRevision
{
    private const int LENGTH = 12;

    public static function of(Install $install): string
    {
        $names = ArmoryNames::of($install);
        $keys = array_keys($names);
        $region = (string) config('scarlet.battlenet.region');

        $parts = [ArmoryAnswer::VERSION, $install->account_id, $names, DB::table('character_claims')->where('hidden', true)->selectRaw('count(*) as n, coalesce(sum(hashtext(name_key)), 0) as h')->first()];
        if ($keys !== []) {
            $parts[] = DB::table('character_claims')->whereIn('name_key', $keys)->selectRaw('count(*) as n, max(claimed_at) as at, coalesce(sum(hashtext(profile::text)), 0) as h')->first();
            $parts[] = DB::table('bnet_characters')->where('region', $region)->whereIn('name_key', $keys)->selectRaw('count(*) as n, max(updated_at) as updated, max(checked_at) as checked')->first();
            $parts[] = DB::table('bnet_character_sections as s')->join('bnet_characters as c', 'c.id', '=', 's.character_id')
                ->where('c.region', $region)->whereIn('c.name_key', $keys)->selectRaw('count(*) as n, max(s.fetched_at) as at')->first();
            $parts[] = DB::table('bnet_guild_members as m')->join('bnet_guilds as g', 'g.id', '=', 'm.guild_id')
                ->where('g.region', $region)->whereIn('m.name_key', $keys)
                ->selectRaw("count(*) as n, max(g.updated_at) as updated, max(g.roster_at) as roster, coalesce(sum(hashtext(g.battlenet_id::text || ':' || coalesce(m.rank::text, ''))), 0) as h")->first();
            $parts[] = DB::table('characters')->whereIn('name_key', $keys)->selectRaw("count(*) as n, max(last_seen_at) as seen, coalesce(sum(sessions_decoded), 0) as sessions, coalesce(sum(hashtext(updated_at::text || ':' || is_public::text || ':' || coalesce(account_id::text, '') || ':' || coalesce(first_level::text, ''))), 0) as h")->first();
            $parts[] = DB::table('bnet_character_snapshots as p')->join('bnet_characters as c', 'c.id', '=', 'p.character_id')
                ->where('c.region', $region)->whereIn('c.name_key', $keys)->selectRaw('count(*) as n, max(p.login_at) as login, max(p.updated_at) as updated')->first();
            $parts[] = self::meanings();
        }

        return substr(sha1((string) json_encode($parts)), 0, self::LENGTH);
    }

    /** What the stored achievement meanings say, by content: the daily read rewrites every row's `read_at` and changes nothing else. */
    public static function meanings(): ?object
    {
        return DB::table('bnet_achievements')->selectRaw("count(*) as n, coalesce(sum(hashtext(id::text || ':' || name || ':' || kind || ':' || coalesce(subject, '') || ':' || coalesce(amount::text, '') || ':' || account_wide::text)), 0) as h")->first();
    }
}
