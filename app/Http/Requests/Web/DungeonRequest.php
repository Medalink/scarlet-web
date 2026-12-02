<?php

namespace App\Http\Requests\Web;

/** The filters of a dungeon page, and its wing: a wing's name, or `all` for every wing. A wing too long to be one is no wing. */
class DungeonRequest extends RecordRequest
{
    public const string ALL_WINGS = 'all';

    private const int MAX_WING = 80;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'wing' => ['nullable', 'string']];
    }

    public function wingFilter(): ?string
    {
        $wing = $this->validated('wing');
        $wing = is_string($wing) ? trim($wing) : '';

        return $wing === '' || mb_strlen($wing) > self::MAX_WING ? null : $wing;
    }
}
