<?php

namespace App\Models;

use App\Support\Battlenet\Refusals;

/**
 * The rulesets of WoW Forever. A ruleset is a permanent choice for each character: the game has no call that
 * names it, so a character's kind comes from Blizzard's profile of it or from its home realm (docs/DESIGN.md,
 * Rulesets), and a `rulesets` row carries the kind of the characters filed under it.
 */
enum RulesetKind: string
{
    case Normal = 'normal';
    case Pvp = 'pvp';
    case Roleplay = 'roleplay';
    case RoleplayPvp = 'roleplay-pvp';
    case Hardcore = 'hardcore';

    /** Blizzard's ids of the rulesets that are out. Hardcore's id is not known and Hardcore is not out. */
    private const array BATTLENET_IDS = [
        1 => self::Pvp,
        2 => self::Normal,
        3 => self::Roleplay,
        15 => self::RoleplayPvp,
    ];

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Pvp => 'PvP',
            self::Roleplay => 'Roleplay',
            self::RoleplayPvp => 'Roleplay PvP',
            self::Hardcore => 'Hardcore',
        };
    }

    /** The `rulesets.war_mode` of a kind's row: the server filter of the pages keeps PvE and PvP kinds apart by it. */
    public function warMode(): string
    {
        return match ($this) {
            self::Normal, self::Roleplay => Ruleset::WAR_MODE_OFF,
            self::Pvp, self::RoleplayPvp => Ruleset::WAR_MODE_ON,
            self::Hardcore => Ruleset::WAR_MODE_UNKNOWN,
        };
    }

    /** The part of a slug from before kinds that names the kind. No other part of such a slug starts with `k`. */
    public function slugToken(): string
    {
        return match ($this) {
            self::Normal => 'kn',
            self::Pvp => 'kp',
            self::Roleplay => 'kr',
            self::RoleplayPvp => 'krp',
            self::Hardcore => 'kh',
        };
    }

    /** The kind of a Blizzard ruleset id. An id this code has no kind for gives null and is logged once a day. */
    public static function fromBattlenet(int $id): ?self
    {
        $kind = self::BATTLENET_IDS[$id] ?? null;
        if ($kind === null) {
            Refusals::warn("ruleset id {$id}");
        }

        return $kind;
    }

    /** The Blizzard ruleset id of a kind, null for a kind that has none. */
    public function battlenetId(): ?int
    {
        $id = array_search($this, self::BATTLENET_IDS, true);

        return $id === false ? null : $id;
    }

    /**
     * SQL for the kind of a Blizzard ruleset id held in a column or expression, null for an id with no kind. The
     * expression is compared as text, so a value read out of JSON needs no cast.
     *
     * @param  literal-string  $expression
     * @return literal-string
     */
    public static function battlenetSql(string $expression): string
    {
        $arms = '';
        foreach (self::BATTLENET_IDS as $id => $kind) {
            $arms .= " when '{$id}' then '{$kind->value}'";
        }

        return "(case ({$expression})::text{$arms} end)";
    }

    /** What the rulesets page says the ruleset is. */
    public function summary(): string
    {
        return match ($this) {
            self::Normal => 'Quests, dungeons and monsters. Open-world PvP only if you opt in. Both factions.',
            self::Pvp => 'Open-world combat outside sanctuaries. One faction per player.',
            self::Roleplay => 'Stricter naming and behaviour rules, a PvE focus and outdoor zones separate from non-RP players. Both factions.',
            self::RoleplayPvp => 'Roleplay rules plus open-world faction PvP.',
            self::Hardcore => 'One life. Fallen characters can transfer out.',
        };
    }

    /** Hardcore is planned and not out yet, so no character can be on it and the pages show it disabled. */
    public function available(): bool
    {
        return $this !== self::Hardcore;
    }

    /**
     * The kind a combination of recorded signals names by itself, or null. Only the hardcore flag does. The kind of
     * everything else is the kind of its character (`rulesets.kind`), which Blizzard's profile or the realm gives.
     */
    public static function of(?bool $hardcore, ?int $modeRecord): ?self
    {
        return match (true) {
            $hardcore === true => self::Hardcore,
            default => null,
        };
    }
}
