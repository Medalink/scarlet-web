<?php

namespace App\Http\Requests\Upload;

use Closure;

/** GET /api/v1/installs/me/item-values: `ids` is a comma list of 1 to 500 positive item ids. */
class ItemValuesRequest extends UploadRequest
{
    public const int MOST = 500;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => [
                'required', 'string', 'regex:/^[1-9][0-9]{0,8}(,[1-9][0-9]{0,8})*$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (substr_count((string) $value, ',') >= static::MOST) {
                        $fail('At most '.static::MOST.' ids.');
                    }
                },
            ],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map('intval', explode(',', (string) $this->validated('ids')));
    }
}
