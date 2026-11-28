<?php

namespace App\Http\Requests\Web;

use App\Support\UploadCursor;
use Illuminate\Foundation\Http\FormRequest;

/** GET /account/storage/history: where in the upload history the page starts, as the upload it follows or precedes. */
class UploadHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'before' => ['nullable', 'string', 'regex:'.UploadCursor::PATTERN],
            'after' => ['nullable', 'string', 'regex:'.UploadCursor::PATTERN],
        ];
    }

    public function cursor(): ?UploadCursor
    {
        $before = $this->validated('before');
        $after = $this->validated('after');

        return UploadCursor::parse(is_string($before) ? $before : null, newer: false)
            ?? UploadCursor::parse(is_string($after) ? $after : null, newer: true);
    }
}
