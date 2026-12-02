<?php

namespace App\Http\Requests\Web;

use App\Models\IdentityProvider;
use Illuminate\Foundation\Http\FormRequest;

/** POST /auth/development/claim: the characters a development Battle.net identity claims, as `{id, name}` pairs. */
class DevelopmentClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return IdentityProvider::developmentAllowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'characters' => ['present', 'array'],
            'characters.*.id' => ['required', 'integer', 'min:0'],
            'characters.*.name' => ['required', 'string', 'max:64'],
        ];
    }

    /** @return list<array{battlenet_id: int, name: string, wow_account_id: int, profile: array<string, mixed>}> the pairs in the shape the claim Action takes */
    public function listed(): array
    {
        $out = [];
        foreach ($this->validated('characters') as $character) {
            $out[] = ['battlenet_id' => (int) $character['id'], 'name' => (string) $character['name'], 'wow_account_id' => 0, 'profile' => ['id' => (int) $character['id'], 'name' => (string) $character['name']]];
        }

        return $out;
    }
}
