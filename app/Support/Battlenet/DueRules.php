<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Carbon;

/** When a character's profile is read again, by how the last read ended. */
final class DueRules
{
    /** A profile that was read, or found unchanged: the fallback only, since a newer sighting of the player brings the read forward (`BringForwardPlayedCharacters`). */
    public function afterRead(): Carbon
    {
        return Carbon::now()->addDays((int) config('scarlet.battlenet.fallback_days'));
    }

    /**
     * A 304 for a name played since its last read: Blizzard's profile has not yet shown the logout, so the read is
     * asked again after the debounce, once. A name not played since, or played longer ago than the debounce, takes the fallback.
     */
    public function afterNotModified(Subject $tier, ?Carbon $seenAt, ?Carbon $checkedAt): Carbon
    {
        $hours = $this->debounceHours($tier);
        $played = $seenAt !== null && $checkedAt !== null && $seenAt->greaterThan($checkedAt) && $seenAt->greaterThanOrEqualTo(Carbon::now()->subHours($hours));

        return $played ? Carbon::now()->addHours($hours) : $this->afterRead();
    }

    /** The hours a played name waits after its last read: an Uploader's short debounce, a Logged name's long one. */
    public function debounceHours(Subject $tier): int
    {
        return (int) config($tier === Subject::Uploader ? 'scarlet.battlenet.uploader_debounce_hours' : 'scarlet.battlenet.logged_debounce_hours');
    }

    /**
     * The requests one read sends: the profile and each login section (7), and all eight weekly sections too (15) when
     * the character's stored sections are not complete.
     */
    public function readCost(bool $allSections = false): int
    {
        return 1 + count(Section::withCadence(Cadence::Login)) + ($allSections ? count(Section::withCadence(Cadence::Weekly)) : 0);
    }

    /**
     * Whether a read of this character asks for every section: none was read for a login yet, or a section is missing
     * or a weekly one is over `weekly_section_days` old.
     *
     * @param  int  $currentSections  the stored login sections and the weekly sections not yet stale
     */
    public function readsAllSections(?Carbon $sectionsLoginAt, int $currentSections): bool
    {
        return $sectionsLoginAt === null || $currentSections < count(Section::cases());
    }

    /** A weekly section stored before this is read again by the next read that finds a new login. */
    public function weeklyCutoff(): Carbon
    {
        return Carbon::now()->subDays((int) config('scarlet.battlenet.weekly_section_days'));
    }

    /** A guild whose roster was read, or found unchanged: daily when an Uploader is a member, weekly otherwise. */
    public function afterGuildRead(bool $hasUploader): Carbon
    {
        return Carbon::now()->addDays((int) config($hasUploader ? 'scarlet.battlenet.guild_uploader_days' : 'scarlet.battlenet.guild_idle_days'));
    }

    /**
     * The API holds no profile: asked daily, weekly once it was missed often. A level known to be under the lowest the
     * API holds is not asked daily at all.
     *
     * @param  int  $misses  in a row, this one included
     */
    public function afterMissing(int $misses, ?int $level): Carbon
    {
        $below = $level !== null && $level < (int) config('scarlet.battlenet.min_level');
        $weekly = $below || $misses >= (int) config('scarlet.battlenet.missing_weekly_after');

        return Carbon::now()->addDays((int) config($weekly ? 'scarlet.battlenet.missing_weekly_days' : 'scarlet.battlenet.missing_days'));
    }

    /** Only an Uploader is kept for ever; any other row the API has not held for a long run of reads is deleted. */
    public function dropsAfterMissing(Subject $tier, int $misses): bool
    {
        return $tier !== Subject::Uploader && $misses >= (int) config('scarlet.battlenet.missing_delete_after');
    }

    /** Nothing was learned: the hour is the least, or the API's own wait when it asked for more. */
    public function afterTransient(?int $retryAfter): Carbon
    {
        return Carbon::now()->addSeconds(max((int) config('scarlet.battlenet.retry_minutes') * 60, $retryAfter ?? 0));
    }

    /** The API refused the request or answered what could not be read. */
    public function afterRefused(): Carbon
    {
        return Carbon::now()->addHours((int) config('scarlet.battlenet.refused_hours'));
    }

    /** A row already queued is not picked again before this: a job that never ran is picked once more. */
    public function heldUntil(): Carbon
    {
        return Carbon::now()->addMinutes((int) config('scarlet.battlenet.retry_minutes'));
    }
}
