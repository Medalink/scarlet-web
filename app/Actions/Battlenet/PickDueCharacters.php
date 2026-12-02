<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\Subject;
use Illuminate\Support\Facades\DB;

class PickDueCharacters
{
    public function __construct(private readonly DueRules $rules) {}

    /**
     * The characters whose read is due, Uploaders first and the longest waiting first. A picked row is held for an
     * hour, so the next pick does not take it again while its job waits; its job sets the real time.
     *
     * @return array<int, Subject> the tier of each picked id
     */
    public function handle(int $limit): array
    {
        return DB::transaction(function () use ($limit): array {
            $rows = BnetCharacter::query()
                ->where('next_at', '<=', now())
                ->orderByDesc('tier')
                ->orderBy('next_at')
                ->limit($limit)
                ->lock('for update skip locked')
                ->get(['id', 'tier']);
            if ($rows->isEmpty()) {
                return [];
            }
            BnetCharacter::query()->whereIn('id', $rows->modelKeys())->update(['next_at' => $this->rules->heldUntil()]);

            return $rows->mapWithKeys(fn (BnetCharacter $row): array => [$row->id => $row->tier])->all();
        });
    }
}
