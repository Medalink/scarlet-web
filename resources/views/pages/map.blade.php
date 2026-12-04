<x-layouts.sc :title="$d['personal'] ? $d['title'].' on the WoW Forever world map' : 'WoW Forever world map: where characters go and die'" current="map" :description="$d['personal'] ? null : 'Paths, deaths and creatures met on one world map, from what players chose to upload.'" :index="! $d['personal']" :preloads="($d['liveWorker'] ?? null) ? [$d['liveWorker']] : []">
<x-world>
  <x-slot:map>
    <div class="world-map">
      @if ($d['personal'])
      <x-world-canvas id="map" label="Every path {{ $d['title'] }} walked and every flight taken. Drag to move, scroll to zoom." :spec="$d['map']" />
      @else
      <x-world-canvas id="map" label="The world map with heat from recorded {{ $d['layerWord'] }}. Drag to move, scroll to zoom." :spec="$d['map']" />
      @endif
    </div>
  </x-slot:map>
  <aside class="world-side">
    <h1 id="h1">{{ $d['title'] }}</h1>
    <div class="world-ctl">
      @if ($d['whose'])@if ($d['whose']['pick'])<x-pick label="Whose map" :options="$d['whose']['pick']" :selected="$d['whose']['selected']" />@else<x-seg label="Whose map" :items="$d['whose']['items']" />@endif @endif
      @if ($d['personal'])
      <x-seg label="Travel" :buttons="true" :items="$d['personal']['travel']" />
      <x-seg label="Flight paths" :buttons="true" :items="$d['personal']['flights']" />
      <div class="world-history" data-map-history data-map-for="map" hidden>
        <label for="map-history">Trail</label>
        <input id="map-history" type="range" min="0" max="0" value="0" step="1">
        <output for="map-history" class="sc-sub" aria-live="polite"></output>
      </div>
      @else
      <x-seg label="Layer" :buttons="true" :items="$d['layers']" />
      <div class="sc-seg" role="group" aria-label="Timelapse"><button type="button" aria-pressed="false" data-map-lapse data-map-for="map">Timelapse</button></div>
      <div class="world-lapse" id="map-lapse" hidden>
        <button type="button" class="sc-btn quiet" data-lapse-play aria-pressed="false">Play</button>
        <label class="sr-only" for="map-lapse-hour">Hour</label>
        <input id="map-lapse-hour" type="range" min="0" max="23" value="23" step="1" data-lapse-hour>
        <output data-lapse-label class="sc-sub" aria-live="polite"></output>
      </div>
      @endif
      <div class="sc-seg" id="map-look"></div>
      @if ($d['rulesetPick'])<x-pick label="Ruleset" :options="$d['rulesetPick']" :selected="$d['rulesetSelected']" />@elseif ($d['rulesets'])<x-seg label="Ruleset" :items="$d['rulesets']" />@endif
    </div>
    @if ($d['personal'])<x-density-key low="Once" high="Often walked" />@else<x-density-key low="Few" high="Many characters" />@endif
    <x-readout id="map-out" :line="$d['line']" />
    <p class="world-zone"><a id="{{ \App\View\Pages\MapPage::ZONE_PAGE }}" href="{{ $d['zonePage']['href'] ?? '' }}" @if (! $d['zonePage']) hidden @endif>{{ $d['zonePage']['label'] ?? '' }}</a></p>
    @if ($d['empty'])<x-note>{{ $d['empty'] }}</x-note>@endif
    @if ($d['places'])
    @php($p = $d['places'])
    <section class="map-places" aria-labelledby="map-places-h">
      <h2 id="map-places-h">{{ $p['heading'] }}</h2>
      <p class="sub">{{ $p['open'] }}</p>
      <p class="sub"><a href="{{ $p['earnings'] }}">Your professions</a></p>
      <div class="prices" data-map-carry><span class="plabel">Prices</span><x-seg label="Prices" :items="$p['prices']" /></div>
      <div data-map-carry><x-seg label="Rank places by" :items="$p['sorts']" /></div>
      @if ($p['none'])
      <x-note>{{ $p['none'] }}</x-note>
      @else
      @if ($p['dots'])
      <p class="keys"><span><i @class(['on' => $p['dots'] === App\Support\PriceBasis::Then])></i>At the time</span><span><i @class(['on' => $p['dots'] === App\Support\PriceBasis::Now])></i>Current</span></p>
      @endif
      <ol class="places-list">@foreach ($p['rows'] as $row)
        <x-place-row :row="$row" :name-href="$row['href']" />@endforeach
      </ol>
      <div class="pager" data-map-carry><span>{{ $p['pager']['line'] }}</span>@if ($p['pager']['previous'])<a href="{{ $p['pager']['previous'] }}">Previous</a>@endif @if ($p['pager']['next'])<a href="{{ $p['pager']['next'] }}">Next</a>@endif</div>
      @endif
    </section>
    @endif
    <h2>Busiest zones</h2>
    @if ($d['zonesList'])
    <ol class="rank plain world-zones">
      <li><a class="who" href="{{ $d['world']['href'] }}" data-map-sheet="{{ $d['world']['sheet'] }}" data-map-for="map" data-map-world @if ($d['world']['on']) aria-current="true" @endif>World</a></li>
      @foreach ($d['zonesList'] as $row)<li><a class="who" href="{{ $row['href'] }}" data-map-sheet="{{ $row['sheet'] }}" data-map-for="map" @if ($row['on']) aria-current="true" @endif>{{ $row['label'] }}</a><span class="val">{{ $row['value'] }}</span><span class="track"><i style="width:{{ round($row['share'], 1) }}%"></i></span></li>@endforeach
    </ol>
    @else<x-note>No play time recorded yet.</x-note>@endif
  </aside>
</x-world>
</x-layouts.sc>
