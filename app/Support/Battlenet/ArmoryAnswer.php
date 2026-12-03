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

    private const string ANONYMOUS = 'public';

    public function __construct(public string $revision, public ?string $body) {}

    public static function key(string $installId): string
    {
        return "armory-answer.{$installId}";
    }

    /** Where the history of one name, as one viewer reads it, is kept under its fingerprint (`ArmoryHistoryPrint`). */
    public static function historyKey(?int $viewer, string $nameKey): string
    {
        return 'armory-history.'.($viewer ?? self::ANONYMOUS).".{$nameKey}";
    }

    public static function lock(string $installId): string
    {
        return "armory-answer-build.{$installId}";
    }
}
