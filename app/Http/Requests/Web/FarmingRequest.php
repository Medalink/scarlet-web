<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\ReadsFarmingFilter;

/** The ruleset, server, level, faction, kind, order and page of `/market/farming`, as query parameters. */
class FarmingRequest extends ScopeRequest
{
    use ReadsFarmingFilter;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->farmingRules()];
    }
}
