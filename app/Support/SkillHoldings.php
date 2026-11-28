<?php

namespace App\Support;

/**
 * The skills of one character, read from its sessions oldest first, as the Scarlet app reads them (companion goals.rs).
 *
 * A skill is the group of skill ids that the character's `KN` lines name alike. A group is unlearned when a session's
 * baseline lacks every id of it while the baseline showed the group's category: a row of that category was listed, or the
 * baseline has header rows and none of its collapsed headers could hold the category. A collapsed header could hold it
 * unless an earlier expanded read of the same header, which listed at least one category, showed it never did. A skill
 * line that is not a baseline in the same session, or any later line for an id of the group, makes it learned again.
 */
final class SkillHoldings
{
    /** @var array<int, array{rank: int, max: int, at: int, seq: int}> */
    private array $held = [];

    private int $reads = 0;

    private int $nameLines = 0;

    /** @var array<int, array{0: int, 1: string}> */
    private array $ownName = [];

    /** @var array<int, int> */
    private array $category = [];

    /** @var array<int, array<string, true>> */
    private array $called = [];

    /** @var array<string, int> */
    private array $carriers = [];

    /** @var array<int, int> */
    private array $linkedTo = [];

    /** @var array<string, array<int, true>> */
    private array $headerCategories = [];

    /** @var array<int, int> */
    private array $gone = [];

    private ?SkillBaseline $baseline = null;

    /** @param array<int, string> $global the name each skill id last had in the character's own lines, else its most voted name on the site */
    public function __construct(private readonly array $global) {}

    /**
     * Read one session. `$listings` are its `KN` and `SV` rows, `$lines` its `SL` rows in time order.
     *
     * @param  list<array{kind: string, skill_id: int|null, name: string|null, category_id: int|null, collapsed: bool|null, category_ids: string|null}>  $listings
     * @param  list<array{skill_id: int, rank: int, max: int, at: int, baseline: bool}>  $lines
     */
    public function session(array $listings, array $lines): void
    {
        foreach ($listings as $row) {
            if ($row['kind'] === SkillListingKind::Name->value && $row['skill_id'] !== null) {
                $this->name($row['skill_id'], (string) $row['name'], $row['category_id']);
            }
        }
        foreach ($listings as $row) {
            if ($row['kind'] === SkillListingKind::Header->value) {
                $this->baseline ??= new SkillBaseline;
                $this->baseline->headers[] = ['name' => (string) $row['name'], 'collapsed' => $row['collapsed'] !== false, 'categories' => self::categories((string) $row['category_ids'])];
            }
        }
        foreach ($lines as $line) {
            $this->line($line);
        }
        $this->unlearn();
    }

