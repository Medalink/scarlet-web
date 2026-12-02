<?php

namespace App\Support\Battlenet;

/** One image of a character that the media section names and the site keeps a copy of. The value is the media section's key. */
enum Render: string
{
    case Main = 'main-raw';
    case Avatar = 'avatar';

    /** The `bnet_characters` column that holds the stored file's name. */
    public function column(): string
    {
        return match ($this) {
            self::Main => 'main_file',
            self::Avatar => 'avatar_file',
        };
    }

    /** @return list<Subject> */
    public function tiers(): array
    {
        return match ($this) {
            self::Main => [Subject::Uploader],
            self::Avatar => [Subject::Logged, Subject::Uploader],
        };
    }

    /** @return list<self> */
    public static function forTier(Subject $tier): array
    {
        return array_values(array_filter(self::cases(), fn (self $render): bool => in_array($tier, $render->tiers(), true)));
    }

    /** The file name's pattern, which the route and the prune share. */
    public const string FILE = '[0-9a-f]{40}\.(?:png|jpg)';

    /** Where the file of this name lives on the `renders` disk. */
    public static function path(string $file): string
    {
        return substr($file, 0, 2).'/'.$file;
    }

    /** The extension of a content type the site keeps, or null. */
    public static function extension(?string $contentType): ?string
    {
        return match ($contentType) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => null,
        };
    }
}
