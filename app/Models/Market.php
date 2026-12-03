<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One AHledger auction house: a game, ruleset, faction and region, keyed by its API id (`forever.pvp.horde.us`). The
 * import keeps the ETag and scan time of the price table it last stored, so an unchanged table costs a 304.
 *
 * @property string $id
 * @property string $ruleset
 * @property string $faction
 * @property string $region
 * @property string $label
 * @property MarketSource $source
 * @property bool $pulled `enabled` is "readers use this market"; `pulled` is "its source's importer fetches it".
 * @property bool $enabled
 * @property string|null $etag
 * @property Carbon|null $scanned_at
 * @property Carbon|null $polled_at
 * @property string|null $status
 */
class Market extends Model
{
    public const string GAME = 'forever';

    public const string CREDIT = 'AHledger';

    public const string CREDIT_BLIZZARD = 'Blizzard';

    public const string SITE = 'https://ahledger.com';

    public const string ID_BATTLENET = 'bnet';

    public const string STATUS_STORED = 'stored';

    public const string STATUS_UNCHANGED = 'unchanged';

    public const string STATUS_SAME_SCAN = 'same scan';

    public const string STATUS_UNREADABLE = 'unreadable';

    public const string STATUS_RETRY = 'retry';

    public const string STATUS_REFUSED = 'refused';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['source' => MarketSource::class, 'pulled' => 'boolean', 'enabled' => 'boolean', 'scanned_at' => 'datetime', 'polled_at' => 'datetime'];
    }

    /** The id of the Blizzard market of a cell: `bnet.pvp.horde.us`. */
    public static function battlenetId(string $ruleset, string $faction, string $region): string
    {
        return implode('.', [self::ID_BATTLENET, $ruleset, $faction, $region]);
    }

    /** The name of the Blizzard market of a cell: its AHledger twin's name with the source, `PvP Horde US (Blizzard)`. */
    public static function battlenetLabel(string $ruleset, string $faction, string $region): string
    {
        $cell = self::query()->where('source', MarketSource::Ahledger->value)
            ->where('ruleset', $ruleset)->where('faction', $faction)->where('region', $region)
            ->value('label');

        return ($cell ?? ucwords("{$ruleset} {$faction}").' '.strtoupper($region)).' (Blizzard)';
    }

    /** AHledger's page of an item, or of the item on one market: the link its terms ask to carry beside its figures. */
    public static function itemPage(int $itemId, string $itemName, ?string $marketId = null): string
    {
        return self::SITE.'/items/'.$itemId.'-'.Str::slug($itemName).($marketId === null ? '' : '/'.$marketId);
    }

    /** The market as the price table's header names it: `forever/pvp/horde/us`. */
    public function slug(): string
    {
        return str_replace('.', '/', $this->id);
    }
}
