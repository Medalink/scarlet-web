<?php

namespace App\Actions\Runs;

use App\Actions\Public\ItemValues;
use App\Actions\Public\ResolveNames;
use App\Actions\Public\ResolvePlayerName;
use App\Models\Character;
use App\Support\LootVia;
use App\Support\NameKind;
use App\Support\PlayerNameShape;
use App\Support\RollOutcome;
use App\Support\SharedRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What the public players of a shared run received, and who won the rolls their uploads saw. */
class RunSharedLoot
{
    /** Loot rows and roll rows listed. */
    public const int SHOWN = 20;

    public function __construct(
        private readonly ResolveNames $names,
        private readonly ItemValues $values,
        private readonly ResolvePlayerName $players,
    ) {}

    /**
     * Loot is what a member's own receipts (`O` lines) inside its run were, for a public member that shows its economy, with an item's
     * market value where one exists, best first. Rolls are the won rolls of public members' uploads, each once. A member that is not
     * public gives neither; a winner is named as the game gave it, or as {@see ResolvePlayerName} names a pseudonym, and `a player` when none explains it or the winner is a private character of the site.
     *
     * @param  list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable, public: bool, economy: bool}>  $members
     * @return array{loot: list<array{member: string, href: string, item_id: int, name: string, quantity: int, copper: int|null}>, moreLoot: int, rolls: list<array{item_id: int, name: string, winner: string, type: string|null, roll: int|null}>, credit: bool}
     */
    public function handle(array $members): array
    {
        $public = array_values(array_filter($members, fn (array $member): bool => $member['public']));
        $loot = $this->loot(array_values(array_filter($public, fn (array $member): bool => $member['economy'])));
        $rolls = $this->rolls($public);
        $names = $this->names->handle(NameKind::Item, [...array_column($loot, 'item_id'), ...array_column($rolls, 'item_id')]);
        $worth = $this->values->handle(array_column($loot, 'item_id'))['values'];
        $priced = array_map(fn (array $row): array => [...$row, 'name' => $names[$row['item_id']] ?? 'Item '.$row['item_id'], 'copper' => isset($worth[$row['item_id']]) ? $worth[$row['item_id']]['copper'] * $row['quantity'] : null], $loot);
        usort($priced, fn (array $a, array $b): int => [$b['copper'] ?? -1, $a['name'], $a['member']] <=> [$a['copper'] ?? -1, $b['name'], $b['member']]);

        return [
            'loot' => array_slice($priced, 0, self::SHOWN),
            'moreLoot' => max(0, count($priced) - self::SHOWN),
            'rolls' => array_map(
                fn (array $roll): array => ['item_id' => $roll['item_id'], 'name' => $names[$roll['item_id']] ?? 'Item '.$roll['item_id'], 'winner' => $roll['winner'] ?? ResolvePlayerName::UNKNOWN, 'type' => $roll['type'], 'roll' => $roll['roll']],
                array_slice($rolls, 0, self::SHOWN),
            ),
            'credit' => array_filter($priced, fn (array $row): bool => $row['copper'] !== null) !== [],
        ];
    }

    /**
     * @param  list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable}>  $members
     * @return list<array{member: string, href: string, item_id: int, quantity: int}>
     */
    private function loot(array $members): array
    {
        if ($members === []) {
            return [];
        }
        $rows = DB::table('loot_drops')
            ->whereIn('character_id', array_column($members, 'character_id'))->where('via', LootVia::Receipt->value)->where('counted', true)
            ->whereBetween('at', [min(array_column($members, 'at')), max(array_column($members, 'end_at'))])
            ->get(['character_id', 'at', 'item_id', 'quantity']);
        $out = [];
        foreach ($members as $member) {
            $mine = [];
            foreach ($rows as $row) {
                $at = CarbonImmutable::parse((string) $row->at, 'UTC');
                if ((int) $row->character_id === $member['character_id'] && $at >= $member['at'] && $at <= $member['end_at']) {
                    $mine[(int) $row->item_id] = ($mine[(int) $row->item_id] ?? 0) + (int) $row->quantity;
                }
            }
            foreach ($mine as $item => $quantity) {
                $out[] = ['member' => (string) $member['name'], 'href' => self::href($member), 'item_id' => $item, 'quantity' => $quantity];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{character_id: int, name: string|null, at: CarbonImmutable, end_at: CarbonImmutable}>  $members
     * @return list<array{item_id: int, at: int, winner: string|null, type: string|null, roll: int|null}>
     */
    private function rolls(array $members): array
    {
        $out = [];
        foreach ($members as $member) {
            $rows = DB::table('loot_rolls')
                ->where('character_id', $member['character_id'])->where('counted', true)->where('outcome', RollOutcome::Won->value)
                ->whereBetween('at', [$member['at'], $member['end_at']])
                ->get(['at', 'item_id', 'who', 'mine', 'roll_type', 'roll']);
            $named = $this->players->handle(array_map(fn (object $row): string => (string) $row->who, array_filter($rows->all(), fn (object $row): bool => ! $row->mine)), $member['character_id']);
            $winners = $rows->map(fn (object $row): ?string => $row->mine ? $member['name'] : ($row->who === null || $row->who === '' ? null : PlayerNameShape::display((string) $row->who, $named)))->values()->all();
            $private = Character::query()->whereIn('name_key', array_map(Character::keyFor(...), array_values(array_filter($winners, fn (?string $name): bool => $name !== null))))
                ->where('is_public', false)->pluck('name_key')->all();
            foreach ($rows->values() as $i => $row) {
                $winner = $winners[$i];
                $out[] = [
                    'item_id' => (int) $row->item_id,
                    'at' => CarbonImmutable::parse((string) $row->at, 'UTC')->getTimestamp(),
                    'winner' => $winner !== null && in_array(Character::keyFor($winner), $private, true) ? null : $winner,
                    'type' => $row->roll_type === null ? null : (string) $row->roll_type,
                    'roll' => $row->roll === null ? null : (int) $row->roll,
                ];
            }
        }

        return SharedRun::rolls($out);
    }

    /** @param  array{name: string|null, at: CarbonImmutable}  $member */
    private static function href(array $member): string
    {
        return '/c/'.rawurlencode((string) $member['name']).'/runs/'.$member['at']->getTimestamp();
    }
}
