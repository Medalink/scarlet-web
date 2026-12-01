<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ReadsFarmingFilter;

/** The query parameters of `/api/v1/public/market/farming`. */
class FarmingRequest extends PublicRequest
{
    use ReadsFarmingFilter;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...array_intersect_key(parent::rules(), array_flip(['ruleset', 'server'])), ...$this->farmingRules()];
    }
}
