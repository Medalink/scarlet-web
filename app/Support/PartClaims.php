<?php

namespace App\Support;

use App\Models\Install;
use App\Models\Part;
use App\Models\PartClaim;
use App\Support\Database\PartIds;

/**
 * The installs that listed a part. A part stays on the server while one install claims it, so a character played
 * on two PCs keeps what each PC uploaded. A claim records the name it was listed under, which tells the two folders an
 * app keeps for a linked character apart (ClaimScope).
 */
final class PartClaims
{
    private const int IDS_PER_QUERY = 5000;

    /**
     * Claim the stored parts among these ids for the install under a name, and move the install's existing claims of
     * them to that name. An id the server does not hold is skipped.
     *
     * @param  list<string>  $hex
     * @param  string  $nameKey  `Character::keyFor` of the name the parts were listed under
     */
    public static function add(Install $install, array $hex, string $nameKey): void
    {
        foreach (array_chunk($hex, self::IDS_PER_QUERY) as $chunk) {
            $stored = PartIds::whereIn(Part::query(), $chunk)->select('parts.id')->selectRaw('?::uuid', [$install->id])->selectRaw('?::text', [$nameKey]);
            PartClaim::query()->insertOrIgnoreUsing(['part_id', 'install_id', 'name_key'], $stored);

            PartClaim::query()
                ->where('install_id', $install->id)
                ->whereIn('part_id', PartIds::whereIn(Part::query(), $chunk)->select('parts.id'))
                ->where(fn ($other) => $other->whereNull('name_key')->orWhere('name_key', '<>', $nameKey))
                ->update(['name_key' => $nameKey]);
        }
    }
}
