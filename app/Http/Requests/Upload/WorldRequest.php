<?php

namespace App\Http\Requests\Upload;

use Closure;

/** GET /api/v1/installs/me/world: `levels` is a comma list of 1 to 7 different level brackets, each 0, 10 ... 60. */
class WorldRequest extends UploadRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'levels' => [
                'required', 'string', 'regex:/^(0|[1-6]0)(,(0|[1-6]0))*$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $listed = explode(',', (string) $value);
                    if (count($listed) !== count(array_unique($listed))) {
                        $fail('Each bracket once.');
                    }
                },
            ],
        ];
    }

    /**
     * The brackets asked for, lowest first.
     *
     * @return list<int>
     */
    public function brackets(): array
    {
        $brackets = array_map('intval', explode(',', (string) $this->validated('levels')));
        sort($brackets);

        return $brackets;
    }
}
