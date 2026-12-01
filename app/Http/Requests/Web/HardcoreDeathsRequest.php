<?php

namespace App\Http\Requests\Web;

use App\Actions\Public\HardcoreLifeTable;
use App\Support\PlayerClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The query of /hardcore-deaths: the class the chart and the odds are narrowed to, and the level the odds start from. */
class HardcoreDeathsRequest extends FormRequest
{
    protected $redirect = '/hardcore-deaths';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class' => ['nullable', Rule::in(array_map(fn (PlayerClass $class): string => $class->slug(), PlayerClass::cases()))],
            'level' => ['nullable', 'integer', 'between:1,'.HardcoreLifeTable::LAST],
        ];
    }

    public function playerClass(): ?PlayerClass
    {
        $slug = $this->validated('class');

        return is_string($slug) ? PlayerClass::tryFrom(strtoupper($slug)) : null;
    }

    public function level(): ?int
    {
        $level = $this->validated('level');

        return $level === null ? null : (int) $level;
    }
}
