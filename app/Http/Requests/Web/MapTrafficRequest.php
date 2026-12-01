<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

/** The ruleset of the world map's timelapse, as the query parameter the map page carries. */
class MapTrafficRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['ruleset' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/']];
    }

    public function rulesetSlug(): ?string
    {
        $slug = $this->validated('ruleset');

        return is_string($slug) ? $slug : null;
    }
}
