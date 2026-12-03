<?php

namespace App\Support;

use App\Models\BnetItemIcon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The icons of items the art map lacks, from what Blizzard's item media said (`bnet_item_icons`). A learned file the art
 * store holds is served as the art's own icon; any other is the copy the site stored on the `renders` disk under
 * `icons/`. A page asks for the answers of its ids in one cache read, kept for `CACHE_SECONDS`, and reads the table only
 * for the ids whose answer expired.
 */
final class LearnedItemIcons
{
    private const int CACHE_SECONDS = 300;

    private const array EXTENSIONS = ['png', 'jpg'];

    public static function cacheKey(int $itemId): string
    {
        return 'item-icons:learned:'.$itemId;
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, string|null> the address of each item's icon, null when none is learned or stored
     */
    public static function icons(array $itemIds): array
    {
        $keys = array_combine($itemIds, array_map(self::cacheKey(...), $itemIds));
        /** @var array<string, string|null> $cached */
        $cached = Cache::many(array_values($keys));
        $missing = array_values(array_filter($itemIds, fn (int $id): bool => $cached[$keys[$id]] === null));
        if ($missing !== []) {
            $files = BnetItemIcon::query()->whereIn('item_id', $missing)->whereNotNull('file_id')->pluck('file_id', 'item_id');
            $fresh = [];
            foreach ($missing as $id) {
                $file = $files[$id] ?? null;
                $fresh[$keys[$id]] = $cached[$keys[$id]] = $file === null ? '' : (string) self::address((int) $file);
            }
            Cache::putMany($fresh, self::CACHE_SECONDS);
        }

        $icons = [];
        foreach ($itemIds as $id) {
            $icons[$id] = $cached[$keys[$id]] === '' ? null : $cached[$keys[$id]];
        }

        return $icons;
    }

    public static function inArt(int $file): bool
    {
        return Storage::disk('maps')->exists(ItemIcons::path("icons/{$file}.png"));
    }

    /** The path on the `renders` disk of the copy stored for an icon file, null when there is none. */
    public static function stored(int $file): ?string
    {
        foreach (self::EXTENSIONS as $extension) {
            if (Storage::disk('renders')->exists(self::path($file, $extension))) {
                return self::path($file, $extension);
            }
        }

        return null;
    }

    public static function path(int $file, string $extension): string
    {
        return "icons/{$file}.{$extension}";
    }

    private static function address(int $file): ?string
    {
        if (self::inArt($file)) {
            return "/item-icons/{$file}.png";
        }
        $stored = self::stored($file);

        return $stored === null ? null : '/game-art/'.$stored;
    }
}
