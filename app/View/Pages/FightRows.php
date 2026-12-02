<?php

namespace App\View\Pages;

use App\Support\DungeonMaps;
use App\Support\Fights\FightUpload;
use App\Support\HiddenPlayers;
use App\View\Dates;
use App\View\Format;

/** The words and cells the fight pages share (docs/DESIGN.md, Combat log fights, Fight and player pages). */
final class FightRows
{
    public static function label(string $kind, ?string $name): string
    {
        if ($name !== null && $name !== '') {
            return $name;
        }

        return $kind === FightUpload::ENCOUNTER ? 'Encounter' : 'Trash';
    }

    public static function result(string $kind, ?bool $success): string
    {
        if ($kind !== FightUpload::ENCOUNTER || $success === null) {
            return '';
        }

        return $success ? 'Kill' : 'Wipe';
    }

    public static function length(?float $seconds): string
    {
        return $seconds === null || $seconds <= 0 ? '–' : Format::duration($seconds);
    }

    public static function rate(int $amount, ?float $seconds): string
    {
        return $seconds === null || $seconds <= 0 ? '–' : Format::number($amount / $seconds);
    }

    public static function playerPath(string $name): string
    {
        return '/players/'.rawurlencode($name);
    }

    /** The link of a player's page, or null for a name a page prints as {@see HiddenPlayers::label()}. */
    public static function playerHref(string $name): ?string
    {
        return $name === HiddenPlayers::label() ? null : self::playerPath($name);
    }

    /**
     * A player's cell: the name, linked unless it is hidden.
     *
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    public static function player(string $name, array $more = []): array
    {
        $href = self::playerHref($name);

        return ['text' => Format::characterName($name), ...($href === null ? [] : ['href' => $href]), ...$more];
    }

    /** @return array{text: string, href?: string} */
    public static function instance(?int $id): array
    {
        if ($id === null) {
            return ['text' => 'Open world'];
        }
        $known = DungeonMaps::instance($id);
        if ($known === null) {
            return ['text' => 'Instance '.$id];
        }

        return ['text' => $known['name'] ?? 'Instance '.$id, 'href' => '/dungeons/'.$id];
    }

    /**
     * The table of a list of fights: when, the fight, where, how it ended and how long it took, then the cells `$extra`
     * returns for each fight, under `$columns`.
     *
     * @param  list<array<string, mixed>>  $fights  the rows of App\Support\Fights\FightListing
     * @param  list<array{label: string, numeric?: bool}>  $columns
     * @param  callable(array<string, mixed>): list<mixed>  $extra
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public static function table(array $fights, array $columns, callable $extra): array
    {
        return [
            'columns' => [['label' => 'When'], ['label' => 'Fight'], ['label' => 'Where'], ['label' => 'Result'], ['label' => 'Length', 'numeric' => true], ...$columns],
            'rows' => array_map(fn (array $fight): array => ['cells' => [
                ['date' => Dates::dayTime($fight['at'])],
                ['text' => self::label($fight['kind'], $fight['name']), 'href' => '/fights/'.$fight['id']],
                self::instance($fight['instance']),
                self::result($fight['kind'], $fight['success']),
                self::length($fight['seconds']),
                ...$extra($fight),
            ]], $fights),
        ];
    }

    /**
     * The "Players" and "Top damage" cells of a fight in a list.
     *
     * @param  array<string, mixed>  $fight
     * @return list<mixed>
     */
    public static function crowd(array $fight): array
    {
        $top = $fight['top'];

        return [
            Format::number($fight['players']),
            $top === null ? '–' : self::player($top['name']),
            $top === null ? '–' : Format::number($top['damage']),
        ];
    }

    /** @return list<array{label: string, numeric?: bool}> */
    public static function crowdColumns(): array
    {
        return [['label' => 'Players', 'numeric' => true], ['label' => 'Top damage'], ['label' => 'Damage', 'numeric' => true]];
    }
}
