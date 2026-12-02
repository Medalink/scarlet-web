<?php

namespace App\Http\Requests\Web;

/** The filters of a dungeon page, and its wing: a wing's name, or `all` for every wing. */
class DungeonRequest extends RecordRequest
{
    public const string ALL_WINGS = 'all';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'wing' => ['nullable', 'string', 'max:80']];
    }

    public function wingFilter(): ?string
    {
        $wing = $this->validated('wing');
        $wing = is_string($wing) ? trim($wing) : '';

        return $wing === '' ? null : $wing;
    }
}
