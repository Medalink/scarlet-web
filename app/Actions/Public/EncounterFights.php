<?php

namespace App\Actions\Public;

use App\Support\Fights\FightListing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EncounterFights
{
    public const int LIMIT = 20;

    public function __construct(private readonly FightListing $listing) {}

    /**
     * The combat log fights of one boss encounter, newest first, each with its top damage player. `encounter_ids` is a
     * comma list, so the id must be one of its elements: 12 is not in `120`.
     *
     * @return list<array{id: int, kind: string, name: string|null, success: bool|null, seconds: float|null, instance: int|null, at: Carbon, players: int, top: array{name: string, damage: int}|null}>
     */
    public function handle(int $encounterId): array
    {
        return $this->listing->rows(
            DB::table('fights as f')->whereRaw("? = any(string_to_array(f.encounter_ids, ','))", [(string) $encounterId])->orderByDesc('f.first_start_at')->orderByDesc('f.id'),
            self::LIMIT,
        );
    }
}
