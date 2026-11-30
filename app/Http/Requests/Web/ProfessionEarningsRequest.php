<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Web\Concerns\ReadsEarningsChoices;
use App\Support\EarningsQuery;
use App\Support\EarningsSort;
use App\Support\Profession;
use App\Support\SortDirection;

/**
 * The query of `/professions?scope=mine`. Every field is lenient: a value the page does not know falls back to its default,
 * so a stale link still opens.
 */
class ProfessionEarningsRequest extends ScopeRequest
{
    use ReadsEarningsChoices;

    private const int MAX_SEARCH = 60;

    private const int LARGEST_ITEM = 2147483647;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tab' => ['nullable', 'string', 'max:32'],
            'character' => ['nullable', 'string'],
            'days' => ['nullable', 'string', 'max:8'],
            'sort' => ['nullable', 'string', 'max:16'],
            'page' => ['nullable', 'string', 'max:8'],
            'q' => ['nullable', 'string', 'max:200'],
            'by' => ['nullable', 'string', 'max:16'],
            'dir' => ['nullable', 'string', 'max:8'],
            'p' => ['nullable', 'string', 'max:8'],
            'item' => ['nullable', 'string', 'max:12'],
            'prices' => ['nullable', 'string', 'max:8'],
        ];
    }

    public function earnings(): EarningsQuery
    {
        $tab = $this->text('tab');

        return new EarningsQuery(
            tab: $tab !== EarningsQuery::ALL && Profession::fromSlug($tab) !== null ? $tab : EarningsQuery::ALL,
            character: $this->characterName(),
            period: $this->period(),
            placeSort: $this->placeSort(),
            page: $this->number('page'),
            search: mb_substr(trim($this->text('q')), 0, self::MAX_SEARCH),
            by: EarningsSort::tryFrom($this->text('by')),
            dir: SortDirection::tryFrom($this->text('dir')) ?? SortDirection::Desc,
            itemPage: $this->number('p'),
            item: $this->item(),
            prices: $this->priceBasis(),
        );
    }

    private function item(): ?int
    {
        $item = $this->text('item');

        return ctype_digit($item) && (int) $item > 0 && (int) $item <= self::LARGEST_ITEM ? (int) $item : null;
    }
}
