<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Facades\DB;

/**
 * The fingerprint of what one name's history is read from, for a viewer: the character Scarlet holds and whether the
 * viewer sees it, its claim, Blizzard's profile with its snapshots and latest section read, the other characters of the
 * claim's account, and the stored achievement meanings. Worked out for all names at once from aggregates, so a history is
 * read again only for the names whose fingerprint moved.
 */
final class ArmoryHistoryPrint
{
    private const int LENGTH = 16;

    /**
     * @param  list<string>  $keys  name keys
     * @return array<string, string> by name key
     */
    public static function of(array $keys, ?int $viewer): array
    {
        if ($keys === []) {
            return [];
        }
        $region = (string) config('scarlet.battlenet.region');
        $meanings = ArmoryRevision::meanings();
        $held = DB::table('characters')->whereIn('name_key', $keys)->get(['name_key', 'updated_at', 'is_public', 'account_id'])->keyBy('name_key');
        $claims = DB::table('character_claims')->whereIn('name_key', $keys)->selectRaw('name_key, battlenet_id, claimed_at, hashtext(profile::text) as h')->get()->keyBy('name_key');
        $profiles = DB::table('bnet_characters as c')->where('c.region', $region)->whereIn('c.name_key', $keys)
            ->selectRaw('c.name_key, c.battlenet_id, c.updated_at, c.checked_at, (select count(*) from bnet_character_snapshots p where p.character_id = c.id) as snapshots, (select max(p.updated_at) from bnet_character_snapshots p where p.character_id = c.id) as snapshot_at, (select max(s.fetched_at) from bnet_character_sections s where s.character_id = c.id) as fetched_at, (select count(*) from bnet_character_sections s where s.character_id = c.id) as sections')
            ->get()->keyBy('name_key');
        $siblings = DB::table('character_claims as c')->join('character_claims as o', fn ($join) => $join->on('o.identity_id', '=', 'c.identity_id')->on('o.name_key', '<>', 'c.name_key'))
            ->leftJoin('bnet_characters as b', fn ($join) => $join->on('b.name_key', '=', 'o.name_key')->where('b.region', $region))
            ->leftJoin('bnet_character_snapshots as p', 'p.character_id', '=', 'b.id')
            ->leftJoin('characters as h', 'h.name_key', '=', 'o.name_key')
            ->whereIn('c.name_key', $keys)->groupBy('c.name_key')
            ->selectRaw("c.name_key, md5(string_agg(distinct o.name_key || ':' || o.hidden::text || ':' || o.profile::text, ',' order by o.name_key || ':' || o.hidden::text || ':' || o.profile::text)) as claims, max(b.updated_at) as profile_at, count(distinct (p.character_id, p.login_at)) as snapshots, max(p.updated_at) as snapshot_at, max(h.updated_at) as seen_at")
            ->get()->keyBy('name_key');

        $prints = [];
        foreach ($keys as $key) {
            $character = $held->get($key);
            $visible = $character !== null && ($character->is_public || ($viewer !== null && $character->account_id === $viewer));
            $parts = [ArmoryAnswer::VERSION, $visible, $character?->updated_at, $claims->get($key), $profiles->get($key), $siblings->get($key), $meanings];
            $prints[$key] = substr(sha1((string) json_encode($parts)), 0, self::LENGTH);
        }

        return $prints;
    }
}
