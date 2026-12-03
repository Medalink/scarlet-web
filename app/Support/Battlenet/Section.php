<?php

namespace App\Support\Battlenet;

/**
 * One part of a character's profile the site stores, under `bnet_character_sections`; every tier keeps all of them. The
 * registry says where the API serves it and how its body is parsed down to what is stored.
 */
enum Section: int
{
    case Equipment = 1;
    case Media = 2;
    case Achievements = 3;
    case AchievementStatistics = 4;
    case Statistics = 5;
    case Professions = 6;
    case Specializations = 7;
    case Reputations = 8;
    case Titles = 9;
    case PvpSummary = 10;
    case Quests = 11;
    case Mounts = 12;
    case Pets = 13;
    case Toys = 14;

    /** The path after `profile/wow/character/{name}/`. */
    public function path(): string
    {
        return match ($this) {
            self::Equipment => 'equipment',
            self::Media => 'character-media',
            self::Achievements => 'achievements',
            self::AchievementStatistics => 'achievements/statistics',
            self::Statistics => 'statistics',
            self::Professions => 'professions',
            self::Specializations => 'specializations',
            self::Reputations => 'reputations',
            self::Titles => 'titles',
            self::PvpSummary => 'pvp-summary',
            self::Quests => 'quests/completed',
            self::Mounts => 'collections/mounts',
            self::Pets => 'collections/pets',
            self::Toys => 'collections/toys',
        };
    }

    /** Sections that change with play are read at each new login; the rest at most once a week. */
    public function cadence(): Cadence
    {
        return match ($this) {
            self::Equipment, self::AchievementStatistics, self::Reputations, self::Professions, self::Specializations, self::Statistics => Cadence::Login,
            self::Media, self::Achievements, self::Quests, self::Mounts, self::Pets, self::Toys, self::Titles, self::PvpSummary => Cadence::Weekly,
        };
    }

    /** @return list<self> */
    public static function withCadence(Cadence $cadence): array
    {
        return array_values(array_filter(self::cases(), fn (self $section): bool => $section->cadence() === $cadence));
    }

    /**
     * The top-level keys every body of this section has, empty or not; a body without them is not the shape this code reads.
     *
     * @return list<string>
     */
    public function required(): array
    {
        return match ($this) {
            self::Media => ['assets'],
            self::Achievements => ['total_points', 'achievements'],
            self::AchievementStatistics => ['categories'],
            self::Statistics => ['health', 'power'],
            self::PvpSummary => ['honorable_kills'],
            self::Mounts, self::Pets, self::Toys => ['_links'],
            default => ['character'],
        };
    }

    /**
     * What is stored of a body, or null when the body does not have the shape this code reads: nothing is kept then.
     *
     * @param  array<string, mixed>  $body
     */
    public function trim(array $body): ?Trimmed
    {
        foreach ($this->required() as $key) {
            if (! array_key_exists($key, $body)) {
                return null;
            }
        }

        return match ($this) {
            self::Equipment => SectionTrim::equipment($body),
            self::Media => SectionTrim::media($body),
            self::Achievements => SectionTrim::achievements($body),
            self::AchievementStatistics => SectionTrim::achievementStatistics($body),
            self::Statistics => SectionTrim::statistics($body),
            self::Professions => SectionTrim::professions($body),
            self::Specializations => SectionTrim::specializations($body),
            self::Reputations => SectionTrim::reputations($body),
            self::Titles => SectionTrim::titles($body),
            self::PvpSummary => SectionTrim::pvpSummary($body),
            self::Quests => SectionTrim::quests($body),
            self::Mounts => SectionTrim::mounts($body),
            self::Pets => SectionTrim::pets($body),
            self::Toys => SectionTrim::toys($body),
        };
    }
}