    /**
     * Each skill with its last rank and ceiling, the time of its last line, and when the first baseline without it was read
     * (null while learned), by name.
     *
     * @return list<array{name: string, names: list<string>, rank: int, max: int, ids: list<int>, last_at: int, gone_at: int|null}>
     */
    public function skills(): array
    {
        $out = [];
        foreach ($this->groups() as $members) {
            $last = null;
            foreach ($members as $id) {
                $last = $last === null || $this->held[$id]['seq'] > $last['seq'] ? $this->held[$id] : $last;
            }
            if ($last === null) {
                continue;
            }
            $gone = array_map(fn (int $id): ?int => $this->gone[$id] ?? null, $members);
            $names = [];
            foreach ($members as $id) {
                $names = [...$names, ...array_keys($this->called[$id] ?? [])];
            }
            $out[] = [
                'name' => $this->shownName($members), 'names' => array_values(array_unique($names)), 'rank' => $last['rank'], 'max' => $last['max'], 'ids' => $members,
                'last_at' => $last['at'], 'gone_at' => in_array(null, $gone, true) ? null : min($gone),
            ];
        }
        usort($out, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $out;
    }

    /** @return list<int> */
    private static function categories(string $list): array
    {
        return array_values(array_map('intval', array_filter(explode(',', $list), is_numeric(...))));
    }

    private function name(int $id, string $name, ?int $category): void
    {
        if ($name !== '') {
            $this->ownName[$id] = [++$this->nameLines, $name];
        }
        if ($category !== null) {
            $this->category[$id] = $category;
        }
    }

    /** @param array{skill_id: int, rank: int, max: int, at: int, baseline: bool} $line */
    private function line(array $line): void
    {
        $id = $line['skill_id'];
        $own = isset($this->ownName[$id]) ? $this->ownName[$id][1] : null;
        $global = $this->global[$id] ?? null;
        if ($own === null && $global === null) {
            return;
        }
        foreach ([$own, $global] as $name) {
            if ($name !== null) {
                $this->link($id, $name);
            }
        }
        $this->held[$id] = ['rank' => $line['rank'], 'max' => $line['max'], 'at' => $line['at'], 'seq' => ++$this->reads];
        foreach ($this->group($id) as $member) {
            unset($this->gone[$member]);
        }
        $this->baseline ??= new SkillBaseline;
        if (! $line['baseline']) {
            $this->baseline->changed[$id] = true;

            return;
        }
        if ($this->baseline->ids === []) {
            $this->baseline->at = $line['at'];
        }
        if (isset($this->category[$id])) {
            $this->baseline->categories[$this->category[$id]] = true;
        }
        $this->baseline->ids[$id] = true;
    }

    private function unlearn(): void
    {
        $baseline = $this->baseline;
        $this->baseline = null;
        if ($baseline === null) {
            return;
        }
        foreach ($baseline->headers as $header) {
            if (! $header['collapsed'] && $header['name'] !== '') {
                foreach ($header['categories'] as $category) {
                    $this->headerCategories[$header['name']][$category] = true;
                }
            }
        }
        if ($baseline->ids === []) {
            return;
        }
        $mayHide = fn (int $category): bool => array_any($baseline->headers, fn (array $header): bool => $header['collapsed'] && (! isset($this->headerCategories[$header['name']]) || isset($this->headerCategories[$header['name']][$category])));
        $seen = fn (int $category): bool => isset($baseline->categories[$category])
            || array_any($baseline->headers, fn (array $header): bool => ! $header['collapsed'] && in_array($category, $header['categories'], true))
            || ($baseline->headers !== [] && ! $mayHide($category));
        foreach ($this->groups() as $members) {
            if (array_any($members, fn (int $id): bool => isset($baseline->ids[$id]) || isset($baseline->changed[$id]))) {
                continue;
            }
            if (! array_any($members, fn (int $id): bool => isset($this->category[$id]) && $seen($this->category[$id]))) {
                continue;
            }
            foreach ($members as $id) {
                $this->gone[$id] ??= $baseline->at;
            }
        }
    }

    private function root(int $id): int
    {
        while (isset($this->linkedTo[$id])) {
            $id = $this->linkedTo[$id];
        }

        return $id;
    }

    private function link(int $id, string $name): void
    {
        $this->called[$id][$name] = true;
        $carrier = $this->carriers[$name] ??= $id;
        [$a, $b] = [$this->root($id), $this->root($carrier)];
        if ($a !== $b) {
            $this->linkedTo[$a] = $b;
        }
    }

    /** @return list<int> */
    private function group(int $id): array
    {
        $root = $this->root($id);
        $members = array_values(array_filter(array_keys($this->held), fn (int $held): bool => $this->root($held) === $root));
        sort($members);

        return $members;
    }

    /** @return list<list<int>> */
    private function groups(): array
    {
        $seen = [];
        $groups = [];
        foreach (array_keys($this->held) as $id) {
            $root = $this->root($id);
            if (! isset($seen[$root])) {
                $seen[$root] = true;
                $groups[] = $this->group($id);
            }
        }

        return $groups;
    }

    /** @param list<int> $members */
    private function shownName(array $members): string
    {
        $lowest = $members[0] ?? 0;
        if (isset($this->global[$lowest])) {
            return $this->global[$lowest];
        }
        $latest = null;
        foreach ($members as $id) {
            if (isset($this->ownName[$id]) && ($latest === null || $this->ownName[$id][0] > $latest[0])) {
                $latest = $this->ownName[$id];
            }
        }
        if ($latest !== null) {
            return $latest[1];
        }
        $called = [];
        foreach ($members as $id) {
            $called = [...$called, ...array_keys($this->called[$id] ?? [])];
        }
        sort($called, SORT_STRING);

        return $called[0] ?? (string) $lowest;
    }
}
