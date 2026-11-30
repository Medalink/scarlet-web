<?php

namespace App\Http\Requests\Upload;

/** GET /api/v1/installs/me/item-values/days: `ids` is a comma list of 1 to 200 positive item ids and `from` a UTC date. */
class ItemValueRangeRequest extends ItemValuesRequest
{
    public const int MOST = 200;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'from' => ['required', 'string', 'date_format:Y-m-d']];
    }

    public function from(): string
    {
        return (string) $this->validated('from');
    }
}
