<?php

namespace App\Actions\Battlenet;

use App\Models\BnetGuild;
use App\Support\Battlenet\DueRules;
use Illuminate\Support\Facades\DB;

class PickDueGuilds
{
    public function __construct(private readonly DueRules $rules) {}

    /**
     * The guilds whose roster read is due, the longest waiting first. A picked row is held for an hour, so the next pick
     * does not take it again while its job waits; its job sets the real time.
     *
     * @return list<int> guild ids
     */
    public function handle(int $limit): array
    {
        return DB::transaction(function () use ($limit): array {
            $ids = array_values(array_map(intval(...), BnetGuild::query()
                ->where('next_at', '<=', now())
                ->orderBy('next_at')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id')
                ->all()));
            if ($ids === []) {
                return [];
            }
            BnetGuild::query()->whereIn('id', $ids)->update(['next_at' => $this->rules->heldUntil()]);

            return $ids;
        });
    }
}
