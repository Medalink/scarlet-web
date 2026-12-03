<?php

namespace App\View\Character;

use App\Models\Character;
use App\Support\ClassPage\Callout;
use App\Support\ClassPage\ClassIcons;
use App\Support\ClassPage\ClassPage;
use App\Support\Scene;
use App\Support\SceneArt;
use App\View\Dates;
use App\View\Format;
use App\View\Pages\FeatsPage;
use App\View\Pages\FightRows;
use App\View\Pages\ImportedHistoryPage;
use Illuminate\Support\Str;

/** The data of /c/{name} (design/final/character-web.html) from the bundle of App\Actions\Public\ShowCharacter. */
final class Page
{
    private const int TREE_POINTS = 31;

    /**
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    public static function data(array $bundle, bool $asVisitor, ?int $viewerAccountId): array
    {
        $r = $bundle['overview'];
        /** @var Character $character */
        $character = $r['character'];
        /** @var ClassPage|null $class */
        $class = $bundle['class'];
        $feats = FeatsSection::data($bundle['feats'], $character, $r['owner']);
        $summary = $bundle['feats']['character'] + ['max' => FeatsPage::scoreMax()];
        $armory = $bundle['armory'];
        $head = Head::data($r, $summary, $armory, $bundle['history']['lifetime'] ?? []);
        $first = $head['first'];
        $className = Format::className($character->class);
        $base = '/c/'.rawurlencode($character->name);
        $sessions = $bundle['sessions'];
        $class = self::classSection($class, $bundle['grounded'], $r);
        $battlegrounds = Chapters::battlegrounds($bundle['battlegrounds']);
        $levelling = Chapters::levelling($r, $first);
        $loot = Chapters::loot($r);
        $gear = Gear::data($bundle['gear'], $bundle['stats'], $head['name'], $character->level, $character->race, $character->class, $armory['durability'] ?? []);
        $time = PlayTime::data($r['playBuckets'], $bundle['splits'], $character, $bundle['everyone'], $first);

        $history = $bundle['history'] === null ? null : History::character($bundle['history'], (bool) $r['economy']);
        $history = $history !== null && ($history['lifetime'] !== [] || $history['statistics'] !== [] || $history['count'] > 0) ? $history : null;

        $sections = array_filter([
            'gear' => $gear === null ? null : 'Gear',
            'overview' => 'Overview',
            'history' => $history === null ? null : 'History',
            'feats' => $feats === null ? null : 'Feats',
            'sessions' => $sessions === null ? null : 'Sessions',
            'class' => $className === '' || $class['page'] === null ? null : $className,
            'levelling' => $levelling === null ? null : 'Levelling',
            'combat' => 'Combat',
            'loot' => $loot === null ? null : 'Loot',
            'time' => $time === null ? null : 'Play time',
        ]);

        return [
            'id' => $character->id,
            'owner' => $r['owner'],
            'ownerSeesVisitorView' => $asVisitor && $viewerAccountId !== null && $character->account_id === $viewerAccountId,
            'path' => $base,
            'playerPath' => $bundle['player'] ? FightRows::playerPath($character->name) : null,
            'title' => $head['name'].', '.mb_strtolower(Format::character($character->level, $character->race, $character->class)).' · Scarlet',
            'description' => Dates::plain($head['line']).'. Recorded by Scarlet in WoW Forever.',
            'head' => $head,
            'claim' => $character->account_id === null && ! $r['owner'],
            'sections' => $sections,
            'overview' => Overview::data($bundle['rates'], $bundle['peers'], $bundle['class'], $r, $summary, $first),
            'goals' => Goals::data($bundle['goals'], $character, $armory),
            'armory' => $armory === null ? null : Armory::data($armory),
            'history' => $history,
            'gear' => $gear,
            'feats' => $feats,
            'sessions' => $sessions,
            'class' => $class,
            'className' => $className,
            'levelling' => $levelling,
            'combat' => Chapters::combat($r, $first, $base),
            'battlegrounds' => $battlegrounds,
            'loot' => $loot,
            'time' => $time,
            'imported' => $bundle['imported'] === null ? null : ImportedHistoryPage::character($bundle['imported']),
        ];
    }

    /**
     * @param  list<Callout>  $grounded
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private static function classSection(?ClassPage $class, array $grounded, array $r): array
    {
        $tabs = [];
        foreach ($r['talents']['groups'] ?? [] as $group) {
            if ((int) $group['group'] === (int) $r['talents']['active']) {
                $tabs = $group['tabs'];
            }
        }
        $build = null;
        $best = null;
        foreach ($tabs as $tab) {
            $best = $best === null || $tab['spent'] > $best['spent'] ? $tab : $best;
        }
        if ($best !== null && $best['spent'] > 0 && $class !== null) {
            $build = '/talents/'.strtolower($class->class->value).'/'.Str::slug($best['name']);
        }

        $scene = $class === null ? null : Scene::tryFrom($class->slug());

        return [
            'page' => $class,
            'grounded' => $grounded,
            'icons' => $class === null ? null : ClassIcons::of($class),
            'scene' => $scene,
            'art' => $scene === null ? null : SceneArt::stage($scene),
            'tabs' => array_map(fn (array $tab): array => ['name' => $tab['name'], 'points' => (int) $tab['spent'], 'share' => round(min(1, $tab['spent'] / self::TREE_POINTS) * 100, 1)], $tabs),
            'build' => $build,
            'level' => (int) $r['character']->level,
        ];
    }
}
