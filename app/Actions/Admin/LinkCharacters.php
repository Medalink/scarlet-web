<?php

namespace App\Actions\Admin;

use App\Actions\Ingest\DeleteFactRows;
use App\Actions\Ingest\InvalidateReconciles;
use App\Actions\Upload\RenameCharacter;
use App\Jobs\IngestSession;
use App\Jobs\ReconcileCharacterClaims;
use App\Jobs\RefreshRollups;
use App\Models\Character;
use App\Models\CharacterName;
use App\Models\Part;
use App\Models\PartClaim;
use App\Support\ClaimScope;
use App\Support\DecompressionLimit;
use App\Support\Exceptions\CharacterLinkRefused;
use App\Support\RefreshWindow;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LinkCharacters
{
    public function __construct(
        private readonly RenameCharacter $rename,
        private readonly DeleteFactRows $deleteRows,
        private readonly InvalidateReconciles $reconciles,
        private readonly CarryCharacterSettings $settings,
    ) {}

    /**
     * Join two characters that are one player: a rename the server never saw a GUID for made a second character
     * (docs/DESIGN.md, Renames). The older row, `$former`, survives and takes the newer one's name, `$current`; its own
     * name goes to `character_names`, marked linked, so the old address redirects and the app's folder of that name
     * keeps its own part claims. The newer row's parts, install links, former names, account, GUID and settings move to
     * the survivor, its decoded rows are deleted and its sessions decode again on the survivor.
     * The two must share an install or an account, must not hold different GUIDs, and `$former` must be the older row.
     *
     * Called again once linked, it changes nothing in the database and repairs what a lost queue push left: it queues
     * the decode of every session of the survivor's parts that has no decoded row, the rollup refresh over the
     * survivor's time and the claim reconcile.
     *
     * @return array{linked: bool, character_id: int, name: string, parts: int, sessions: int, names: list<string>}
     *
     * @throws CharacterLinkRefused
     */
    public function handle(string $former, string $current): array
    {
        $keep = Character::query()->where('name_key', Character::keyFor($former))->first();
        $drop = Character::query()->where('name_key', Character::keyFor($current))->first();
        if ($keep === null && $drop !== null && CharacterName::query()->where('character_id', $drop->id)->where('name_key', Character::keyFor($former))->where('linked', true)->exists()) {
            return $this->finish($drop, linked: false, parts: 0, moved: [], window: RefreshWindow::ofCharacters([$drop->id]), reconcile: [$drop->id]);
        }
        if ($keep === null) {
            throw CharacterLinkRefused::missing($former);
        }
        if ($drop === null) {
            throw CharacterLinkRefused::missing($current);
        }
        if ($keep->id === $drop->id) {
            throw CharacterLinkRefused::same($keep->name, $drop->name);
        }
        if ($keep->id > $drop->id) {
            throw CharacterLinkRefused::notOlder($keep->name, $drop->name);
        }

        $window = RefreshWindow::ofCharacters([$keep->id, $drop->id]);
        [$survivor, $parts, $moved, $reconcile] = DB::transaction(fn (): array => $this->join($keep->id, $drop->id, $keep->name_key, $drop->name_key));

        return $this->finish($survivor, linked: true, parts: $parts, moved: $moved, window: $window, reconcile: $reconcile);
    }

    /** @return array{Character, int, list<int>, list<int>} the survivor, the parts moved, their sessions and the characters whose claims reconcile again */
    private function join(int $keepId, int $dropId, string $keepKey, string $dropKey): array
    {
        DecompressionLimit::lift();
        $locked = Character::query()->whereIn('id', [$keepId, $dropId])->lockedInOrder()->get()->keyBy('id');
        $keep = $locked->get($keepId);
        $drop = $locked->get($dropId);
        if ($keep === null || $drop === null || $keep->name_key !== $keepKey || $drop->name_key !== $dropKey) {
            throw CharacterLinkRefused::changed();
        }
        $this->assertOnePlayer($keep, $drop);

        $marked = $this->reconciles->handle([$keep->id, $drop->id]);
        $this->tagClaims($keep->id, $keep->name_key);
        $this->tagClaims($drop->id, $drop->name_key);
        $moved = array_values(Part::query()->where('character_id', $drop->id)->distinct()->pluck('session_start')->map(fn ($start): int => (int) $start)->all());
        $parts = Part::query()->where('character_id', $drop->id)->update(['character_id' => $keep->id]);

        DB::table('install_character')->insertOrIgnoreUsing(
            ['install_id', 'character_id', 'created_at'],
            DB::table('install_character')->where('character_id', $drop->id)->select('install_id')->selectRaw('?::bigint', [$keep->id])->addSelect('created_at'),
        );
        CharacterName::query()->where('character_id', $drop->id)
            ->whereNotIn('name_key', CharacterName::query()->where('character_id', $keep->id)->select('name_key'))
            ->update(['character_id' => $keep->id]);

        $carried = array_filter([
            'account_id' => $keep->account_id === null ? $drop->account_id : null,
            'guid' => $keep->guid === null ? $drop->guid : null,
        ], fn (int|string|null $value): bool => $value !== null);
        if ($carried !== []) {
            Character::query()->whereKey($drop->id)->update(array_fill_keys(array_keys($carried), null));
            Character::query()->whereKey($keep->id)->update($carried);
        }
        $this->settings->handle($keep, $drop);

        $this->deleteRows->handle([$drop->id]);
        Character::query()->whereKey($drop->id)->delete();
        $survivor = $this->rename->handle($keep->id, $drop->name) ?? throw CharacterLinkRefused::changed();
        CharacterName::query()->where('character_id', $keep->id)->where('name_key', $keep->name_key)->update(['linked' => true]);

        return [$survivor, $parts, $moved, array_values(array_diff($marked, [$drop->id]))];
    }

    /**
     * Tags the claims of a character's parts, of any install, that its current name owns with that name. Claims a
     * linked former name of an earlier link owns keep their tag (ClaimScope).
     */
    private function tagClaims(int $characterId, string $nameKey): void
    {
        $claims = PartClaim::query()
            ->whereIn('part_id', Part::query()->where('character_id', $characterId)->select('id'))
            ->where(fn ($other) => $other->whereNull('name_key')->orWhere('name_key', '<>', $nameKey));
        ClaimScope::of($characterId, $nameKey)->constrain($claims);
        $claims->update(['name_key' => $nameKey]);
    }

    private function assertOnePlayer(Character $keep, Character $drop): void
    {
        if ($keep->guid !== null && $drop->guid !== null && $keep->guid !== $drop->guid) {
            throw CharacterLinkRefused::differentGuids($keep->name, $drop->name);
        }

        $sameAccount = $keep->account_id !== null && $keep->account_id === $drop->account_id;
        $sameInstall = DB::table('install_character as a')
            ->join('install_character as b', 'b.install_id', '=', 'a.install_id')
            ->where('a.character_id', $keep->id)->where('b.character_id', $drop->id)->exists();
        if (! $sameAccount && ! $sameInstall) {
            throw CharacterLinkRefused::strangers($keep->name, $drop->name);
        }
    }

    /**
     * After the commit, or for a pair that was linked already: decode again the sessions of the survivor's parts that
     * have no decoded row (and the ones just moved), refresh the rollups and reconcile the claims.
     *
     * @param  list<int>  $moved  sessions whose parts just moved to the survivor
     * @param  array{from: int, until: int}|null  $window
     * @param  list<int>  $reconcile
     * @return array{linked: bool, character_id: int, name: string, parts: int, sessions: int, names: list<string>}
     */
    private function finish(Character $survivor, bool $linked, int $parts, array $moved, ?array $window, array $reconcile): array
    {
        $sessions = array_values(array_unique([...$moved, ...$this->undecoded($survivor->id)]));
        foreach ($sessions as $session) {
            IngestSession::dispatch($survivor->id, $session);
        }
        if ($window !== null) {
            RefreshRollups::dispatch($window['from'], $window['until']);
        }
        foreach ($reconcile as $characterId) {
            ReconcileCharacterClaims::dispatch($characterId);
        }

        /** @var list<string> $names */
        $names = CharacterName::query()->where('character_id', $survivor->id)->orderByDesc('renamed_at')->orderByDesc('id')->pluck('name')->all();

        return ['linked' => $linked, 'character_id' => $survivor->id, 'name' => $survivor->name, 'parts' => $parts, 'sessions' => count($sessions), 'names' => $names];
    }

    /** @return list<int> the session starts of the character's parts that have no `sessions` row */
    private function undecoded(int $characterId): array
    {
        return array_values(Part::query()->where('character_id', $characterId)
            ->whereNotExists(fn (Builder $decoded) => $decoded->from('sessions')->selectRaw('1')
                ->whereColumn('sessions.session_start', 'parts.session_start')->where('sessions.character_id', $characterId))
            ->distinct()->pluck('session_start')->map(fn ($start): int => (int) $start)->all());
    }
}
