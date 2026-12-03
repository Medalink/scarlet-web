<?php

namespace App\Actions\Battlenet;

use App\Models\Install;
use App\Support\Battlenet\ArmoryAnswer;
use App\Support\Battlenet\ArmoryHistoryPrint;
use App\Support\Battlenet\ArmoryNames;
use App\Support\Battlenet\ArmoryRevision;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Fact;
use App\Support\Battlenet\ResolvedCharacter;
use App\Support\EntityTag;
use App\Support\PackedAnswer;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class ShowInstallArmory
{
    private const int LOCK_SECONDS = 60;

    private const int WAIT_SECONDS = 30;

    /** The answer's name list of each kind of catalog name. */
    private const array NAME_KEYS = [
        'stat' => CatalogKind::Stat,
        'ach' => CatalogKind::Achievement,
        'title' => CatalogKind::Title,
        'rep' => CatalogKind::Reputation,
    ];

    public function __construct(
        private readonly ResolveCharacters $resolve,
        private readonly ListGuildRosters $rosters,
        private readonly ListCatalogNames $catalog,
        private readonly ReadArmoryHistory $history,
    ) {}

    /**
     * What Battle.net gave the site for the install's characters (docs/API.md, `GET /installs/me/armory`). The revision
     * comes first, from a few aggregates. A body is built only when the install does not hold that revision and none is
     * kept for it, and then once under a lock: the others wait and read what it kept, or build their own when the lock
     * is not freed in time.
     */
    public function handle(Install $install, ?string $ifNoneMatch): ArmoryAnswer
    {
        $revision = ArmoryRevision::of($install);
        if (EntityTag::matches($ifNoneMatch, $revision)) {
            return new ArmoryAnswer($revision, null);
        }
        $body = $this->kept($install->id, $revision) ?? $this->underLock($install, $revision);

        return new ArmoryAnswer($revision, $body);
    }

    private function underLock(Install $install, string $revision): string
    {
        try {
            return Cache::lock(ArmoryAnswer::lock($install->id), self::LOCK_SECONDS)->block(self::WAIT_SECONDS, fn (): string => $this->keptOrBuilt($install, $revision));
        } catch (LockTimeoutException) {
            return $this->keptOrBuilt($install, $revision);
        }
    }

    private function keptOrBuilt(Install $install, string $revision): string
    {
        return $this->kept($install->id, $revision) ?? $this->build($install, $revision);
    }

    private function kept(string $installId, string $revision): ?string
    {
        $kept = Cache::get(ArmoryAnswer::key($installId));

        return is_array($kept) && ($kept['revision'] ?? null) === $revision ? PackedAnswer::unpack($kept['body'] ?? null) : null;
    }

    private function build(Install $install, string $revision): string
    {
        $names = ArmoryNames::of($install);
        $prints = ArmoryHistoryPrint::of(array_keys($names), $install->account_id);
        $resolved = $this->resolve->handle(array_keys($names));
        $histories = $this->history->handle($names, array_map(fn (ResolvedCharacter $character): array => $character->facts, $resolved), $install->account_id, $prints);
        $characters = [];
        $guildIds = [];
        $ids = array_fill_keys(array_keys(self::NAME_KEYS), []);
        foreach ($resolved as $key => $character) {
            $facts = $character->facts;
            if (isset($facts[Fact::Stats->value])) {
                $facts[Fact::Stats->value] = (object) $facts[Fact::Stats->value];
            }
            $characters[] = ['name' => $names[$key], ...$facts, 'src' => $character->src, ...(isset($histories[$key]) ? ['history' => $histories[$key]] : [])];
            $guildIds[] = $character->facts[Fact::Guild->value]['id'] ?? null;
            $ids['stat'] = [...$ids['stat'], ...array_keys($character->facts[Fact::Stats->value] ?? [])];
            $ids['ach'] = [...$ids['ach'], ...array_column($character->facts[Fact::Achievements->value] ?? [], 0)];
            $ids['title'] = [...$ids['title'], ...($character->facts[Fact::Titles->value] ?? []), ...array_filter([$character->facts[Fact::Title->value] ?? null])];
            $ids['rep'] = [...$ids['rep'], ...array_column($character->facts[Fact::Reputations->value] ?? [], 0)];
        }

        $found = $this->catalog->handle($this->byKind($ids));
        $named = [];
        foreach (self::NAME_KEYS as $key => $kind) {
            if (isset($found[$kind->value])) {
                $named[$key] = (object) $found[$kind->value];
            }
        }
        $answer = array_filter([
            'v' => ArmoryAnswer::VERSION,
            'revision' => $revision,
            'characters' => $characters,
            'guilds' => $this->rosters->handle(array_values(array_unique(array_filter($guildIds)))),
            'names' => $named === [] ? null : $named,
        ], fn (mixed $value): bool => $value !== null);
        $body = (string) json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $packed = PackedAnswer::pack($body);
        if ($packed !== null) {
            Cache::put(ArmoryAnswer::key($install->id), ['revision' => $revision, 'body' => $packed], now()->addDay());
        }

        return $body;
    }

    /**
     * @param  array<string, array<mixed>>  $ids  by answer key
     * @return array<string, list<int>> by `CatalogKind` value
     */
    private function byKind(array $ids): array
    {
        $byKind = [];
        foreach (self::NAME_KEYS as $key => $kind) {
            $byKind[$kind->value] = array_values(array_map(intval(...), $ids[$key]));
        }

        return $byKind;
    }
}
