<?php

namespace App\Support\Battlenet;

/** A namespace of the WoW Forever API: the `Battlenet-Namespace` header is `{value}-forever-{region}`. */
enum Space: string
{
    case Static = 'static';
    case Dynamic = 'dynamic';
    case Profile = 'profile';

    public function header(string $region): string
    {
        return $this->value.'-forever-'.$region;
    }
}
