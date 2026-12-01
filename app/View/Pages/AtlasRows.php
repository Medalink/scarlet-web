<?php

namespace App\View\Pages;

use App\Support\Atlas\AtlasFirst;
use App\Support\ItemIcons;
use App\View\Dates;
use App\View\Format;
use App\View\ItemTypes;

/** The rows of the `/atlas` tables, from the rows of its readers. */
final class AtlasRows
{
    private const string NONE = '–';

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{cells: list<array<string, mixed>|string>}>
     */
    public static function items(array $rows): array
    {
        $icons = array_filter(ItemIcons::icons(array_map(fn (array $row): int => $row['id'], $rows)));

        return array_map(function (array $row) use ($icons): array {
            $source = $row['source'];

            return ['cells' => [
                [...($icons === [] ? [] : ['icon' => $icons[$row['id']] ?? null]), 'text' => $row['name'] ?? 'Item '.$row['id'], 'href' => '/items/'.$row['id'], 'class' => ItemTypes::quality($row['quality'])],
                $row['lines'] === [] ? self::NONE : ['lines' => $row['lines']],
                self::when($row['first']),
                self::by($row['first']),
                $source === null ? self::NONE : ['text' => $source['kind']->title($source['name'], $source['id']), 'href' => $source['kind']->page($source['id']), 'note' => $source['estimate']->counts()],
            ]];
        }, $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{cells: list<array<string, mixed>|string>}>
     */
    public static function newest(array $rows, string $path, string $fallback): array
    {
        return array_map(fn (array $row): array => ['cells' => [
            ['text' => $row['name'] ?? $fallback.$row['id'], 'href' => $path.$row['id']],
            ['date' => Dates::day($row['day'])],
            self::by($row['first']),
            $row['zone'] === null ? self::NONE : ['text' => $row['zone']['name'] ?? 'Zone '.$row['zone']['id'], 'href' => '/zones/'.$row['zone']['id']],
            $row['figure'] === null ? self::NONE : Format::number($row['figure']),
        ]], $rows);
    }

    /** @return array<string, mixed>|string */
    private static function when(?AtlasFirst $first): array|string
    {
        return $first === null ? self::NONE : ['date' => Dates::day($first->at)];
    }

    /** @return array<string, mixed>|string */
    private static function by(?AtlasFirst $first): array|string
    {
        if ($first === null) {
            return self::NONE;
        }

        return $first->by === null ? 'a player' : ['text' => $first->by, 'href' => '/c/'.rawurlencode($first->by)];
    }
}
