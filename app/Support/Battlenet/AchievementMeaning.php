<?php

namespace App\Support\Battlenet;

use App\Support\PlayerClass;

/**
 * One achievement of Blizzard's static data, read once at the boundary: what it is called, its category, and what it
 * is about. The meaning comes from the data's own fields, never from a name written in code: a category named for a
 * class holds that class's level achievements, one named for a profession that profession's skill achievements, and
 * an achievement of one character that says "Explore ..." is a zone. A level or skill needs its number in the description
 * ("level 25", "225 skill"), never a criteria amount, which can count anything.
 */
final readonly class AchievementMeaning
{
    public function __construct(
        public int $id,
        public string $name,
        public int $categoryId,
        public string $category,
        public bool $accountWide,
        public AchievementKind $kind,
        public ?string $subject,
        public ?int $amount,
    ) {}

    /**
     * @param  array<mixed>  $body  the answer of `data/wow/achievement/{id}`
     * @param  array<string, int>  $professions  the profession ids by lowercase name (`bnet_catalog`)
     * @return self|null null when the body lacks an id, a name, a category or the account-wide flag
     */
    public static function from(array $body, array $professions): ?self
    {
        $id = Body::at($body, 'id');
        $name = Body::at($body, 'name');
        $categoryId = Body::at($body, 'category', 'id');
        $category = Body::at($body, 'category', 'name');
        $wide = Body::at($body, 'is_account_wide');
        if (! is_int($id) || ! is_string($name) || $name === '' || ! is_int($categoryId) || ! is_string($category) || $category === '' || ! is_bool($wide)) {
            return null;
        }
        $description = Body::at($body, 'description');
        $text = is_string($description) ? $description : '';
        [$kind, $subject, $threshold] = self::meaning($category, $wide, $text, self::stated($text), $professions);

        return new self($id, $name, $categoryId, $category, $wide, $kind, $subject, $threshold);
    }

    /**
     * @param  array<string, int>  $professions
     * @return array{AchievementKind, string|null, int|null}
     */
    private static function meaning(string $category, bool $wide, string $text, ?int $stated, array $professions): array
    {
        $name = strtolower($category);
        foreach (PlayerClass::cases() as $class) {
            if (strtolower($class->label()) === $name && $stated !== null) {
                return [AchievementKind::Level, $class->value, $stated];
            }
        }
        if (isset($professions[$name]) && $stated !== null) {
            return [AchievementKind::Skill, (string) $professions[$name], $stated];
        }
        if (! $wide && preg_match('/^Explore\s+(.+?)\.?$/i', $text, $zone) === 1) {
            return [AchievementKind::Zone, $zone[1], null];
        }

        return [AchievementKind::fromCategory($category), null, null];
    }

    private static function stated(string $text): ?int
    {
        if (preg_match('/\blevel\s+(\d+)\b|\b(\d+)\s+skill\b/i', $text, $found) === 1) {
            return (int) ($found[1] !== '' ? $found[1] : $found[2]);
        }

        return null;
    }
}
