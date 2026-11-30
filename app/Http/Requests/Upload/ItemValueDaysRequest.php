<?php

namespace App\Http\Requests\Upload;

/** GET /api/v1/installs/me/item-values/{item}/days: `item` is a positive item id. */
class ItemValueDaysRequest extends UploadRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['item' => ['required', 'string', 'regex:/^[1-9][0-9]{0,8}$/']];
    }

    public function item(): int
    {
        return (int) $this->validated('item');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['item' => (string) $this->route('item')]);
    }
}
