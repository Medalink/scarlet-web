<?php

namespace App\Support\Battlenet;

use Illuminate\Support\Carbon;

/** When a character's profile is read again, by how the last read ended. */
final class DueRules
{
    /** A profile that was read, or found unchanged: an Uploader that logged in lately is read daily, the rest weekly. */
    public function afterRead(Subject $tier, ?Carbon $lastLogin): Carbon
    {
        $active = $tier === Subject::Uploader
            && $lastLogin !== null
            && $lastLogin->greaterThan(Carbon::now()->subDays((int) config('scarlet.battlenet.active_login_days')));

        return Carbon::now()->addDays((int) config($active ? 'scarlet.battlenet.active_days' : 'scarlet.battlenet.idle_days'));
    }

    /** A guild whose roster was read, or found unchanged: daily when an Uploader is a member, weekly otherwise. */
    public function afterGuildRead(bool $hasUploader): Carbon
    {
        return Carbon::now()->addDays((int) config($hasUploader ? 'scarlet.battlenet.active_days' : 'scarlet.battlenet.idle_days'));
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

        return Carbon::now()->addDays((int) config($weekly ? 'scarlet.battlenet.idle_days' : 'scarlet.battlenet.missing_days'));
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
