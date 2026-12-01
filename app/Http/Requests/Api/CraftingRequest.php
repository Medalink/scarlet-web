<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ReadsCraftingFilter;

/** The query parameters of `/api/v1/public/market/crafting`. */
class CraftingRequest extends PublicRequest
{
    use ReadsCraftingFilter;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->craftingRules();
    }
}
