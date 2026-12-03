<?php

namespace App\Actions\Public;

use App\Actions\Battlenet\ListCatalogNames;
use App\Actions\Battlenet\ResolveCharacters;
use App\Actions\Public\History\ListBlizzardMoments;
use App\Actions\Public\History\ListScarletMoments;
use App\Actions\Public\History\ListSiblings;
use App\Actions\Public\History\ListSnapshotMoments;
use App\Actions\Public\History\TotalLifetime;
use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Models\BnetCharacterSnapshot;
use App\Models\Character;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Fact;
use App\Support\Battlenet\Section;
use App\Support\HiddenPlayers;
use App\Support\History\HistoryEvent;
use App\Support\History\HistoryScope;
use App\Support\History\HistorySource;
use App\Support\History\HistorySubject;
use App\Support\History\LifetimeStat;
use App\Support\PlayerClass;
use Illuminate\Support\Carbon;

/**
 * One dated history of a character that merges what Scarlet recorded with what Blizzard knows (docs/DESIGN.md, Battle.net
 * game data, History): the moments of its life, its lifetime totals, the statistics Blizzard last stated, and the figures
 * of each snapshot for charts. Null for a hidden name and for a name the site holds no Scarlet character and no Blizzard
 * profile of. Each source keeps its own table; this is the one place they are read together.
 *
 * @phpstan-import-type Event from HistoryEvent
 * @phpstan-import-type Lifetime from TotalLifetime
 *
 * @phpstan-type Statistic array{id: int, name: string, value: int|float}
 * @phpstan-type Progress array{at: Carbon, level: int|null, kills: int|null, quests: int|null, deaths: int|null}
 */
class ReadCharacterHistory
{
    public function __construct(
        private readonly HiddenPlayers $hidden,
        private readonly ResolveCharacters $characters,
        private readonly ListCatalogNames $catalog,
        private readonly ListScarletMoments $scarlet,
        private readonly ListBlizzardMoments $blizzard,
        private readonly ListSnapshotMoments $snapshots,
        private readonly ListSiblings $siblings,
        private readonly TotalLifetime $lifetime,
    ) {}

    /**
     * `events` is oldest first by `at`. `lifetime` has a row for each of kills, quests and deaths that either source
     * counts. `statistics` is every statistic of the latest snapshot the catalog names, by id. `progress` is one row
     * for each snapshot, oldest first.
     *
     * Scarlet's own record joins only when the character is visible to `$viewer` (its page is public or the viewer's
     * account holds it); otherwise the answer is Blizzard's alone.
     *
     * @param  array<string, mixed>|null  $resolved  the facts `ResolveCharacters` already gave for the name, to save its read
     * @return array{events: list<Event>, lifetime: list<Lifetime>, statistics: list<Statistic>, progress: list<Progress>}|null
     */
    public function handle(string $name, ?int $viewer = null, ?array $resolved = null): ?array
    {
        if ($this->hidden->hides($name)) {
            return null;
        }
        $key = Character::keyFor($name);
        $facts = $resolved ?? $this->characters->handle([$key])[$key]->facts ?? [];
        $held = isset($facts[Fact::Id->value]) ? $this->held($key, (int) $facts[Fact::Id->value]) : null;
        $character = Character::query()->where('name_key', $key)->first(['id', 'name_key', 'class', 'first_level', 'first_seen_at', 'is_public', 'account_id']);
        if ($character !== null && ! $character->visibleTo($viewer)) {
            $character = null;
        }
        if ($held === null && $character === null) {
            return null;
        }
        $snapshots = $held === null ? [] : array_values(BnetCharacterSnapshot::query()->where('character_id', $held->id)->orderBy('login_at')->get()->all());
        $latest = $snapshots === [] ? null : $snapshots[array_key_last($snapshots)];
        $recorded = $this->scarlet->handle($character);
        $subject = $this->subject($facts, $character, $latest, $recorded['levels']);
        $achievements = $held === null ? [] : $this->done($held);
        $merged = $this->blizzard->handle($achievements, $subject, $this->siblings->handle($key), $recorded['events']);
        $events = [...$merged['events'], ...$this->snapshots->handle($snapshots, $merged['levels'], $merged['skills'])];
        usort($events, fn (array $a, array $b): int => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

        return [
            'events' => $events,
            'lifetime' => $this->lifetime->handle($character, $latest, $this->earliest($merged['events'])),
            'statistics' => $this->statistics($latest),
            'progress' => array_map(fn (BnetCharacterSnapshot $snapshot): array => $this->point($snapshot), $snapshots),
        ];
    }

    private function held(string $key, int $id): ?BnetCharacter
    {
        return BnetCharacter::query()->where('region', (string) config('scarlet.battlenet.region'))->where('name_key', $key)->where('battlenet_id', $id)->first(['id', 'name_key', 'region', 'battlenet_id']);
    }

    /** @return list<array{int, int}> */
    private function done(BnetCharacter $held): array
    {
        $body = BnetCharacterSection::query()->where('character_id', $held->id)->where('section', Section::Achievements->value)->value('body');

        /** @var list<array{int, int}> */
        return is_array($body) ? $body['done'] ?? [] : [];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<int, Carbon>  $levelTimes
     */
    private function subject(array $facts, ?Character $character, ?BnetCharacterSnapshot $latest, array $levelTimes): HistorySubject
    {
        $class = isset($facts[Fact::Class_->value]) ? PlayerClass::fromBattlenet((int) $facts[Fact::Class_->value]) : null;
        $level = isset($facts[Fact::Level->value]) ? (int) $facts[Fact::Level->value] : ($levelTimes === [] ? null : max(array_keys($levelTimes)));

        return new HistorySubject(
            $class ?? PlayerClass::tryFrom((string) $character?->class),
            $level,
            array_map(intval(...), (array) ($latest?->figures['skills'] ?? [])),
            $levelTimes,
        );
    }

    /** @param  list<Event>  $events */
    private function earliest(array $events): ?Carbon
    {
        $times = [];
        foreach ($events as $event) {
            if ($event['source'] === HistorySource::Blizzard && $event['scope'] === HistoryScope::Character) {
                $times[] = $event['at'];
            }
        }

        return $times === [] ? null : min($times);
    }

    /** @return list<Statistic> */
    private function statistics(?BnetCharacterSnapshot $latest): array
    {
        $stats = array_filter((array) ($latest?->figures['stats'] ?? []), fn (mixed $value): bool => is_int($value) || is_float($value));
        $names = $this->catalog->handle([CatalogKind::Stat->value => array_map(intval(...), array_keys($stats))])[CatalogKind::Stat->value] ?? [];
        ksort($stats);
        $rows = [];
        foreach ($stats as $id => $value) {
            if (isset($names[(int) $id])) {
                $rows[] = ['id' => (int) $id, 'name' => $names[(int) $id], 'value' => $value];
            }
        }

        return $rows;
    }

    /** @return Progress */
    private function point(BnetCharacterSnapshot $snapshot): array
    {
        $stats = (array) ($snapshot->figures['stats'] ?? []);
        $of = fn (LifetimeStat $stat): ?int => is_numeric($stats[$stat->statistic()] ?? null) ? (int) $stats[$stat->statistic()] : null;

        return [
            'at' => $snapshot->login_at->utc(),
            'level' => $snapshot->level,
            'kills' => $of(LifetimeStat::Kills),
            'quests' => $of(LifetimeStat::Quests),
            'deaths' => $of(LifetimeStat::Deaths),
        ];
    }
}
