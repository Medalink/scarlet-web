<?php

namespace App\Actions\Public;

use App\Models\Character;
use App\Support\Fights\FightCursor;
use App\Support\Fights\FightListing;
use App\Support\Fights\FightTotals;
use App\Support\HiddenPlayers;
use App\Support\NameKind;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShowPlayer
{
    public const int PER_PAGE = 25;

    private const string NEWER_THAN = '(f.first_start_at, f.id) > (?::timestamptz, ?::bigint)';

    private const string OLDER_THAN = '(f.first_start_at, f.id) < (?::timestamptz, ?::bigint)';

    public function __construct(private readonly FightTotals $totals, private readonly FightListing $listing, private readonly ResolveNames $names, private readonly HiddenPlayers $hidden, private readonly ReadPlayerArmory $armory, private readonly ReadCharacterHistory $history) {}

    /**
     * What `/players/{name}` shows (docs/DESIGN.md, Combat log fights, Fight and player pages): a player seen in any
     * upload's combat log, their fights newest first from the place of `$cursor`, and the loadout of the newest fight that
     * has one. When two GUIDs carry the name, the one seen last is the player. `armory` is what Blizzard's data adds
     * (`ReadPlayerArmory`), with the dungeons the fights were in; `history` is `ReadCharacterHistory` of the name, for its progression and latest milestones. A name no combatant has but Blizzard's data holds
     * answers with a null `player` and no fights. Null for a name its player hid (docs/DESIGN.md, Claims with Battle.net)
     * and for a name nothing holds.
     *
     * @return array{player: array{id: int, name: string, class: string|null, first: Carbon, last: Carbon, fights: int}|null, character: string|null, fights: list<array<string, mixed>>, older: FightCursor|null, newer: FightCursor|null, loadout: array<string, mixed>|null, armory: array<string, mixed>|null, history: array<string, mixed>|null, dungeons: int}|null
     */
    public function handle(string $name, ?FightCursor $cursor): ?array
    {
        if ($this->hidden->hides($name)) {
            return null;
        }
        $player = DB::table('combatants')->where('name', $name)->orderByDesc('last_seen_at')->orderByDesc('id')->first();
        $armory = $this->armory->handle($name);
        $history = $cursor === null ? $this->history->handle($name) : null;
        if ($player === null) {
            return $armory === null ? null : [
                'player' => null,
                'character' => Character::query()->where('name_key', Character::keyFor($name))->where('is_public', true)->value('name'),
                'fights' => [],
                'older' => null,
                'newer' => null,
                'loadout' => null,
                'armory' => $armory,
                'history' => $history,
                'dungeons' => 0,
            ];
        }
        $page = $this->fights((int) $player->id, $cursor);
        $figures = $this->totals->of(array_column($page['fights'], 'id'), (int) $player->id);

        return [
            'player' => [
                'id' => (int) $player->id,
                'name' => (string) $player->name,
                'class' => $player->class_file,
                'first' => Carbon::parse($player->first_seen_at)->utc(),
                'last' => Carbon::parse($player->last_seen_at)->utc(),
                'fights' => DB::table('fight_combatants')->where('combatant_id', $player->id)->count(),
            ],
            'character' => Character::query()->where('name_key', Character::keyFor((string) $player->name))->where('is_public', true)->value('name'),
            'fights' => array_map(fn (array $fight): array => [...$fight, 'figures' => $figures[$fight['id']][(int) $player->id] ?? FightTotals::ZERO], $page['fights']),
            'older' => $page['older'],
            'newer' => $page['newer'],
            'loadout' => $this->loadout((int) $player->id),
            'armory' => $armory,
            'history' => $history,
            'dungeons' => $armory === null ? 0 : $this->dungeons((int) $player->id),
        ];
    }

    /** How many dungeons the player's fights were in: the distinct instance ids of the fights' instance keys. */
    private function dungeons(int $combatant): int
    {
        $keys = DB::table('fight_combatants as fc')->join('fights as f', 'f.id', '=', 'fc.fight_id')->where('fc.combatant_id', $combatant)
            ->whereNotNull('f.instance_key')->distinct()->pluck('f.instance_key');

        return $keys->map(fn (mixed $key): ?int => $this->listing->instance((string) $key))->filter()->unique()->count();
    }

    /** @return array{fights: list<array<string, mixed>>, older: FightCursor|null, newer: FightCursor|null} */
    private function fights(int $combatant, ?FightCursor $cursor): array
    {
        $towardsNewer = $cursor?->newer === true;
        $query = DB::table('fight_combatants as fc')->join('fights as f', 'f.id', '=', 'fc.fight_id')->where('fc.combatant_id', $combatant)
            ->select('f.id', 'f.kind', 'f.name', 'f.success', 'f.seconds', 'f.instance_key', 'f.first_start_at')
            ->limit(self::PER_PAGE + 1);
        $query->orderBy('f.first_start_at', $towardsNewer ? 'asc' : 'desc')->orderBy('f.id', $towardsNewer ? 'asc' : 'desc');
        if ($cursor !== null) {
            $query->whereRaw($towardsNewer ? self::NEWER_THAN : self::OLDER_THAN, [$cursor->start->format('Y-m-d H:i:s.uP'), $cursor->fight]);
        }
        $rows = $query->get();
        $more = $rows->count() > self::PER_PAGE;
        $page = $rows->take(self::PER_PAGE);
        if ($towardsNewer) {
            $page = $page->reverse()->values();
        }
        $first = $page->first();
        $last = $page->last();
        $hasOlder = $towardsNewer ? $last !== null : $more;
        $hasNewer = $towardsNewer ? $more : ($cursor !== null && $first !== null);

        return [
            'fights' => array_values($page->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'kind' => (string) $row->kind,
                'name' => $row->name,
                'success' => $row->success === null ? null : (bool) $row->success,
                'seconds' => $row->seconds === null ? null : (float) $row->seconds,
                'instance' => $this->listing->instance($row->instance_key),
                'at' => Carbon::parse($row->first_start_at)->utc(),
            ])->all()),
            'older' => $hasOlder && $last !== null ? new FightCursor(Carbon::parse($last->first_start_at)->utc(), (int) $last->id) : null,
            'newer' => $hasNewer && $first !== null ? new FightCursor(Carbon::parse($first->first_start_at)->utc(), (int) $first->id, newer: true) : null,
        ];
    }

    /**
     * The newest loadout of the player: the `fight_loadouts` row of the upload their `fight_combatants` row names, in the
     * newest fight where that upload has one.
     *
     * @return array<string, mixed>|null
     */
    private function loadout(int $combatant): ?array
    {
        $row = DB::table('fight_combatants as fc')->join('fights as f', 'f.id', '=', 'fc.fight_id')
            ->join('fight_loadouts as l', fn (JoinClause $join) => $join
                ->on('l.character_id', '=', 'fc.character_id')->on('l.session_start', '=', 'fc.session_start')
                ->on('l.fight_no', '=', 'fc.fight_no')->on('l.p', '=', 'fc.p')->on('l.at', '=', 'fc.at'))
            ->where('fc.combatant_id', $combatant)->where('l.counted', true)
            ->orderByDesc('f.first_start_at')->orderByDesc('f.id')
            ->first(['f.id as fight', 'f.name', 'f.first_start_at', 'l.stats', 'l.talents', 'l.gear']);
        if ($row === null) {
            return null;
        }
        $gear = $this->list($row->gear);
        $talents = $this->list($row->talents);
        $items = array_merge(array_column($gear, 'item'), ...array_map(fn (array $slot): array => array_map('intval', (array) ($slot['gems'] ?? [])), $gear));
        $entries = $this->entries(array_values(array_map(fn (array $triple): int => (int) ($triple[0] ?? 0), $talents)));

        return [
            'fight' => (int) $row->fight,
            'name' => $row->name,
            'at' => Carbon::parse($row->first_start_at)->utc(),
            'stats' => array_map('intval', $this->list($row->stats)),
            'gear' => $gear,
            'talents' => array_map(fn (array $triple): array => ['spell' => $entries[(int) ($triple[0] ?? 0).':'.(int) ($triple[1] ?? 0)] ?? null, 'rank' => (int) ($triple[2] ?? 0)], $talents),
            'items' => $this->items(array_values(array_map('intval', $items))),
            'spells' => $this->names->handle(NameKind::Spell, array_values(array_filter($entries, fn (?int $spell): bool => $spell !== null))),
        ];
    }

    /** @return array<int|string, mixed> */
    private function list(mixed $json): array
    {
        $list = json_decode((string) $json, true);

        return is_array($list) ? $list : [];
    }

    /**
     * The spell each `node:entry` pair of the talent layouts holds.
     *
     * @param  list<int>  $nodes
     * @return array<string, int|null>
     */
    private function entries(array $nodes): array
    {
        $out = [];
        foreach (DB::table('talent_nodes')->whereIn('node_id', array_values(array_unique($nodes)))->get(['node_id', 'entries']) as $row) {
            foreach (explode(',', (string) $row->entries) as $entry) {
                $part = explode(':', $entry);
                if ($part[0] !== '') {
                    $out[(int) $row->node_id.':'.(int) $part[0]] ??= isset($part[1]) && $part[1] !== '' ? (int) $part[1] : null;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{name: string, quality: int|null}>
     */
    private function items(array $ids): array
    {
        $names = $this->names->handle(NameKind::Item, $ids);
        $quality = DB::table('items')->whereIn('item_id', $ids)->pluck('quality', 'item_id');
        $out = [];
        foreach (array_unique($ids) as $id) {
            $out[$id] = ['name' => $names[$id] ?? 'Item '.$id, 'quality' => isset($quality[$id]) ? (int) $quality[$id] : null];
        }

        return $out;
    }
}
