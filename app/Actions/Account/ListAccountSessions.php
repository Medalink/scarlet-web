<?php

namespace App\Actions\Account;

use App\Actions\Public\Character\SessionRecords;
use App\Actions\Sessions\ShowSession;
use App\Models\Account;
use App\Models\Character;
use App\Support\RateKind;
use App\Support\Recap\AccountRuns;
use App\Support\Recap\BandColumns;
use App\Support\Recap\BandMap;
use App\Support\Recap\BandMates;
use App\Support\Recap\Headline;
use App\Support\Recap\SessionBand;
use App\Support\SessionRate;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The runs of an account for /account/sessions (Session bands in DESIGN.md), newest first, as the cards the page draws: a run joins the pieces of every character of the account
 * (or of the one chosen), and no recap is built for a card. `$before` is the first start of the oldest run of the page before. The first card of the first page also reads the
 * columns of the hero. The caller has checked that `$character` is one of the account's own.
 */
class ListAccountSessions
{
    public const int PAGE = 12;

    private const array PIECE_COLUMNS = ['character_id', 'session_start', 'class', 'level_start', 'level_end', 'xp_total', 'kills', 'quests_done', 'deaths', 'dungeon_runs', 'copper_earned', 'copper_spent'];

    /**
     * @return array{bands: list<SessionBand>, next: int|null, characters: list<array{name: string, class: string}>} `characters` are the account's characters that have sessions, for the picker
     */
    public function handle(Account $account, ?Character $character, ?int $before, int $limit = self::PAGE): array
    {
        $own = $account->characters()->get(['id', 'name', 'class'])->keyBy('id');
        $ids = $character === null ? $own->modelKeys() : [$character->id];
        $runs = AccountRuns::newest(array_values(array_map(intval(...), $ids)), $before, $limit + 1, ShowSession::MIN_PLAYED_MS);
        $page = array_slice($runs, 0, $limit);
        $rows = $this->rows($page);
        $drafts = [];
        foreach ($page as $run) {
            $drafts[$run['start']] = $this->draft($run, $rows, $own);
        }
        $mates = BandMates::read($page, array_values($own->pluck('name')->map(fn (mixed $name): string => (string) $name)->all()));
        $reads = $this->headlines($drafts);
        $maps = BandMap::specs(array_map(fn (array $draft): array => ['character' => $draft['main'], 'starts' => $draft['mainStarts'], 'end' => $draft['mainEnd'], 'zone' => $reads[$draft['main']][$draft['mainStarts'][0]]['stretches']['zone']], $drafts));

        $bands = [];
        foreach ($drafts as $start => $draft) {
            $read = $reads[$draft['main']][$draft['mainStarts'][0]];
            $names = array_unique(array_column($read['stretches']['zones'], 'name'));
            $headline = $draft['cast'][0]['rate'];
            $hero = $before === null && $bands === [];
            $bands[] = new SessionBand(
                start: $start,
                end: $draft['end'],
                played: $draft['played'],
                href: '/c/'.rawurlencode($draft['mainName']).'/sessions/'.$draft['mainStarts'][0],
                title: $read['title'],
                zone: $read['stretches']['zone'] === '' ? null : ['name' => $read['stretches']['zone'], 'more' => max(0, count($names) - 1)],
                map: $maps[$start],
                cast: $draft['cast'],
                totals: $draft['totals'],
                earned: $draft['earned'],
                spent: $draft['spent'],
                columns: $hero && $headline !== null ? BandColumns::read($draft['main'], $draft['mainStarts'], $draft['mainEnd'], $headline['kind']) : [],
                mates: $mates[$start] ?? null,
            );
        }

        return ['bands' => $bands, 'next' => count($runs) > $limit ? $page[count($page) - 1]['start'] : null, 'characters' => $this->pick($own)];
    }

