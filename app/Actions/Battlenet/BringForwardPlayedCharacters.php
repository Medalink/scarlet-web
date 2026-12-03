<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\Subject;
use Illuminate\Support\Facades\DB;

class BringForwardPlayedCharacters
{
    private const string PLAYED_READ_AT = <<<'SQL'
        greatest(
            seen_at + cast(? as integer) * interval '1 minute',
            checked_at + cast(case when tier = ? then ? else ? end as integer) * interval '1 hour'
        )
    SQL;

    public function __construct(private readonly DueRules $rules) {}

    /**
     * A character seen after its last read has played since, so its next read moves up to `max(seen_at + settle,
     * checked_at + debounce)`: the settle gives Blizzard's profile time to reflect the logout, the debounce (6 hours for an
     * Uploader, 24 for a Logged name) keeps a character that plays all day to a few reads. A read is never moved later.
     * Only a row whose last outcome was a good read is moved: a good read sets `next_at` to `checked_at` plus
     * `fallback_days`, and a refused, missing or slowed down read sets a shorter hold, which is kept.
     *
     * Raw SQL, one statement with bindings for each range of `bring_forward_chunk` ids: the new time is arithmetic on
     * three columns of each row, and the rows are too many to load or to move in one statement. A statement tests the
     * row as it is when it takes the row's lock, so a job that finishes meanwhile and sets its own `next_at` is not overwritten.
     *
     * @return int the rows moved up
     */
    public function handle(): int
    {
        $chunk = max(1, (int) config('scarlet.battlenet.bring_forward_chunk'));
        $last = (int) BnetCharacter::query()->max('id');
        $moved = 0;
        for ($from = 0; $from < $last; $from += $chunk) {
            $moved += DB::affectingStatement(
                'update bnet_characters set next_at = '.self::PLAYED_READ_AT.', updated_at = now()
                    where id > ? and id <= ? and seen_at > checked_at
                        and next_at >= checked_at + cast(? as integer) * interval \'1 day\'
                        and next_at > '.self::PLAYED_READ_AT,
                [
                    ...$this->readAtBindings(),
                    $from,
                    $from + $chunk,
                    (int) config('scarlet.battlenet.fallback_days'),
                    ...$this->readAtBindings(),
                ],
            );
        }

        return $moved;
    }

    /** @return list<int> */
    private function readAtBindings(): array
    {
        return [
            (int) config('scarlet.battlenet.settle_minutes'),
            Subject::Uploader->value,
            $this->rules->debounceHours(Subject::Uploader),
            $this->rules->debounceHours(Subject::Logged),
        ];
    }
}
