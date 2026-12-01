<?php

namespace App\Http\Requests\Web;

use App\Models\Account;
use App\Models\Character;
use Illuminate\Foundation\Http\FormRequest;

/** GET /account/together: one of the account's own characters (`a`) and the name of the player it shared sessions with (`b`). */
class TogetherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Account;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'a' => ['required', 'string', 'max:64'],
            'b' => ['required', 'string', 'max:64'],
        ];
    }

    /** The character the query names, one of the account's own; any other name is a 404. */
    public function own(Account $account): Character
    {
        return $account->characters()->where('name_key', Character::keyFor((string) $this->validated('a')))->firstOrFail();
    }

    public function player(): string
    {
        return trim((string) $this->validated('b'));
    }
}
