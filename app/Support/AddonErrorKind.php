<?php

namespace App\Support;

/** The kind of an `ER` line (Scarlet's FORMAT.md): the value is the decoder's `kind` and the `addon_errors.kind` column. */
enum AddonErrorKind: string
{
    case LuaError = 'e';
    case BlockedCall = 'b';
    case ForbiddenCall = 'f';

    public function label(): string
    {
        return match ($this) {
            self::LuaError => 'Lua error',
            self::BlockedCall => 'Blocked call',
            self::ForbiddenCall => 'Forbidden call',
        };
    }
}
