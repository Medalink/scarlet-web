<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

/** The query of a card address: the stamp the page named it at, which a malformed value never fails. */
class CardRequest extends FormRequest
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

    public function stamp(): ?string
    {
        $stamp = $this->query('v');

        return is_string($stamp) && preg_match('/^[0-9a-f]{1,40}$/', $stamp) === 1 ? $stamp : null;
    }
}
