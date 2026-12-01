<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

/** The Death Replay page at /hardcore-deaths/{name}: the name is the path's, and anyone may read a public character's replay. */
class HardcoreReplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function name(): string
    {
        return (string) $this->route('name');
    }
}
