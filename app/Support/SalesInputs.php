<?php

namespace App\Support;

/**
 * The sharing groups the sales rule reads (docs/DESIGN.md, Sales and holdings): `loot`, `economy` and `names` are
 * required, `imports` refines the result. The order is the one `scarlet-part sales` ranks lines of equal time by.
 */
final class SalesInputs
{
    public const array GROUPS = [SharingGroup::LOOT, SharingGroup::ECONOMY, SharingGroup::IMPORTS, SharingGroup::NAMES];

    public const array REQUIRED = [SharingGroup::LOOT, SharingGroup::ECONOMY, SharingGroup::NAMES];

    /** The tables of one character's sales rows, which a removed input group empties and a removed character takes along. */
    public const array TABLES = ['character_sales', 'character_holdings', 'character_sale_summaries'];

    /** Where a rebuild writes its sale and holding rows before swapping them in; they go wherever `TABLES` rows go. */
    public const array STAGING = ['character_sales_staging', 'character_holdings_staging'];

    /** Staged rows this old were left by a build that died, since a build never runs for as long. */
    public const int STAGED_STALE_SECONDS = 3600;

    /**
     * The set digest of the parts of a query on `parts`: the XOR of the first 8 bytes of their ids, 0 for none. Part
     * times have a precision of one second, so the newest time and the number of parts can stay the same while the
     * parts differ; the ids, which are the hash of the text, cannot. No value goes in, so it binds nothing.
     */
    public const string PARTS_DIGEST = "coalesce(bit_xor(('x' || encode(substr(parts.id, 1, 8), 'hex'))::bit(64)::bigint), 0)";
}
