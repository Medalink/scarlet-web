<?php

namespace App\Support\Battlenet;

/**
 * An install's armory answer as `ShowInstallArmory` gives it: the revision that is its ETag, and the JSON body, null when
 * the install already holds that revision. It owns the answer's version and the cache and lock keys it is kept under.
 */
final readonly class ArmoryAnswer
{
    /** The `v` of the body; a change of shape raises it, and it is part of the revision. */
    public const int VERSION = 1;

    public function __construct(public string $revision, public ?string $body) {}

    public static function key(string $installId): string
    {
        return "armory-answer.{$installId}";
    }

    public static function lock(string $installId): string
    {
        return "armory-answer-build.{$installId}";
    }
}
