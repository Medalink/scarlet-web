<?php

namespace App\Support\Fights;

use stdClass;

/**
 * The time spans of each instance key that a change can alter (docs/DESIGN.md, Combat log fights). Open-world keys are
 * shared by everyone on a shard, so a key is never read whole: the uploads a session brought and the fights that lost a
 * source each give a span, and spans closer than the matching tolerance (30 seconds either side) are one window.
 */
final class FightWindows
{
    /**
     * @param  list<FightUpload>  $uploads  counted uploads with no fight yet
     * @param  list<stdClass>  $lost  fights that lost a source, with `instance_key`, `first_ms` and `ended_ms`
     * @return list<FightWindow> the windows of keyed fights, by key and start
     */
    public function build(array $uploads, array $lost): array
    {
        $spans = [];
        foreach ($uploads as $upload) {
            if ($upload->instanceKey !== null) {
                $spans[$upload->instanceKey][] = [$upload->startMs, $upload->endMs(), $upload];
            }
        }
        foreach ($lost as $fight) {
            if ($fight->instance_key !== null) {
                $spans[$fight->instance_key][] = [(int) $fight->first_ms, (int) $fight->ended_ms, null];
            }
        }
        ksort($spans);

        $windows = [];
        foreach ($spans as $key => $list) {
            usort($list, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $from = $list[0][0];
            $until = $list[0][1];
            $inside = [];
            foreach ($list as [$start, $end, $upload]) {
                if ($start > $until + 2 * FightMatcher::WINDOW_MS) {
                    $windows[] = new FightWindow((string) $key, $from, $until, $inside);
                    $from = $start;
                    $until = $end;
                    $inside = [];
                }
                $until = max($until, $end);
                if ($upload !== null) {
                    $inside[] = $upload;
                }
            }
            $windows[] = new FightWindow((string) $key, $from, $until, $inside);
        }

        return $windows;
    }
}
