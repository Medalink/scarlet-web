<?php

namespace App\Actions\Public;

use App\Support\ClassRows\Meter;
use App\Support\ClassRows\MeterPlace;
use App\Support\InstanceType;
use App\Support\LevelBracket;
use App\Support\PageScope;
use App\Support\SpecFigure;
use App\Support\SpecPages;
use App\Support\TalentBuildSpans;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What the characters of each spec did while they held it. Every row is a spec with at least `min_characters`
 * characters, counted as /talents counts them. An event counts for the spec of the build in force when it happened
 * (App\Support\TalentBuildSpans), at a level inside the bracket, and a figure is left out (null) when fewer than
 * `min_characters` characters are behind it.
 */
class SpecReality
{
    private const float MS_AN_HOUR = 3_600_000.0;

    public function __construct(private readonly TalentSpecs $specs) {}

    /**
     * Most characters first. A figure is keyed by `SpecFigure::value`; `n` is what the figure counts, in the unit of `SpecFigure::n()`.
     *
     * @return list<array{class: string, class_slug: string, name: string, slug: string, characters: int, figures: array<string, array{value: float, n: float}|null>}>
     */
    public function handle(PageScope $scope, LevelBracket $bracket): array
    {
        $min = (int) config('scarlet.min_characters');
        $pages = array_values(array_filter(SpecPages::merge($this->specs->handle($scope, $bracket)), fn (array $page): bool => $page['characters'] >= $min));
        if ($pages === []) {
            return [];
        }

        [$from, $to] = $bracket->range();
        $held = $this->held($scope, $pages, $from, $to);
        $figures = [
            SpecFigure::Pace->value => $this->pace($held, $from, $to, $min),
            ...$this->hourly($held, $from, $to, $min),
            SpecFigure::Damage->value => $this->damage($held, $from, $to, $min),
        ];

        return array_map(function (array $page) use ($figures): array {
            $key = $page['class_slug'].'/'.$page['slug'];

            return [
                'class' => $page['class'],
                'class_slug' => $page['class_slug'],
                'name' => $page['name'],
                'slug' => $page['slug'],
                'characters' => $page['characters'],
                'figures' => array_map(fn (array $byPage): ?array => $byPage[$key] ?? null, $figures),
            ];
        }, $pages);
    }

    /**
     * Every counted build of a character in one of the specs, with the time the next one replaced it, and `page`, the spec page the build's tab belongs to
     * ("class/spec"). Tabs that share a name are one page, so the medians below are taken over all of its rows at once.
     *
     * @param  list<array{class_slug: string, slug: string, tabs: list<int>}>  $pages
     */
    private function held(PageScope $scope, array $pages, int $from, int $to): Builder
    {
        $values = [];
        $bindings = [];
        foreach ($pages as $page) {
            foreach ($page['tabs'] as $tab) {
                $values[] = '(?::text, ?::int, ?::text)';
                array_push($bindings, $page['class_slug'], $tab, $page['class_slug'].'/'.$page['slug']);
            }
        }

        return DB::query()->fromRaw('(values '.implode(', ', $values).') as m(class, tab, page)', $bindings)
            ->join('characters as c', fn (JoinClause $join) => $join->whereRaw('lower(c.class) = m.class'))
            ->joinSub(TalentBuildSpans::snapshots($scope), 'i', fn (JoinClause $join) => $join->on('i.character_id', '=', 'c.id')->on('i.spec_tab_id', '=', 'm.tab'))
            ->whereBetween('i.level', [$from, $to])
            ->selectRaw('i.character_id, i.at, i.until, m.page');
    }

    /** @return array<string, array{value: float, n: float}> */
    private function pace(Builder $held, int $from, int $to, int $min): array
    {
        $rows = TalentBuildSpans::timedLevelUps($held, $from, $to)->groupBy('i.page')
            ->selectRaw('i.page, count(distinct e.character_id) as characters, count(*) as n, percentile_cont(0.5) within group (order by cl.seconds) as median_s')->get();

        $figures = [];
        foreach ($rows as $row) {
            if ((int) $row->characters >= $min) {
                $figures[(string) $row->page] = ['value' => (float) $row->median_s, 'n' => (float) $row->n];
            }
        }

        return $figures;
    }

    /**
     * Deaths an hour and the share of time inside dungeons, from the same played time: AFK time is left out, and the
     * share leaves battlegrounds and arenas out of both sides of it.
     *
     * @return array<string, array<string, array{value: float, n: float}>>
     */
    private function hourly(Builder $held, int $from, int $to, int $min): array
    {
        $inside = InstanceType::inside();
        $open = InstanceType::None->value;
        $played = TalentBuildSpans::events($held, 'play_spans', $from, $to, 'e.level')->groupBy('i.page')->selectRaw(
            'i.page, count(distinct e.character_id) as characters, sum(e.ms - coalesce(e.afk_ms, 0)) as played, '
            .'sum(e.ms - coalesce(e.afk_ms, 0)) filter (where e.instance_type in (?, ?, ?)) as inside, '
            .'sum(e.ms - coalesce(e.afk_ms, 0)) filter (where e.instance_type is null or e.instance_type = ?) as open, '
            .'count(distinct e.character_id) filter (where e.instance_type is null or e.instance_type in (?, ?, ?, ?)) as style_characters',
            [...$inside, $open, $open, ...$inside],
        )->get();
        $deaths = TalentBuildSpans::events($held, 'deaths', $from, $to, 'e.level')->groupBy('i.page')->selectRaw('i.page, count(*) as n')->get()->keyBy('page');

        $rates = [];
        $styles = [];
        foreach ($played as $row) {
            $page = (string) $row->page;
            $hours = (float) $row->played / self::MS_AN_HOUR;
            if ((int) $row->characters >= $min && $hours > 0) {
                $rates[$page] = ['value' => (int) ($deaths[$page]->n ?? 0) / $hours, 'n' => $hours];
            }
            $time = (float) $row->inside + (float) $row->open;
            if ((int) $row->style_characters >= $min && $time > 0) {
                $styles[$page] = ['value' => (float) $row->inside / $time, 'n' => $time / self::MS_AN_HOUR];
            }
        }

        return [SpecFigure::Deaths->value => $rates, SpecFigure::PlayStyle->value => $styles];
    }

    /**
     * The median of damage over fight seconds across the damage rows of every place but battlegrounds and arenas; a
     * row stored before its place was kept has none and counts.
     *
     * @return array<string, array{value: float, n: float}>
     */
    private function damage(Builder $held, int $from, int $to, int $min): array
    {
        $rows = TalentBuildSpans::events($held, 'meter_totals', $from, $to, 'e.level')->where('e.meter', Meter::Damage->value)->where('e.fight_ms', '>', 0)
            ->where(fn (Builder $place) => $place->whereNull('e.place')->orWhere('e.place', '<>', MeterPlace::Battleground->value))->groupBy('i.page')
            ->selectRaw('i.page, count(distinct e.character_id) as characters, sum(e.fights) as n, percentile_cont(0.5) within group (order by e.total * 1000.0 / e.fight_ms) as median')->get();

        $figures = [];
        foreach ($rows as $row) {
            if ((int) $row->characters >= $min) {
                $figures[(string) $row->page] = ['value' => (float) $row->median, 'n' => (float) $row->n];
            }
        }

        return $figures;
    }
}
