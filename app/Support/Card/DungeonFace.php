<?php

namespace App\Support\Card;

use App\Actions\Rollups\DungeonRuns;
use App\Support\DungeonMaps;
use App\Support\DungeonZones;
use App\View\Format;

/** The card of /dungeons/{instance}: the figures the page leads with, over every ruleset and server, as the page shows them with no filter. Key: the instance id. */
final class DungeonFace implements CardFace
{
    public function __construct(private readonly DungeonRuns $runs) {}

    public function stamp(string $key): ?string
    {
        $instance = $this->id($key);
        if ($instance === null || ! DungeonZones::known($instance, DungeonZones::ids($instance))) {
            return null;
        }
        $runs = $this->runs->handle(null, $instance)[0] ?? null;

        return substr(md5(json_encode([DungeonMaps::instance($instance), $runs]) ?: ''), 0, 12);
    }

    public function paint(string $key, Canvas $canvas): void
    {
        $instance = $this->id($key);
        if ($instance === null || ! DungeonZones::known($instance, DungeonZones::ids($instance))) {
            return;
        }
        $facts = DungeonMaps::instance($instance);
        $runs = $this->runs->handle(null, $instance)[0] ?? null;
        $name = DungeonZones::name($instance, $facts, $runs);
        CardSheet::draw($canvas, ($facts['raid'] ?? false) ? 'Raid' : 'Dungeon');

        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $canvas->text($canvas->fit($name, 124, CardFont::Display, $width), CardSheet::LEFT, 250, 124, CardFont::Display, CardColor::FG, 800);
        $levels = $facts['levels'] ?? null;
        if ($levels !== null) {
            $canvas->text(Format::range($levels[0], $levels[1]), CardSheet::LEFT, 306, 36, CardFont::Body, CardColor::TEXT);
        }
        if ($runs === null) {
            $canvas->text(Format::TOO_FEW.' ran it yet', CardSheet::LEFT, 478, 36, CardFont::Body, CardColor::MUTED);

            return;
        }
        $count = max(1, (int) $runs['runs']);
        $tiles = [
            ['Runs', Format::number($count)],
            ['Characters', Format::number((int) $runs['characters'])],
            ['Median clear time', Format::duration((float) $runs['median'])],
            ['Deaths a run', Format::number((int) $runs['deaths'] / $count, 2)],
        ];
        $column = $width / count($tiles);
        foreach ($tiles as $at => [$label, $value]) {
            $x = CardSheet::LEFT + $at * $column;
            $canvas->text($label, $x, 478, 24, CardFont::Body, CardColor::MUTED);
            $canvas->text($canvas->fit($value, 72, CardFont::Display, $column - 16), $x, 546, 72, CardFont::Display, CardColor::FG, 800);
        }
    }

    private function id(string $key): ?int
    {
        return preg_match('/^[1-9]\d{0,9}$/', $key) === 1 && (int) $key <= 2_147_483_647 ? (int) $key : null;
    }
}
