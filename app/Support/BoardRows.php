<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** A row of a board query as the pages and the API print it. */
class BoardRows
{
    public function __construct(private readonly BoardQuery $boards) {}

    /**
     * @param  array<int, array{slug: string, label: string, hardcore: bool}>  $rulesets  the listed rulesets, keyed by id
     * @return array<string, mixed>
     */
    public function present(\stdClass $row, int $rank, array $rulesets, ?int $viewerAccountId): array
    {
        $ruleset = $rulesets[$row->ruleset_id] ?? null;

        return [
            'rank' => $rank,
            'name' => $row->name,
            'race' => $row->race,
            'class' => $row->class,
            'value' => $this->boards->value($row->value),
            'ruleset' => $ruleset['slug'] ?? null,
            'ruleset_label' => $ruleset['label'] ?? null,
            'hardcore' => (bool) ($ruleset['hardcore'] ?? false),
            'deaths' => (int) $row->deaths,
            'since' => $row->whole_life ? null : Carbon::parse((string) $row->first_seen_at)->utc()->toIso8601ZuluString(),
            'at' => $row->at === null ? null : Carbon::parse((string) $row->at)->utc()->toIso8601ZuluString(),
            'mine' => $viewerAccountId !== null && (int) $row->account_id === $viewerAccountId,
        ];
    }
}
