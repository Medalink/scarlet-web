<?php

namespace App\Support;

/**
 * The item icons on the `maps` disk under `items/` (tools/scene-art/items.mjs), served at `/item-icons/<file id>.png`. An
 * item the art map lacks takes the icon Blizzard's item media named for it (`LearnedItemIcons`).
 */
final class ItemIcons
{
    public static function path(string $inside): string
    {
        return self::folder()->path($inside);
    }

    /**
     * @param  array<int, int>  $itemIds
     * @return array<int, string|null> the address of each item's icon, null when neither the art nor Blizzard's media has one
     */
    public static function icons(array $itemIds): array
    {
        $icons = self::artIcons($itemIds);
        $without = array_keys(array_filter($icons, fn (?string $address): bool => $address === null));
        if ($without === []) {
            return $icons;
        }

        return array_replace($icons, LearnedItemIcons::icons($without));
    }

    /**
     * @param  array<int, int>  $itemIds
     * @return array<int, string|null> the address of each item's icon from the art map alone
     */
    public static function artIcons(array $itemIds): array
    {
        return self::folder()->icons($itemIds);
    }

    /** The icon file id of an item in the art map alone; null when the map lacks it. */
    public static function fileFor(int $itemId): ?int
    {
        return self::folder()->fileFor($itemId);
    }

    private static function folder(): IconFolder
    {
        return new IconFolder('items', 'item-icons');
    }
}
