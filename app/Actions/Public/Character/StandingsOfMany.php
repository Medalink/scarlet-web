<?php

namespace App\Actions\Public\Character;

use App\Models\Character;
use App\Support\Board;
use App\Support\BoardQuery;
use App\Support\PageScope;
use App\Support\Server;

/** Where one or several characters stand on each board, among public characters of every ruleset and server, from one statement for all the boards. */
class StandingsOfMany
{
    public function __construct(private readonly BoardQuery $boards) {}

    /**
     * A character that is not public is on no board.
     *
     * @param  list<Character>  $characters
     * @return array<int, list<array{board: string, title: string, place: int, total: int, value: int|float}>> by character id, each best place first and in the order of the boards for equal places
     */
    public function handle(array $characters): array
    {
        $found = [];
        $public = [];
        foreach ($characters as $character) {
            $found[$character->id] = [];
            if ($character->is_public) {
                $public[] = $character->id;
            }
        }
        if ($public === []) {
            return $found;
        }
        $placed = [];
        foreach ($this->boards->standings(new PageScope(null, Server::All, null), $public) as $row) {
            $placed[(int) $row->character_id][$row->board] = $row;
        }
        foreach ($placed as $id => $rows) {
            foreach (Board::cases() as $board) {
                $row = $rows[$board->value] ?? null;
                if ($row === null) {
                    continue;
                }
                $found[$id][] = ['board' => $board->value, 'title' => $board->title(), 'place' => (int) $row->place, 'total' => (int) $row->total, 'value' => $this->boards->value($row->value)];
            }
            usort($found[$id], fn (array $a, array $b): int => $a['place'] <=> $b['place']);
        }

        return $found;
    }
}
