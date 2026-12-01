<?php

namespace App\Http\Requests\Web;

use App\Support\Atlas\AtlasCursor;
use App\Support\Atlas\AtlasView;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The table and the page of `/atlas`, as query parameters. */
class AtlasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::enum(AtlasView::class)],
            'cursor' => ['nullable', 'string', 'max:40', 'regex:'.AtlasCursor::PATTERN],
        ];
    }

    public function view(): AtlasView
    {
        $view = $this->validated('view');

        return is_string($view) ? AtlasView::from($view) : AtlasView::Items;
    }

    public function cursor(): ?AtlasCursor
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) ? AtlasCursor::parse($cursor) : null;
    }
}
