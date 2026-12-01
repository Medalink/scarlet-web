<?php

namespace App\Support\Atlas;

use App\Actions\Public\AtlasCreatures;
use App\Actions\Public\AtlasItems;
use App\Actions\Public\AtlasQuests;
use App\Contracts\AtlasReader;
use App\View\Pages\AtlasRows;

/** The tables of `/atlas`: what each is called, which read fills it, its columns and how its rows are drawn. */
enum AtlasView: string
{
    case Items = 'items';
    case Creatures = 'creatures';
    case Quests = 'quests';

    public function label(): string
    {
        return match ($this) {
            self::Items => 'Items',
            self::Creatures => 'Creatures',
            self::Quests => 'Quests',
        };
    }

    /** @return class-string<AtlasReader> */
    public function reader(): string
    {
        return match ($this) {
            self::Items => AtlasItems::class,
            self::Creatures => AtlasCreatures::class,
            self::Quests => AtlasQuests::class,
        };
    }

    /** @return list<array{label: string, numeric?: bool}> */
    public function columns(): array
    {
        return match ($this) {
            self::Items => [['label' => 'Item'], ['label' => 'Tooltip'], ['label' => 'First recorded'], ['label' => 'First recorded by'], ['label' => 'Top source']],
            self::Creatures => [['label' => 'Creature'], ['label' => 'First recorded'], ['label' => 'First recorded by'], ['label' => 'Zone'], ['label' => 'Sightings', 'numeric' => true]],
            self::Quests => [['label' => 'Quest'], ['label' => 'First recorded'], ['label' => 'First recorded by'], ['label' => 'Zone'], ['label' => 'Accepts', 'numeric' => true]],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows  the rows of the reader's page
     * @return list<array{cells: list<array<string, mixed>|string>}>
     */
    public function rows(array $rows): array
    {
        return match ($this) {
            self::Items => AtlasRows::items($rows),
            self::Creatures => AtlasRows::newest($rows, '/creatures/', 'Creature '),
            self::Quests => AtlasRows::newest($rows, '/quests/', 'Quest '),
        };
    }

    public function empty(): string
    {
        return match ($this) {
            self::Items => 'No Forever item has been recorded yet.',
            self::Creatures => 'No creature has been recorded yet.',
            self::Quests => 'No quest has been accepted yet.',
        };
    }

    /** @return array{view?: string, cursor?: string} */
    public function query(?AtlasCursor $cursor = null): array
    {
        return array_filter(['view' => $this === self::Items ? null : $this->value, 'cursor' => $cursor?->encode()]);
    }
}
