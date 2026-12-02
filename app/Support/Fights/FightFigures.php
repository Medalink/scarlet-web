<?php

namespace App\Support\Fights;

/**
 * Whose figures a fight keeps (docs/DESIGN.md, Combat log fights): the fight's own upload is the one that counted the
 * most events, and a player's figures are those of the upload that saw the most of them. No upload is complete, so
 * the rows of the others stay in the `fight_*` tables and are not read.
 */
final class FightFigures
{
    /**
     * Most events, then the earliest start, then the lowest character id.
     *
     * @param  non-empty-list<FightUpload>  $uploads
     */
    public function own(array $uploads): FightUpload
    {
        usort($uploads, fn (FightUpload $a, FightUpload $b): int => [$b->events, $a->startMs, $a->characterId] <=> [$a->events, $b->startMs, $b->characterId]);

        return $uploads[0];
    }

    /**
     * For each player GUID of the fight, the upload whose rows are the player's figures and its row: the largest
     * summed spell count, ties to the fight's own upload when it saw the player, else the earliest upload.
     *
     * @param  non-empty-list<FightUpload>  $uploads
     * @param  array<string, array<string, FightPlayer>>  $players  upload key => guid => row
     * @return array<string, array{0: FightUpload, 1: FightPlayer, 2: string|null}> guid => the upload, its row and the
     *                                                                              class file any upload of the fight gave
     */
    public function players(array $uploads, FightUpload $own, array $players): array
    {
        $candidates = [];
        foreach ($uploads as $upload) {
            foreach ($players[$upload->key()] ?? [] as $guid => $player) {
                $candidates[$guid][] = [$upload, $player];
            }
        }

        $elected = [];
        foreach ($candidates as $guid => $options) {
            usort($options, fn (array $a, array $b): int => [-$a[1]->weight, $a[0] === $own ? 0 : 1, $a[0]->startMs, $a[0]->characterId] <=> [-$b[1]->weight, $b[0] === $own ? 0 : 1, $b[0]->startMs, $b[0]->characterId]);
            $classFile = null;
            foreach ($options as [, $player]) {
                $classFile ??= $player->classFile;
            }
            $elected[$guid] = [$options[0][0], $options[0][1], $classFile];
        }

        return $elected;
    }
}
