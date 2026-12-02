<x-layouts.sc :styles="['resources/css/dungeons.css']" :title="$d['name'].': runs, clear times, bosses and loot'" :description="$d['sub'].' Clear times, bosses, loot and kill places in '.$d['name'].' in WoW Forever.'" current="dungeons" :card="$card">
<div class="wrap">
  <x-page-head :title="$d['name']" :rule="false" :wrap="(bool) $d['wingsNav']">
    <x-slot:sub>{{ $d['sub'] }} <a href="/dungeons">All dungeons</a></x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$d['filters']" />@if ($d['wingsNav'])<x-seg label="Wing" :items="$d['wingsNav']" />@endif</x-slot:filters>
  </x-page-head>
  <x-tally :items="$d['figures']" />
  <x-sheet class="dg-sheet">
    @if ($d['floors'] || $d['places']['kills'] > 0)
    <x-module span="w12" :first="true" :last="true" class="floors dg-hero" id="h-map" heading="Map" :hideHeading="true" data-dungeon-replay data-dungeon="{{ $d['name'] }}" data-places="{{ $d['places']['url'] }}">
      @if ($d['floors'])
      <noscript><style>.floors .sc-seg { display: none; } .floors .floor[hidden] { display: grid; }</style></noscript>
      <div class="dg-bar">
        <div class="dg-live" data-live hidden>
          <i class="dg-dot" aria-hidden="true"></i>
          <span class="dg-clock" data-live-clock>00:00</span>
          <span class="dg-status" data-live-status aria-live="off"></span>
          <span class="dg-chip" data-live-kills></span>
          <span class="dg-chip" data-live-bosses></span>
        </div>
        <div class="dg-ctl">
          <button type="button" class="dg-btn" data-focus aria-pressed="false" hidden>Follow run</button>
          @if (count($d['floors']) > 1)
          <x-seg label="Floor" buttons :items="array_map(fn (array $floor, int $n): array => ['label' => $floor['label'], 'on' => $n === 0, 'data' => ['floor' => $n]], $d['floors'], array_keys($d['floors']))" />
          @endif
        </div>
      </div>
      <div class="dg-stage">
        <div class="dg-main">
          @foreach ($d['floors'] as $n => $floor)
          <figure class="floor" data-floor="{{ $n }}"@if ($floor['across']) data-across="{{ $floor['across'] }}"@endif @if ($n > 0) hidden @endif>
            <div class="floor-map"><img src="{{ $floor['src'] }}" width="{{ $floor['width'] }}" height="{{ $floor['height'] }}" alt="Map of {{ $floor['label'] }}" loading="{{ $n > 0 ? 'lazy' : 'eager' }}" decoding="async">
              @foreach ($floor['bosses'] as $b => $boss)
              <span class="floor-pin" style="left:{{ $boss['left'] }}%;top:{{ $boss['top'] }}%" title="{{ $boss['label'] }}" aria-hidden="true">{{ $b + 1 }}</span>
              @endforeach
            </div>
            @if ($floor['bosses'])
            <ol class="floor-bosses" aria-label="Bosses on {{ $floor['label'] }}">
              @foreach ($floor['bosses'] as $boss)
              <li>@if ($boss['href'])<a href="{{ $boss['href'] }}">{{ $boss['label'] }}</a>@else{{ $boss['label'] }}@endif</li>
              @endforeach
            </ol>
            @endif
            <x-floor-credit :floor="$floor" />
          </figure>
          @endforeach
        </div>
        <aside class="dg-rail" aria-label="Boss progression" data-rail hidden></aside>
      </div>
      <div class="dg-scrub" data-scrub hidden>
        <button type="button" class="dg-btn" data-play aria-label="Pause">Pause</button>
        <button type="button" class="dg-btn" data-restart aria-label="Replay from the start">↺</button>
        <button type="button" class="dg-btn" data-speed aria-label="Speed 1×">1×</button>
        <div class="dg-timeline">
          <div class="dg-fill" data-fill></div>
          <div class="dg-miles" data-miles></div>
          <input type="range" min="0" max="1000" step="1" value="0" data-slider aria-label="Run time" aria-valuetext="0%">
        </div>
        <span class="dg-time" data-time>00:00 / 00:00</span>
      </div>
      @endif
      <div class="dg-layers">
        @if ($d['places']['kills'] > 0)
        <label class="dg-toggle k"><input type="checkbox" data-layer="kills" checked><i aria-hidden="true"></i>Kills</label>
        <label class="dg-toggle r"><input type="checkbox" data-layer="route" checked><i aria-hidden="true"></i>Route</label>
        <label class="dg-toggle w"><input type="checkbox" data-layer="wipes" checked><i aria-hidden="true"></i>Wipes</label>
        <select data-places-creature aria-label="Creature">
          <option value="">All creatures</option>
          @foreach ($d['places']['creatures'] as $creature)
          <option value="{{ $creature['id'] }}">{{ $creature['name'] }} ({{ number_format($creature['kills']) }})</option>
          @endforeach
        </select>
        @endif
        <span class="mut" data-places-status></span>
      </div>
      @if ($d['unplaced'])
      <x-note>No kill place recorded yet for:
        @foreach ($d['unplaced'] as $boss)@if ($boss['href'])<a href="{{ $boss['href'] }}">{{ $boss['label'] }}</a>@else{{ $boss['label'] }}@endif{{ $loop->last ? '.' : ',' }}
        @endforeach
      </x-note>
      @endif
      @if ($d['places']['kills'] > 0)
      <figure class="floor-plot" hidden>
        <h3>Kill places off the pictures</h3>
        <canvas role="img" aria-label="Kill places of {{ $d['name'] }} in yards east and south of the map's corner"></canvas>
      </figure>
      @endif
    </x-module>
    @endif
  </x-sheet>
  <div class="dg-tabs" data-dungeon-tabs>
    <noscript><style>.dg-tabs > .sc-tabs { display: none; }</style></noscript>
    <div class="sc-tabs" role="tablist" aria-label="Dungeon details">
      <button type="button" role="tab" id="tab-h-b" aria-controls="h-b" aria-selected="true" class="on"><span>Bosses</span>@if ($d['bosses'])<b class="dg-count" aria-hidden="true">{{ count($d['bosses']) }}</b>@endif</button>
      <button type="button" role="tab" id="tab-h-t" aria-controls="h-t" aria-selected="false" tabindex="-1">Pace &amp; wings</button>
      <button type="button" role="tab" id="tab-h-c" aria-controls="h-c" aria-selected="false" tabindex="-1">Creatures &amp; deadliest</button>
      <button type="button" role="tab" id="tab-h-l" aria-controls="h-l" aria-selected="false" tabindex="-1">Loot</button>
    </div>
    <x-sheet id="h-b" role="tabpanel" aria-labelledby="tab-h-b">
      <x-module span="w12" :first="true" :last="true" id="h-boss" heading="Bosses" :hideHeading="true">
        @if ($d['bosses'])
        <x-table :rows="$d['bosses']" :columns="[['label' => 'Boss'], ['label' => 'At', 'numeric' => true], ['label' => 'Kills', 'numeric' => true], ['label' => 'Characters', 'numeric' => true], ['label' => 'Kill rate', 'numeric' => true], ['label' => 'Wipes', 'numeric' => true], ['label' => 'Median fight', 'numeric' => true], ['label' => 'Loot']]" />
        <p class="note">At is the middle time from entering to the kill. A kill or wipe counts once however many players of the group uploaded it. Drop rates are over the kills of every ruleset.</p>
        @else
        <x-note>No bosses recorded yet.</x-note>
        @endif
      </x-module>
    </x-sheet>
    <x-sheet id="h-t" role="tabpanel" aria-labelledby="tab-h-t">
      <x-module span="w7" :first="true" id="h-times" heading="Clear times">
        @if ($d['times'])
        <x-plot id="clear-times" label="Runs of {{ $d['name'] }} by the time from entering to leaving" :spec="$d['times']" />
        <p class="note">Each bar is {{ $d['step'] }} minutes of time inside. The last bar holds every longer run.</p>
        @else
        <x-note>No runs recorded yet.</x-note>
        @endif
      </x-module>
      <x-module span="w5" :last="true" id="h-d" heading="Runs a day">
        @if ($d['perDay'])
        <x-plot id="runs-a-day" label="Runs of {{ $d['name'] }} started each day of the last eight weeks" :spec="$d['perDay']" />
        @else
        <x-note>No runs recorded yet.</x-note>
        @endif
      </x-module>
      @if ($d['wings'])
      <x-module span="w12" :first="true" :last="true" id="h-w" heading="Wings">
        <div data-wing-rows>
          <x-table :rows="$d['wings']" :columns="[['label' => 'Wing'], ['label' => 'Runs', 'numeric' => true], ['label' => 'Characters', 'numeric' => true], ['label' => 'Median time', 'numeric' => true]]" style="margin-top:1.1rem" />
        </div>
      </x-module>
      @endif
    </x-sheet>
    <x-sheet id="h-c" role="tabpanel" aria-labelledby="tab-h-c">
      <x-module span="w7" :first="true" id="h-creatures" heading="Creatures">
        @if ($d['creatures'])
        @if ($d['hasCritters'])
        <label class="dg-check" data-critter-toggle hidden><input type="checkbox" checked> Hide critters</label>
        @endif
        <x-table :rows="$d['creatures']" :columns="[['label' => 'Creature'], ['label' => 'Level'], ['label' => 'Kind'], ['label' => 'Kills', 'numeric' => true], ['label' => 'Seen', 'numeric' => true], ['label' => 'Looted', 'numeric' => true]]" style="margin-top:1.1rem" />
        @else
        <x-note>No creatures recorded here yet.</x-note>
        @endif
      </x-module>
      <x-module span="w5" :last="true" id="h-k" heading="Deadliest here">
        @if ($d['killers'])
        <x-rank :rows="$d['killers']" />
        @else
        <x-note>No deaths recorded here yet.</x-note>
        @endif
      </x-module>
    </x-sheet>
    <x-sheet id="h-l" role="tabpanel" aria-labelledby="tab-h-l">
      <x-module span="w12" :first="true" :last="true" id="h-loot" heading="Loot" :hideHeading="true">
        @if ($d['loot']['rows'])
        <x-table :rows="$d['loot']['rows']" :columns="[['label' => 'Item'], ['label' => 'Dropped', 'numeric' => true], ['label' => 'Best source']]" />
        <p class="note">Loot covers every ruleset. <a href="{{ $d['loot']['href'] }}">{{ $d['loot']['label'] }}</a></p>
        @else
        <x-note>No loot recorded here yet.</x-note>
        @endif
      </x-module>
    </x-sheet>
  </div>
</div>
</x-layouts.sc>
