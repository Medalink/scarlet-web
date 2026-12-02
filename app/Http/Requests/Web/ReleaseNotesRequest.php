<?php

namespace App\Http\Requests\Web;

use App\View\Pages\ReleaseNotesPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The channel, the release and the kind of change the release notes on /download show, as query parameters. */
class ReleaseNotesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'v' => ['nullable', 'string', 'max:32', 'regex:/^[0-9][0-9A-Za-z.+-]*$/'],
            'only' => ['nullable', 'string', 'in:new,improved,fixed'],
            'channel' => ['nullable', 'string', Rule::in([ReleaseNotesPage::CHANNEL_RELEASE, ReleaseNotesPage::CHANNEL_BETA])],
        ];
    }

    public function version(): ?string
    {
        $version = $this->validated('v');

        return is_string($version) ? $version : null;
    }

    public function channel(): ?string
    {
        $channel = $this->validated('channel');

        return is_string($channel) ? $channel : null;
    }

    public function kind(): ?string
    {
        $only = $this->validated('only');

        return is_string($only) ? $only : null;
    }
}
