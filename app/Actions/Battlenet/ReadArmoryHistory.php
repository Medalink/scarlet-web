<?php

namespace App\Actions\Battlenet;

use App\Actions\Public\ReadCharacterHistory;
use App\Support\Battlenet\ArmoryAnswer;
use App\Support\History\HistoryDigest;
use Illuminate\Support\Facades\Cache;

/**
 * The `history` of each character of an install's armory answer: the unified lifetime figures and the latest milestones of
 * `ReadCharacterHistory` (docs/DESIGN.md, History), read for the install's account so its owner sees their own private
 * characters. Each name's history is kept under the fingerprint of what it is read from, so a build reads again only the
 * names whose sources moved. The fingerprints are taken before the facts are resolved, so a source that moves during a
 * build leaves an older fingerprint on the kept history and the next build reads it again.
 *
 * @phpstan-import-type Split from HistoryDigest
 *
 * @phpstan-type Shaped array{lifetime: list<Split>, milestones: list<array{at: string, from: string|null, label: string}>}
 */
class ReadArmoryHistory
{
    private const int KEPT_SECONDS = 86400;

    public function __construct(private readonly ReadCharacterHistory $history) {}

    /**
     * @param  array<string, string>  $names  display name by name key
     * @param  array<string, array<string, mixed>>  $facts  what `ResolveCharacters` gave for each name key
     * @param  array<string, string>  $prints  `ArmoryHistoryPrint::of` for the names, taken before `$facts` were resolved
     * @return array<string, Shaped> by name key; a name with no history is left out
     */
    public function handle(array $names, array $facts, ?int $viewer, array $prints): array
    {
        $out = [];
        foreach ($facts as $key => $resolved) {
            $shaped = $this->shaped($names[$key], $viewer, $key, $prints[$key] ?? '', $resolved);
            if ($shaped !== null) {
                $out[$key] = $shaped;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return Shaped|null
     */
    private function shaped(string $name, ?int $viewer, string $key, string $print, array $resolved): ?array
    {
        $kept = Cache::get(ArmoryAnswer::historyKey($viewer, $key));
        if (is_array($kept) && ($kept['print'] ?? null) === $print) {
            return $kept['history'] ?? null;
        }

        return $this->read($name, $viewer, $key, $print, $resolved);
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return Shaped|null
     */
    private function read(string $name, ?int $viewer, string $key, string $print, array $resolved): ?array
    {
        $read = $this->history->handle($name, $viewer, $resolved);
        $shaped = $read === null ? null : [
            'lifetime' => HistoryDigest::lifetime($read['lifetime']),
            'milestones' => array_map(fn (array $event): array => [
                'at' => $event['at']->utc()->toIso8601ZuluString(),
                'from' => $event['from']?->utc()->toIso8601ZuluString(),
                'label' => $event['label'],
            ], HistoryDigest::milestones($read['events'])),
        ];
        if ($shaped !== null && $shaped['lifetime'] === [] && $shaped['milestones'] === []) {
            $shaped = null;
        }
        Cache::put(ArmoryAnswer::historyKey($viewer, $key), ['print' => $print, 'history' => $shaped], self::KEPT_SECONDS);

        return $shaped;
    }
}
