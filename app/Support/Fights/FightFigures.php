<?php

namespace App\Support\Fights;

/**
 * Whose figures a fight keeps (docs/DESIGN.md, Combat log fights). Every number an upload declares can be forged, so
 * none picks the winner: the uploads are ranked by how many of the fight's other uploads agree with them, then by how
 * close their event count is to the middle of the fight's uploads, then by the order their sessions were stored. The
 * best upload is the fight's own, and each player's figures come from the best upload that saw the player.
 */
final class FightFigures
{
    /**
     * Best first: most agreeing uploads, then the event count nearest the median, then the earliest stored session.
     *
     * @param  non-empty-list<FightUpload>  $uploads
     * @return non-empty-list<FightUpload>
     */
    public function ranked(array $uploads): array
    {
        $events = array_map(fn (FightUpload $upload): int => $upload->events, $uploads);
        sort($events);
        $count = count($events);
        $median = $count % 2 === 1 ? $events[intdiv($count, 2)] : ($events[$count / 2 - 1] + $events[$count / 2]) / 2;

        $keyed = [];
        foreach ($uploads as $upload) {
            $agreeing = 0;
            foreach ($uploads as $other) {
                $agreeing += $other !== $upload && $this->agree($upload, $other) ? 1 : 0;
            }
            $keyed[] = [[-$agreeing, abs($upload->events - $median), $upload->stored, $upload->characterId, $upload->sessionStart, $upload->fightNo], $upload];
        }
        usort($keyed, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $row): FightUpload => $row[1], $keyed);
    }

    /**
     * For each player GUID of the fight, the best upload that saw the player.
     *
     * @param  non-empty-list<FightUpload>  $ranked
     * @return array<string, FightUpload>
     */
    public function players(array $ranked): array
    {
        $elected = [];
        foreach ($ranked as $upload) {
            foreach ($upload->guids as $guid => $p) {
                $elected[$guid] ??= $upload;
            }
        }

        return $elected;
    }

    /** Same kind, encounter, difficulty, size and outcome, and at least half of the smaller set of players in common. */
    private function agree(FightUpload $a, FightUpload $b): bool
    {
        if ($a->kind !== $b->kind || $a->encounterIds !== $b->encounterIds || $a->difficultyId !== $b->difficultyId || $a->groupSize !== $b->groupSize || $a->success !== $b->success) {
            return false;
        }

        return count(array_intersect_key($a->guids, $b->guids)) * 2 >= min(count($a->guids), count($b->guids));
    }
}
