<x-layouts.sc :styles="['resources/css/dungeons.css']" :title="$d['name'].': runs, clear times, bosses and loot'" :description="$d['sub'].' Clear times, bosses, loot and kill places in '.$d['name'].' in WoW Forever.'" current="dungeons" :card="$card">
<div class="wrap">
  <x-page-head :title="$d['name']" :rule="false">
    <x-slot:sub>{{ $d['sub'] }} <a href="/dungeons">All dungeons</a></x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$d['filters']" /></x-slot:filters>
  </x-page-head>
  <x-tally :items="$d['figures']" />
  <x-sheet>
    <x-module span="w7" :first="true" id="h-t" heading="Clear times">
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
    <x-module span="w12" :first="true" :last="true" id="h-b" heading="Bosses">
      @if ($d['bosses'])
      <x-table :rows="$d['bosses']" :columns="[['label' => 'Boss'], ['label' => 'Kills', 'numeric' => true], ['label' => 'Characters', 'numeric' => true], ['label' => 'Kill rate', 'numeric' => true], ['label' => 'Wipes', 'numeric' => true], ['label' => 'Median fight', 'numeric' => true], ['label' => 'Loot']]" style="margin-top:1.1rem" />
      <p class="note">A kill or wipe counts once however many players of the group uploaded it. Drop rates are over the kills of every ruleset.</p>
      @else
      <x-note>No bosses recorded yet.</x-note>
      @endif
    </x-module>
    @if ($d['wings'])
    <x-module span="w12" :first="true" :last="true" id="h-w" heading="Wings">
      <x-table :rows="$d['wings']" :columns="[['label' => 'Wing'], ['label' => 'Runs', 'numeric' => true], ['label' => 'Characters', 'numeric' => true], ['label' => 'Median time', 'numeric' => true]]" style="margin-top:1.1rem" />
    </x-module>
    @endif
    @if ($d['floors'] || $d['places']['kills'] > 0)
    <x-module span="w12" :first="true" :last="true" class="floors" id="h-map" heading="Map" :data-places="$d['places']['kills'] > 0 ? $d['places']['url'] : null">
      @if (count($d['floors']) > 1)
      <noscript><style>.floors .sc-seg { display: none; } .floors .floor[hidden] { display: grid; }</style></noscript>
      <x-slot:controls><x-seg label="Floor" buttons :items="array_map(fn (array $floor, int $n): array => ['label' => $floor['label'], 'on' => $n === 0, 'data' => ['floor' => $n]], $d['floors'], array_keys($d['floors']))" /></x-slot:controls>
      @endif
      @if ($d['places']['kills'] > 0)
      <div class="layer">
        <label><input type="checkbox" data-places-toggle checked> Kill places</label>
        <select data-places-creature aria-label="Creature">
          <option value="">All creatures</option>
          @foreach ($d['places']['creatures'] as $creature)
          <option value="{{ $creature['id'] }}">{{ $creature['name'] }} ({{ number_format($creature['kills']) }})</option>
          @endforeach
        </select>
        <span class="mut" data-places-status aria-live="polite"></span>
      </div>
      @endif
      @foreach ($d['floors'] as $n => $floor)
      <figure class="floor" data-floor="{{ $n }}"@if ($n > 0) hidden @endif>
        <div class="floor-map"><img src="{{ $floor['src'] }}" width="{{ $floor['width'] }}" height="{{ $floor['height'] }}" alt="Map of {{ $floor['label'] }}" loading="{{ $n > 0 ? 'lazy' : 'eager' }}" decoding="async">
          @if ($floor['across'] && $d['places']['kills'] > 0)
          <canvas class="floor-dots" data-floor="{{ $n }}" data-across="{{ $floor['across'] }}" aria-hidden="true"></canvas>
          @endif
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
    <x-module span="w12" :first="true" :last="true" id="h-l" heading="Loot">
      @if ($d['loot']['rows'])
      <x-table :rows="$d['loot']['rows']" :columns="[['label' => 'Item'], ['label' => 'Dropped', 'numeric' => true], ['label' => 'Best source']]" style="margin-top:1.1rem" />
      <p class="note">Loot covers every ruleset. <a href="{{ $d['loot']['href'] }}">{{ $d['loot']['label'] }}</a></p>
      @else
      <x-note>No loot recorded here yet.</x-note>
      @endif
    </x-module>
    <x-module span="w7" :first="true" id="h-c" heading="Creatures">
      @if ($d['creatures'])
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
</div>
</x-layouts.sc>
