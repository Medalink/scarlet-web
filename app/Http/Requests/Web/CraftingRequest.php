<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\ReadsCraftingFilter;

/** The order, page and `?scope=mine` of `/market/crafting`, as query parameters. */
class CraftingRequest extends ScopeRequest
{
    use ReadsCraftingFilter;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->craftingRules();
    }
}
