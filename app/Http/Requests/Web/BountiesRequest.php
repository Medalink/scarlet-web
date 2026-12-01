<?php

namespace App\Http\Requests\Web;

use App\Support\Bounty;
use App\Support\Cursor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The tab and the page of `/bounties`, as query parameters. */
class BountiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::enum(Bounty::class)],
            'cursor' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }

    public function view(): Bounty
    {
        $view = $this->validated('view');

        return is_string($view) ? Bounty::from($view) : Bounty::Creatures;
    }

    public function offset(): int
    {
        $cursor = $this->validated('cursor');

        return Cursor::offset(is_string($cursor) ? $cursor : null);
    }
}
