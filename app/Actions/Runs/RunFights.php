<?php

namespace App\Actions\Runs;

use App\Support\Fights\FightListing;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RunFights
{
    public const int LIMIT = 50;

    public function __construct(private readonly FightListing $listing) {}

    /**
     * The combat log fights of a run, oldest first: those one of the character's own uploads holds (`fight_sources`),
     * wherever the fight's figures came from, that began between the run's entry and its end.
     *
     * @return list<array{id: int, kind: string, name: string|null, success: bool|null, seconds: float|null, instance: int|null, at: Carbon, players: int, top: array{name: string, damage: int}|null}>
     */
    public function handle(int $characterId, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->listing->rows(
            DB::table('fights as f')
                ->whereIn('f.id', DB::table('fight_sources')->where('character_id', $characterId)->whereBetween('started_at', [$from, $to])->select('fight_id'))
                ->orderBy('f.first_start_at')->orderBy('f.id'),
            self::LIMIT,
        );
    }
}
