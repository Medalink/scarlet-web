<?php

namespace App\View\Pages;

use App\View\Format;

/** The data of the world map page for one character or a viewer's own characters, from App\Actions\Public\PersonalMapPage. */
final class PersonalMap
{
    public const string TRAVEL_ALL = 'all';

    public const string TRAVEL_FOOT = 'foot';

    public const string TRAVEL_MOUNTED = 'mounted';

    /**
     * @param  array{name: string|null, fit: array{0: float, 1: float, 2: float, 3: float}|null, empty: bool, zones: list<array<string, mixed>>, own: list<string>}  $r
     * @param  int|null  $zone  the uiMapID of the zone the map opens on
     * @param  MapPlacesLinks|null  $places  set when the viewer's ranked places are on the map: the addresses of its zone rows and of the Whose map switch keep them
     * @param  list<array{kind: string, label: string, u: float, v: float}>  $marks  the numbered pins of those places
     * @return array<string, mixed>
     */
    public static function data(array $r, ?int $zone = null, ?MapPlacesLinks $places = null, array $marks = []): array
    {
        $name = $r['name'];
        $href = $places === null
            ? fn (?int $id): string => '/map?'.http_build_query(array_filter(['character' => $name, 'scope' => $name === null ? 'mine' : null, 'zone' => $id]))
            : fn (?int $id): string => $places->zone($id);
        $list = MapPage::zoneList($r['zones'], $zone, $href);
        $trails = '/map/trails?'.http_build_query($name === null ? ['scope' => 'mine'] : ['character' => $name]);
        $whose = $name === null ? 'your characters' : Format::characterName($name);

        return [
            'map' => MapSpec::trails($trails, $r['zones'], $list['opened'] ?? $r['fit'], ['readout' => MapPage::READOUT, 'lookSwitch' => MapPage::LOOK, 'sheetList' => true, 'zonePage' => MapPage::ZONE_PAGE], $marks),
            'title' => $name === null ? 'Your characters' : Format::characterName($name),
            'layers' => null,
            'rulesets' => null,
            'rulesetPick' => null,
            'rulesetSelected' => null,
            'empty' => $r['empty'] ? 'No paths or flights are recorded for '.$whose.' yet.' : null,
            'line' => Format::line('World', ', move the pointer over a zone for its totals.'),
            'zonesList' => $list['rows'],
            'whose' => MapWhose::of($r['own'], $name, $name === null, $list['opened'], $places),
            'places' => null,
            'personal' => [
                'travel' => array_map(fn (array $item): array => ['label' => $item[1], 'on' => $item[0] === self::TRAVEL_ALL, 'data' => ['map-travel' => $item[0], 'map-for' => MapPage::CANVAS]], [
                    [self::TRAVEL_ALL, 'All travel'], [self::TRAVEL_FOOT, 'On foot'], [self::TRAVEL_MOUNTED, 'Mounted'],
                ]),
                'flights' => [['label' => 'Flight paths', 'on' => true, 'data' => ['map-flights' => 'on', 'map-for' => MapPage::CANVAS]]],
            ],
            'world' => $list['world'],
            'zonePage' => $list['zonePage'],
            'layerWord' => 'paths',
        ];
    }
}
