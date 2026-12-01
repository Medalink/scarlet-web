<?php

namespace App\Support;

/** The specs the talent pages list: one for each spec page, which counts every tab of a class that has the spec's name. */
final class SpecPages
{
    /**
     * Tabs that share a name add up, and the row keeps the tab with the most characters, with every tab of the page in `tabs`. Most characters first.
     *
     * @param  list<array{class: string, class_slug: string, tab_id: int, name: string, slug: string, characters: int}>  $specs
     * @return list<array{class: string, class_slug: string, tab_id: int, name: string, slug: string, characters: int, tabs: list<int>}>
     */
    public static function merge(array $specs): array
    {
        usort($specs, fn (array $a, array $b): int => [$b['characters'], $a['class'], $a['tab_id']] <=> [$a['characters'], $b['class'], $b['tab_id']]);
        $pages = [];
        foreach ($specs as $spec) {
            $key = $spec['class_slug'].'/'.$spec['slug'];
            if (! isset($pages[$key])) {
                $pages[$key] = [...$spec, 'tabs' => [$spec['tab_id']]];

                continue;
            }
            $pages[$key]['characters'] += $spec['characters'];
            $pages[$key]['tabs'][] = $spec['tab_id'];
        }
        $list = array_values($pages);
        usort($list, fn (array $a, array $b): int => [$b['characters'], $a['class'], $a['tab_id']] <=> [$a['characters'], $b['class'], $b['tab_id']]);

        return $list;
    }
}
