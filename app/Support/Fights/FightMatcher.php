<?php

namespace App\Support\Fights;

/**
 * FORMAT.md's identity rule over uploads that share one instance key (docs/DESIGN.md, Combat log fights): two uploads
 * are one fight when both are encounter fights with the same encounter ids and starts within 30 seconds, or both are
 * other fights whose spans lie within 30 seconds of each other and share a player. The fights of one session are
 * different fights, so a fight never holds two uploads of one session: the candidate pairs are taken nearest start
 * first, and a pair is skipped when it would put two uploads of one session in the same fight. A fight of one uploader
 * therefore matches the fight of another that began closest to it, not the packs fought before and after it.
 */
final class FightMatcher
{
    public const int WINDOW_MS = 30_000;

    /**
     * @param  list<FightUpload>  $uploads
     * @return list<non-empty-list<FightUpload>> each fight's uploads, the fights in order of their first start
     */
    public function components(array $uploads): array
    {
        usort($uploads, fn (FightUpload $a, FightUpload $b): int => [$a->startMs, $a->characterId, $a->sessionStart, $a->fightNo] <=> [$b->startMs, $b->characterId, $b->sessionStart, $b->fightNo]);
        $count = count($uploads);

        $pairs = [];
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if ($uploads[$j]->startMs - $uploads[$i]->endMs() > self::WINDOW_MS) {
                    break;
                }
                if ($this->same($uploads[$i], $uploads[$j])) {
                    $pairs[] = [$uploads[$j]->startMs - $uploads[$i]->startMs, $i, $j];
                }
            }
        }
        sort($pairs);

        $parent = $count === 0 ? [] : range(0, $count - 1);
        $sessions = [];
        foreach ($uploads as $index => $upload) {
            $sessions[$index] = [$upload->characterId.':'.$upload->sessionStart => true];
        }
        foreach ($pairs as [, $i, $j]) {
            $a = $this->root($parent, $i);
            $b = $this->root($parent, $j);
            if ($a === $b || array_intersect_key($sessions[$a], $sessions[$b]) !== []) {
                continue;
            }
            $parent[$b] = $a;
            $sessions[$a] += $sessions[$b];
        }
        $this->bridge($uploads, $parent);

        $groups = [];
        foreach ($uploads as $index => $upload) {
            $groups[$this->root($parent, $index)][] = $upload;
        }

        return array_values($groups);
    }

    private function same(FightUpload $a, FightUpload $b): bool
    {
        if ($a->instanceKey === null || $a->instanceKey !== $b->instanceKey || $a->kind !== $b->kind || $a->sameSession($b)) {
            return false;
        }
        if ($a->kind === FightUpload::ENCOUNTER) {
            return $a->encounterIds === $b->encounterIds && abs($a->startMs - $b->startMs) <= self::WINDOW_MS;
        }

        return max($a->startMs, $b->startMs) - min($a->endMs(), $b->endMs()) <= self::WINDOW_MS
            && array_intersect_key($a->guids, $b->guids) !== [];
    }

    /**
     * Two clients cut trash differently, so one `t` fight of an upload can span several of another's. Such an upload
     * joins the fights it truly overlaps (no 30 seconds of slack) into one, though they hold two uploads of a session.
     *
     * @param  list<FightUpload>  $uploads
     * @param  array<int, int>  $parent
     */
    private function bridge(array $uploads, array &$parent): void
    {
        $count = count($uploads);
        $neighbours = array_fill(0, $count, []);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count && $uploads[$j]->startMs < $uploads[$i]->endMs(); $j++) {
                if ($this->overlaps($uploads[$i], $uploads[$j])) {
                    $neighbours[$i][] = $j;
                    $neighbours[$j][] = $i;
                }
            }
        }
        foreach ($neighbours as $index => $near) {
            $spanned = [];
            foreach ($near as $j) {
                $spanned[$this->root($parent, $j)] = true;
            }
            if (count($spanned) < 2) {
                continue;
            }
            $spanned[$this->root($parent, $index)] = true;
            $roots = array_keys($spanned);
            foreach (array_slice($roots, 1) as $other) {
                $parent[$this->root($parent, $other)] = $this->root($parent, $roots[0]);
            }
        }
    }

    private function overlaps(FightUpload $a, FightUpload $b): bool
    {
        return $a->kind !== FightUpload::ENCOUNTER
            && $a->instanceKey !== null
            && $a->instanceKey === $b->instanceKey
            && $a->kind === $b->kind
            && ! $a->sameSession($b)
            && $a->startMs < $b->endMs()
            && $b->startMs < $a->endMs()
            && array_intersect_key($a->guids, $b->guids) !== [];
    }

    /** @param  array<int, int>  $parent */
    private function root(array &$parent, int $index): int
    {
        while ($parent[$index] !== $index) {
            $parent[$index] = $parent[$parent[$index]];
            $index = $parent[$index];
        }

        return $index;
    }
}
