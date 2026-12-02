<?php

namespace App\Support;

/** What the farming board is asked for: the rulesets, the level bracket, the faction and the kind of source, in an order. */
final readonly class FarmingFilter
{
    /** The `reading()` of the board with no ruleset, level or faction asked. */
    public const string EVERYONE = 'all||';

    public function __construct(
        public PageScope $scope,
        public ?FarmingLevel $level = null,
        public ?FarmingFaction $faction = null,
        public ?FarmingKind $kind = null,
        public FarmingSort $sort = FarmingSort::Rate,
    ) {}

    /** The filter that makes a `reading()`, whatever the kind and the order. */
    public static function fromReading(string $reading): self
    {
        [$rulesets, $level, $faction] = [...explode('|', $reading), '', ''];
        $ids = $rulesets === 'all' ? null : array_values(array_map('intval', array_filter(explode(',', $rulesets), fn (string $id): bool => $id !== '')));

        return new self(new PageScope(null, Server::All, $ids), FarmingLevel::tryFrom($level), FarmingFaction::tryFrom($faction));
    }

    /**
     * The ruleset ids the windows are read from; null for every ruleset.
     *
     * @return list<int>|null
     */
    public function rulesets(): ?array
    {
        $ids = $this->scope->ids;

        return $ids === null ? null : array_map('intval', (array) $ids);
    }

    /** What decides the windows that are read: the rulesets, the level and the faction, never the kind or the order. */
    public function reading(): string
    {
        return implode('|', [
            implode(',', $this->rulesets() ?? ['all']),
            $this->level->value ?? '',
            $this->faction->value ?? '',
        ]);
    }

    /**
     * The query of the page as it is, without what is on its default.
     *
     * @return array<string, string>
     */
    public function params(): array
    {
        $described = $this->scope->describe();

        return array_filter([
            'ruleset' => $described['ruleset'],
            'server' => $described['ruleset'] === null && $this->scope->server !== Server::All ? $this->scope->server->value : null,
            'level' => $this->level?->value,
            'faction' => $this->faction?->value,
            'kind' => $this->kind?->value,
            'sort' => $this->sort === FarmingSort::Rate ? null : $this->sort->value,
        ], fn (?string $value): bool => $value !== null);
    }
}
