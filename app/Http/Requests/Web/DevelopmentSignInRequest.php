<?php

namespace App\Http\Requests\Web;

use App\Actions\Auth\SignIn;
use App\Models\IdentityProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /auth/development: allowed only in a local environment with the development sign-in switched on. */
class DevelopmentSignInRequest extends FormRequest
{
    /** The `as` values that ask for a development Battle.net identity, and the subject each one signs in as. */
    private const array BATTLENET = [
        IdentityProvider::Battlenet->value => SignIn::DEVELOPMENT_BATTLENET_SUBJECT,
        IdentityProvider::Battlenet->value.'-2' => SignIn::DEVELOPMENT_BATTLENET_SUBJECT_SECOND,
    ];

    public function authorize(): bool
    {
        return IdentityProvider::developmentAllowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['as' => ['nullable', Rule::in(array_keys(self::BATTLENET))]];
    }

    /** The development Battle.net subject the sign-in asks for (`as=battlenet` or `as=battlenet-2`), or null for the development identity. */
    public function battlenetSubject(): ?string
    {
        $as = $this->validated('as');

        return is_string($as) ? self::BATTLENET[$as] : null;
    }
}
