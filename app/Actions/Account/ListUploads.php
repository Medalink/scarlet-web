<?php

namespace App\Actions\Account;

use App\Models\Account;
use App\Support\UploadCursor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ListUploads
{
    private const string MINUTE = "date_trunc('minute', parts.created_at)";

    /**
     * The uploads of the account's characters, newest first. One upload is the parts of one character stored in
     * the same minute. `$since` keeps the newest only; null reads the whole history. A page starts after (or, for a
     * newer cursor, before) the `(minute, character)` of `$cursor`, so every page costs the same and an upload
     * is never listed twice or skipped when another is stored meanwhile. Reads one more than a page so the caller
     * knows whether another page exists, and counts nothing else. `body` is never read.
     *
     * @return array{uploads: list<array{at: Carbon, character: string, parts: int, sessions: int, bytes: int}>, older: UploadCursor|null, newer: UploadCursor|null}
     */
    public function handle(Account $account, ?Carbon $since = null, ?UploadCursor $cursor = null, ?int $perPage = null): array
    {
        $perPage ??= (int) config('scarlet.history_page');
        $towardsNewer = $cursor?->newer === true;

        $query = DB::table('parts')
            ->join('characters', 'characters.id', '=', 'parts.character_id')
            ->where('characters.account_id', $account->id)
            ->when($since !== null, fn ($query) => $query->where('parts.created_at', '>=', $since))
            ->groupBy('characters.id', 'characters.name')
            ->groupByRaw(self::MINUTE)
            ->selectRaw('characters.id, characters.name, '.self::MINUTE.' as minute, count(*) as parts, count(distinct parts.session_start) as sessions, sum(parts.raw_bytes) as bytes')
            ->limit($perPage + 1);
        if ($towardsNewer) {
            $query->orderByRaw(self::MINUTE.' asc')->orderBy('characters.id');
        }
        if (! $towardsNewer) {
            $query->orderByRaw(self::MINUTE.' desc')->orderByDesc('characters.id');
        }
        if ($cursor !== null && $towardsNewer) {
            $query->where('parts.created_at', '>=', $cursor->minute)
                ->whereRaw('('.self::MINUTE.', characters.id) > (?::timestamptz, ?::bigint)', [$cursor->minute, $cursor->character]);
        }
        if ($cursor !== null && ! $towardsNewer) {
            $query->where('parts.created_at', '<', $cursor->minute->copy()->addMinute())
                ->whereRaw('('.self::MINUTE.', characters.id) < (?::timestamptz, ?::bigint)', [$cursor->minute, $cursor->character]);
        }
        $rows = $query->get();

        $more = $rows->count() > $perPage;
        $page = $rows->take($perPage);
        if ($towardsNewer) {
            $page = $page->reverse()->values();
        }
        $first = $page->first();
        $last = $page->last();
        $hasOlder = $towardsNewer ? $last !== null : $more;
        $hasNewer = $towardsNewer ? $more : ($cursor !== null && $first !== null);

        return [
            'uploads' => array_values($page->map(fn (object $row): array => [
                'at' => Carbon::parse($row->minute)->utc(),
                'character' => $row->name,
                'parts' => (int) $row->parts,
                'sessions' => (int) $row->sessions,
                'bytes' => (int) $row->bytes,
            ])->all()),
            'older' => $hasOlder && $last !== null ? new UploadCursor(Carbon::parse($last->minute)->utc(), (int) $last->id) : null,
            'newer' => $hasNewer && $first !== null ? new UploadCursor(Carbon::parse($first->minute)->utc(), (int) $first->id, newer: true) : null,
        ];
    }
}