    /**
     * @param  list<array{start: int, end: int, pieces: non-empty-list<array{character: int, start: int, end: int, played_ms: int}>}>  $page
     * @return array<string, stdClass> the `sessions` row of each piece, by `character|start`
     */
    private function rows(array $page): array
    {
        $pieces = array_merge(...array_column($page, 'pieces'));
        if ($pieces === []) {
            return [];
        }

        return DB::table('sessions')->whereIn('character_id', array_unique(array_column($pieces, 'character')))->whereIn('session_start', array_column($pieces, 'start'))
            ->get(self::PIECE_COLUMNS)->keyBy(fn (stdClass $row): string => $row->character_id.'|'.$row->session_start)->all();
    }

    /**
     * What a card needs of its run, from its pieces and their rows.
     *
     * @param  array{start: int, end: int, pieces: non-empty-list<array{character: int, start: int, end: int, played_ms: int}>}  $run
     * @param  array<string, stdClass>  $rows
     * @param  Models<int, Character>  $own
     * @return array{end: int, played: int, main: int, mainName: string, mainStarts: non-empty-list<int>, mainEnd: int, mainSummary: array{start: int, starts: non-empty-list<int>, level: array{0: int, 1: int}, quests: int|null, kills: int|null, played_ms: int}, cast: list<array{name: string, class: string, level: array{0: int, 1: int}, played: int, rate: array{kind: RateKind, perHour: int}|null}>, totals: list<array{0: int, 1: string}>, earned: int, spent: int}
     */
    private function draft(array $run, array $rows, Models $own): array
    {
        $by = [];
        foreach ($run['pieces'] as $piece) {
            $by[$piece['character']][] = ['piece' => $piece, 'row' => $rows[$piece['character'].'|'.$piece['start']]];
        }
        $wall = array_map(fn (array $mine): int => array_sum(array_map(fn (array $one): int => $one['piece']['end'] - $one['piece']['start'], $mine)), $by);
        arsort($wall);
        $cast = [];
        $summaries = [];
        foreach (array_keys($wall) as $id) {
            $one = $this->member($by[$id], $own->get($id));
            $cast[] = $one['entry'];
            $summaries[$id] = $one['summary'];
        }
        $main = array_key_first($wall);
        $all = array_merge(...array_values(array_map(fn (array $pieces): array => array_column($pieces, 'row'), $by)));

        return [
            'end' => $run['end'],
            'played' => min(intdiv(array_sum(array_column($run['pieces'], 'played_ms')), 1000), self::covered($run['pieces'])),
            'main' => $main,
            'mainName' => (string) $own->get($main)?->name,
            'mainStarts' => array_column(array_column($by[$main], 'piece'), 'start'),
            'mainEnd' => max(array_column(array_column($by[$main], 'piece'), 'end')),
            'mainSummary' => $summaries[$main],
            'cast' => $cast,
            'totals' => $this->totals($all),
            'earned' => (int) self::sum($all, 'copper_earned'),
            'spent' => (int) self::sum($all, 'copper_spent'),
        ];
    }

    /**
     * The seconds the pieces cover, a stretch two characters share counted once. The pieces come ordered by start.
     *
     * @param  non-empty-list<array{character: int, start: int, end: int, played_ms: int}>  $pieces
     */
    private static function covered(array $pieces): int
    {
        $covered = 0;
        $until = $pieces[0]['start'];
        foreach ($pieces as $piece) {
            $covered += max(0, $piece['end'] - max($piece['start'], $until));
            $until = max($until, $piece['end']);
        }

        return $covered;
    }

