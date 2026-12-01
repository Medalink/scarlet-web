<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

/** The query of a card address: the stamp the page named it at. */
class CardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['v' => ['nullable', 'string', 'regex:/^[0-9a-f]{1,40}$/']];
    }

    public function stamp(): ?string
    {
        $stamp = $this->validated('v');

        return is_string($stamp) ? $stamp : null;
    }
}
