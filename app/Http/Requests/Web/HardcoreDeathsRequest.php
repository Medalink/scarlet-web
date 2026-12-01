<?php

namespace App\Http\Requests\Web;

use App\Support\PlayerClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The query of /hardcore-deaths: the class the chart is narrowed to. */
class HardcoreDeathsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class' => ['nullable', Rule::in(array_map(fn (PlayerClass $class): string => $class->slug(), PlayerClass::cases()))],
        ];
    }

    public function playerClass(): ?PlayerClass
    {
        $slug = $this->validated('class');

        return is_string($slug) ? PlayerClass::tryFrom(strtoupper($slug)) : null;
    }
}
