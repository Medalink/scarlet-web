<?php

namespace App\Http\Requests\Web;

use App\Support\Fights\FightCursor;
use Illuminate\Foundation\Http\FormRequest;

/** GET /players/{name}: where in the player's fights the page starts, as the fight it follows or precedes; an address that is no place starts at the newest. */
class PlayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'before' => ['nullable', 'string', 'max:40'],
            'after' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function cursor(): ?FightCursor
    {
        $before = $this->validated('before');
        $after = $this->validated('after');

        return FightCursor::parse(is_string($before) ? $before : null, newer: false)
            ?? FightCursor::parse(is_string($after) ? $after : null, newer: true);
    }
}
