<?php

namespace App\Http\Requests\Concerns;

use App\Actions\Market\CraftingMatrix;
use App\Support\CraftingSort;
use App\Support\Cursor;
use Illuminate\Validation\Rule;

/** The order and page of the crafting matrix, as query parameters. */
trait ReadsCraftingFilter
{
    /** @return array<string, mixed> */
    protected function craftingRules(): array
    {
        return [
            'sort' => ['nullable', Rule::enum(CraftingSort::class)],
            'cursor' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.Cursor::MAX_LIMIT],
        ];
    }

    public function craftingSort(): CraftingSort
    {
        $sort = $this->validated('sort');

        return is_string($sort) ? CraftingSort::from($sort) : CraftingSort::Profit;
    }

    public function offset(): int
    {
        $cursor = $this->validated('cursor');

        return Cursor::offset(is_string($cursor) ? $cursor : null);
    }

    public function limit(): int
    {
        $limit = $this->validated('limit');

        return is_numeric($limit) ? (int) $limit : CraftingMatrix::DEFAULT_LIMIT;
    }
}
