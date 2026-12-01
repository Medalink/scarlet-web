<?php

namespace App\Http\Requests\Concerns;

use App\Support\Cursor;
use App\Support\FarmingFaction;
use App\Support\FarmingFilter;
use App\Support\FarmingKind;
use App\Support\FarmingLevel;
use App\Support\FarmingSort;
use App\Support\PageScope;
use Illuminate\Validation\Rule;

/** The level, faction, kind, order and page of the farming board, as query parameters. */
trait ReadsFarmingFilter
{
    /** @return array<string, mixed> */
    protected function farmingRules(): array
    {
        return [
            'level' => ['nullable', Rule::enum(FarmingLevel::class)],
            'faction' => ['nullable', Rule::enum(FarmingFaction::class)],
            'kind' => ['nullable', Rule::enum(FarmingKind::class)],
            'sort' => ['nullable', Rule::enum(FarmingSort::class)],
            'cursor' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.Cursor::MAX_LIMIT],
        ];
    }

    public function farming(PageScope $scope): FarmingFilter
    {
        $level = $this->validated('level');
        $faction = $this->validated('faction');
        $kind = $this->validated('kind');
        $sort = $this->validated('sort');

        return new FarmingFilter(
            $scope,
            is_string($level) ? FarmingLevel::from($level) : null,
            is_string($faction) ? FarmingFaction::from($faction) : null,
            is_string($kind) ? FarmingKind::from($kind) : null,
            is_string($sort) ? FarmingSort::from($sort) : FarmingSort::Rate,
        );
    }

    public function offset(): int
    {
        $cursor = $this->validated('cursor');

        return Cursor::offset(is_string($cursor) ? $cursor : null);
    }

    public function limit(): int
    {
        $limit = $this->validated('limit');

        return is_numeric($limit) ? (int) $limit : Cursor::DEFAULT_LIMIT;
    }
}