    /**
     * One character of the run over its own pieces.
     *
     * @param  non-empty-list<array{piece: array{character: int, start: int, end: int, played_ms: int}, row: stdClass}>  $pieces
     * @return array{entry: array{name: string, class: string, level: array{0: int, 1: int}, played: int, rate: array{kind: RateKind, perHour: int}|null}, summary: array{start: int, starts: non-empty-list<int>, level: array{0: int, 1: int}, quests: int|null, kills: int|null, played_ms: int}}
     */
    private function member(array $pieces, ?Character $character): array
    {
        $rows = array_column($pieces, 'row');
        $starts = array_column(array_column($pieces, 'piece'), 'start');
        $playedMs = array_sum(array_column(array_column($pieces, 'piece'), 'played_ms'));
        $from = $rows[0]->level_start === null ? null : (int) $rows[0]->level_start;
        $level = [(int) $from, max((int) $from, (int) max(array_map(fn (stdClass $row): int => (int) $row->level_end, $rows)))];
        $seconds = $playedMs / 1000;
        $rate = $seconds < SessionRecords::MIN_PLAYED ? null : SessionRate::of(self::sum($rows, 'xp_total'), self::sum($rows, 'copper_earned'), self::sum($rows, 'copper_spent'), $from, $seconds);

        return [
            'entry' => ['name' => (string) $character?->name, 'class' => (string) ($rows[0]->class ?? $character?->class), 'level' => $level, 'played' => intdiv($playedMs, 1000), 'rate' => $rate],
            'summary' => ['start' => $starts[0], 'starts' => $starts, 'level' => $level, 'quests' => self::sum($rows, 'quests_done'), 'kills' => self::sum($rows, 'kills'), 'played_ms' => $playedMs],
        ];
    }

    /**
     * The titles and zones of the main characters' runs: four queries and two more for each distinct main character.
     *
     * @param  array<int, array{main: int, mainSummary: array{start: int, starts: non-empty-list<int>, level: array{0: int, 1: int}, quests: int|null, kills: int|null, played_ms: int}}>  $drafts
     * @return array<int, array<int, array{title: array{rule: string, text: string}, stretches: array{zone: string, dungeon: array{name: string, runs: int}|null, zones: list<array{name: string, at: int, secs: int}>}}>> by main character, then by the first start of its pieces
     */
    private function headlines(array $drafts): array
    {
        $byMain = [];
        foreach ($drafts as $draft) {
            $byMain[$draft['main']][] = $draft['mainSummary'];
        }

        $reads = [];
        foreach ($byMain as $main => $summaries) {
            $reads[$main] = Headline::read($main, $summaries);
        }

        return $reads;
    }

    /**
     * @param  list<stdClass>  $rows  the pieces of the run
     * @return list<array{0: int, 1: string}>
     */
    private function totals(array $rows): array
    {
        $kills = (int) self::sum($rows, 'kills');
        $quests = (int) self::sum($rows, 'quests_done');
        $dungeons = (int) self::sum($rows, 'dungeon_runs');
        $deaths = (int) self::sum($rows, 'deaths');
        $totals = [[$kills, $kills === 1 ? 'kill' : 'kills'], [$quests, $quests === 1 ? 'quest' : 'quests'], [$dungeons, $dungeons === 1 ? 'dungeon run' : 'dungeon runs'], [$deaths, $deaths === 1 ? 'death' : 'deaths']];

        return array_values(array_filter($totals, fn (array $total): bool => $total[0] > 0));
    }

    /**
     * @param  Models<int, Character>  $own
     * @return list<array{name: string, class: string}> the account's characters that have a session
     */
    private function pick(Models $own): array
    {
        $played = DB::table('sessions')->whereIn('character_id', $own->modelKeys())->distinct()->pluck('character_id')->map(intval(...))->all();

        $has = $own->filter(fn (Character $character): bool => in_array($character->id, $played, true))->sortBy('name');

        return array_values($has->map(fn (Character $character): array => ['name' => (string) $character->name, 'class' => (string) $character->class])->all());
    }

    /**
     * @param  list<stdClass>  $rows
     * @return int|null null when no piece shared the group the column comes from
     */
    private static function sum(array $rows, string $column): ?int
    {
        $shared = array_filter(array_column($rows, $column), fn (mixed $value): bool => $value !== null);

        return $shared === [] ? null : (int) array_sum($shared);
    }
}
