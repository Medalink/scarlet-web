<?php

namespace App\View\Character;

use App\Support\GearSlot;
use App\Support\ItemBind;
use App\Support\ItemIcons;
use App\Support\StatGroup;
use App\Support\StatKey;
use App\View\Format;
use App\View\ItemTypes;

/**
 * The Gear section of /c/{name} (docs/comps/character.html): the tiles of the 19 slots around a centre, from the rows of
 * App\Actions\Public\CharacterGear. A tile's tooltip lines come from the stored `GT` text, else the item's stored `IT` text,
 * else are built from the item's stored facts; the game's enchant ids carry no name here, so the enchant says only that
 * there is one.
 *
 * @phpstan-type Tip list<array{text: string, note: bool}>
 * @phpstan-type Tile array{slot: int, label: string, empty: bool, q: string|null, name: string, href: string|null, sub: string|null, icon: string|null, aria: string, tip: Tip}
 */
final class Gear
{
    private const string SEPARATOR = ' | ';

    /**
     * Null when the character has no gear row.
     *
     * @param  array<int, array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}>  $gear
     * @param  array<string, float>  $stats
     * @param  array<int, array{item: int, durability: int}>  $durability  the item and durability Blizzard states for a slot, by `GearSlot` value
     * @return array{left: list<Tile>, right: list<Tile>, weapons: list<Tile>, mid: array{name: string, line: string, groups: list<array{title: string, rows: list<array{label: string, value: string}>}>}}|null
     */
    public static function data(array $gear, array $stats, string $name, ?int $level, ?string $race, ?string $class, array $durability = []): ?array
    {
        if ($gear === []) {
            return null;
        }

        $icons = ItemIcons::icons(array_values(array_filter(array_map(fn (array $worn): ?int => $worn['item_id'], $gear))));
        $tiles = fn (array $slots): array => array_values(array_map(fn (GearSlot $slot): array => self::tile($slot, $gear[$slot->value] ?? null, $icons, $durability), $slots));

        return [
            'left' => $tiles(GearSlot::left()),
            'right' => $tiles(GearSlot::right()),
            'weapons' => $tiles(GearSlot::weapons()),
            'mid' => ['name' => $name, 'line' => Format::character($level, $race, $class), 'groups' => self::groups($stats)],
        ];
    }

    /**
     * @param  array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}|null  $worn
     * @param  array<int, string|null>  $icons
     * @param  array<int, array{item: int, durability: int}>  $durability
     * @return Tile
     */
    private static function tile(GearSlot $slot, ?array $worn, array $icons, array $durability): array
    {
        $label = $slot->label();
        if ($worn === null || $worn['item_id'] === null) {
            return ['slot' => $slot->value, 'label' => $label, 'empty' => true, 'q' => null, 'name' => $label, 'href' => null, 'sub' => null, 'icon' => null, 'aria' => $label.', empty', 'tip' => []];
        }

        $itemId = $worn['item_id'];
        $name = $worn['name'] ?? 'Item '.$itemId;
        $quality = $worn['item']?->quality;

        return [
            'slot' => $slot->value,
            'label' => $label,
            'empty' => false,
            'q' => $quality === null ? null : 'q'.min(5, max(0, (int) $quality)),
            'name' => $name,
            'href' => '/items/'.$itemId,
            'sub' => self::sub($worn),
            'icon' => $icons[$itemId] ?? null,
            'aria' => $label.': '.$name,
            'tip' => self::withDurability(self::tip($worn, $name), ($durability[$slot->value]['item'] ?? null) === $itemId ? $durability[$slot->value]['durability'] : null),
        ];
    }

    /**
     * "Durability N" goes where the game puts it: after the stats, before the class, requirement, effect and sell lines, at the end without one, and never twice.
     *
     * @param  Tip  $tip
     * @return Tip
     */
    private static function withDurability(array $tip, ?int $durability): array
    {
        if ($durability === null) {
            return $tip;
        }
        foreach ($tip as $line) {
            if (str_starts_with($line['text'], 'Durability ')) {
                return $tip;
            }
        }
        $line = ['text' => 'Durability '.$durability, 'note' => false];
        foreach ($tip as $at => $held) {
            if (preg_match('/^(Classes:|Requires |Equip:|Use:|Chance on hit:|Sell Price)/', $held['text']) === 1) {
                array_splice($tip, $at, 0, [$line]);

                return $tip;
            }
        }

        return [...$tip, $line];
    }

