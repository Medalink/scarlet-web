<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\ReadsCraftingFilter;
use Illuminate\Foundation\Http\FormRequest;

/** The order and page of `/market/crafting`, as query parameters. */
class CraftingRequest extends FormRequest
{
    use ReadsCraftingFilter;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->craftingRules();
    }
}
