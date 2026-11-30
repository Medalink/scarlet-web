<?php

namespace App\Http\Requests\Web;

use App\Models\Account;
use App\Models\Character;
use Illuminate\Foundation\Http\FormRequest;

/** GET /account/sessions: the one character of the account the list narrows to, and the start of the oldest run of the page before. */
class AccountSessionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Account;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'character' => ['nullable', 'string', 'max:64'],
            'before' => ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
        ];
    }

    /** The character the query names, one of the account's own; any other name is a 404. */
    public function character(Account $account): ?Character
    {
        $name = $this->validated('character');
        if (! is_string($name) || $name === '') {
            return null;
        }

        return $account->characters()->where('name', $name)->firstOrFail();
    }

    public function before(): ?int
    {
        $before = $this->validated('before');

        return is_numeric($before) ? (int) $before : null;
    }
}