    /**
     * @param  array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}  $worn
     */
    private static function sub(array $worn): ?string
    {
        $parts = [];
        if (($worn['enchant_id'] ?? 0) > 0) {
            $parts[] = 'Enchanted';
        }
        foreach ($worn['gems'] as $gem) {
            $parts[] = $worn['gem_names'][$gem] ?? 'Gem';
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * @param  array{item_id: int|null, enchant_id: int|null, gems: list<int>, tooltip: string|null, name: string|null, gem_names: array<int, string>, item: \stdClass|null}  $worn
     * @return Tip
     */
    private static function tip(array $worn, string $name): array
    {
        $stored = $worn['tooltip'] ?? $worn['item']?->tooltip;
        if ($stored !== null && trim((string) $stored) !== '') {
            return self::segments((string) $stored);
        }

        $lines = [['text' => $name, 'note' => false]];
        $item = $worn['item'];
        if ($item !== null) {
            $bind = ItemBind::tryFrom((int) $item->bind_type);
            $type = $item->class_id === null ? '' : ucfirst(ItemTypes::describe((int) $item->class_id, $item->subclass_id === null ? null : (int) $item->subclass_id, $item->equip_loc));
            $lines = [...$lines, ...array_map(fn (string $text): array => ['text' => $text, 'note' => false], array_values(array_filter([
                $bind === null ? null : self::bind($bind),
                $type === '' ? null : $type,
                $item->required_level > 0 ? 'Requires Level '.$item->required_level : null,
                $item->item_level > 0 ? 'Item Level '.$item->item_level : null,
            ])))];
        }
        if (($worn['enchant_id'] ?? 0) > 0) {
            $lines[] = ['text' => 'Enchanted', 'note' => true];
        }
        foreach ($worn['gems'] as $gem) {
            $lines[] = ['text' => $worn['gem_names'][$gem] ?? 'Gem', 'note' => true];
        }
        if ($item !== null && $item->sell_price > 0) {
            $lines[] = ['text' => 'Sell Price: '.Format::moneyText((int) $item->sell_price), 'note' => false];
        }

        return $lines;
    }

    private static function bind(ItemBind $bind): string
    {
        return match ($bind) {
            ItemBind::Pickup => 'Binds when picked up',
            ItemBind::Equip => 'Binds when equipped',
            ItemBind::Use => 'Binds when used',
            ItemBind::Quest => 'Quest Item',
        };
    }

    /**
     * The stored text puts the left and the right text of every tooltip line side by side, so each piece is a line.
     *
     * @return Tip
     */
    private static function segments(string $text): array
    {
        $lines = [];
        foreach (explode(self::SEPARATOR, $text) as $piece) {
            $piece = trim($piece);
            if ($piece !== '') {
                $lines[] = ['text' => $piece, 'note' => $lines !== [] && str_starts_with($piece, '+')];
            }
        }

        return $lines;
    }

    /**
     * The stored stats as the game groups them; a key with no row and a group with no key are left out.
     *
     * @param  array<string, float>  $stats
     * @return list<array{title: string, rows: list<array{label: string, value: string}>}>
     */
    private static function groups(array $stats): array
    {
        $groups = [];
        foreach (StatGroup::cases() as $group) {
            $rows = [];
            foreach (StatKey::cases() as $key) {
                if ($key->group() === $group && isset($stats[$key->value])) {
                    $rows[] = ['label' => $key->label(), 'value' => $key->format($stats[$key->value])];
                }
            }
            if ($rows !== []) {
                $groups[] = ['title' => $group->value, 'rows' => $rows];
            }
        }

        return $groups;
    }
}
