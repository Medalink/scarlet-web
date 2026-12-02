<x-layouts.sc :styles="['resources/css/dungeons.css']" :title="$d['title'].' · '.$d['who'].' · Scarlet'" :description="$d['who'].' in '.$d['title'].', '.App\View\Dates::text($d['at']).'.'" :canonical="$d['href'].'/runs/'.$d['at']->timestamp" :index="false">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub><a href="{{ $d['href'] }}">{{ $d['who'] }}</a>@if ($d['level']), level {{ $d['level'] }}@endif, {{ App\View\Dates::dayTime($d['at']) }}. <a href="{{ $d['dungeonHref'] }}">All runs of {{ $d['dungeon'] }}</a></x-slot:sub>
  </x-page-head>
  <x-tally :items="$d['figures']" />
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-strip" heading="Against the server">
      @if ($d['strip']['reason'])
      <x-note>{{ $d['strip']['reason'] }}.</x-note>
      @else
      @foreach ($d['strip']['lines'] as $line)
      <p class="mt-3 text-[17.5px]">{{ $line }}</p>
      @endforeach
      <x-note>{{ $d['strip']['n'] }}: the same dungeon and ruleset, at least as many bosses killed, this run left out.</x-note>
      @endif
    </x-module>
    <x-module span="w12" :first="true" :last="true" id="h-splits" heading="Boss splits">
      @if ($d['splits'])
      <x-table :rows="$d['splits']" :columns="[['label' => 'Boss'], ['label' => 'This run', 'numeric' => true], ['label' => 'Fight', 'numeric' => true], ['label' => 'Wipes', 'numeric' => true], ['label' => 'Server median', 'numeric' => true], ['label' => 'Top 10%', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>This run is the time from entering to the kill. Median and top 10% are over other runs of this dungeon where enough characters killed the boss.</x-note>
      @else
      <x-note>No boss kills or wipes recorded in this run.</x-note>
      @endif
    </x-module>
    @if ($d['combat'])
    <x-module span="w12" :first="true" :last="true" id="h-combat" heading="Run combat">
      <x-table :rows="$d['combat']" :columns="[['label' => 'Meter'], ['label' => 'Total', 'numeric' => true], ['label' => 'Per second', 'numeric' => true], ['label' => 'Best fight', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>From the game's damage meter, over the dungeon fights of the session this run began in.</x-note>
    </x-module>
    @endif
    @if ($d['fights'])
    <x-module span="w12" :first="true" :last="true" id="h-fights" heading="Fights">
      <x-table :rows="$d['fights']['rows']" :columns="$d['fights']['columns']" style="margin-top:1.1rem" />
      <x-note>Every fight in this run that the combat log of this character holds, oldest first. Each links to the fight with all its players.</x-note>
    </x-module>
    @endif
    @if (! $d['floors'] && $d['route'])
    <x-module span="w12" :first="true" :last="true" id="h-route" heading="Route">
      <x-table :rows="$d['route']" :columns="[['label' => 'Step'], ['label' => 'Place'], ['label' => 'Time', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>Subzones in the order first entered, then the bosses killed with their time from entering.</x-note>
    </x-module>
    @endif
    @if ($d['floors'])
    <x-module span="w12" :first="true" :last="true" class="floors" id="h-floors" heading="Floor progression">
      @if (count($d['floors']) > 1)
      <noscript><style>.floors .sc-seg { display: none; } .floors .floor[hidden] { display: grid; }</style></noscript>
      <x-slot:controls><x-seg label="Floor" buttons :items="array_map(fn (array $floor, int $n): array => ['label' => $floor['label'], 'on' => $n === 0, 'data' => ['floor' => $n]], $d['floors'], array_keys($d['floors']))" /></x-slot:controls>
      @endif
      @foreach ($d['floors'] as $n => $floor)
      <figure class="floor" data-floor="{{ $n }}"@if ($n > 0) hidden @endif>
        <div class="floor-map"><img src="{{ $floor['src'] }}" width="{{ $floor['width'] }}" height="{{ $floor['height'] }}" alt="Map of {{ $floor['label'] }}" loading="{{ $n > 0 ? 'lazy' : 'eager' }}" decoding="async">
          @foreach ($floor['pins'] as $pin)
          <span class="floor-pin" style="left:{{ $pin['left'] }}%;top:{{ $pin['top'] }}%" title="{{ $pin['label'] }}" aria-hidden="true">{{ $pin['n'] }}</span>
          @endforeach
        </div>
        <ol class="floor-bosses" aria-label="Kills on {{ $floor['label'] }}">
          @foreach ($floor['pins'] as $pin)
          <li value="{{ $pin['n'] }}">{{ $pin['label'] }}@if ($pin['kills'] > 1) ×{{ $pin['kills'] }}@endif</li>
          @endforeach
        </ol>
        <x-floor-credit :floor="$floor" />
      </figure>
      @endforeach
      <x-note>Numbered in the order the run first killed in each 10-yard spot.</x-note>
    </x-module>
    @endif
    <x-module span="w12" :first="true" :last="true" id="h-deaths" heading="Deaths in this run">
      @if ($d['deaths'])
      <x-table :rows="$d['deaths']" :columns="[['label' => 'Time', 'numeric' => true], ['label' => 'Killed by'], ['label' => 'Where']]" style="margin-top:1.1rem" />
      <x-note>Time from entering. <a href="{{ $d['deathsHref'] }}">All deaths of {{ $d['who'] }}</a></x-note>
      @else
      <x-note>No deaths recorded in this run.</x-note>
      @endif
    </x-module>
    <x-module span="w12" :first="true" :last="true" id="h-shared" heading="Shared run">
      @if ($d['shared']['others'] === 0)
      <x-note>No other Scarlet player's upload of this run found.</x-note>
      @else
      <x-table :rows="$d['shared']['players']" :columns="[['label' => 'Players in this run']]" style="margin-top:1.1rem" />
      <x-note>Matched by the run token the addon logs, or by boss kills within 15 seconds of each other. Players with a private page are named but not linked, and give only boss kill times.</x-note>
      @if ($d['shared']['bosses'])
      <x-table :rows="$d['shared']['bosses']" :columns="[['label' => 'Boss'], ['label' => 'Earliest kill', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>Time from this run's entering, from the earliest upload of each kill.</x-note>
      @endif
      @endif
    </x-module>
    @if ($d['shared']['loot'])
    <x-module span="w12" :first="true" :last="true" id="h-shared-loot" heading="Loot received">
      <x-table :rows="$d['shared']['loot']" :columns="[['label' => 'Player'], ['label' => 'Item'], ['label' => 'Qty', 'numeric' => true], ['label' => 'Value', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>@if ($d['shared']['moreLoot'] > 0){{ $d['shared']['moreLoot'] }} more not shown. @endif Players who show gold and trades. @if ($d['shared']['credit'])Values are the median of <a href="{{ App\Models\Market::SITE }}" rel="noopener">{{ App\Models\Market::CREDIT }}</a> auction prices.@endif</x-note>
    </x-module>
    @endif
    @if ($d['shared']['rolls'])
    <x-module span="w12" :first="true" :last="true" id="h-shared-rolls" heading="Rolls won">
      <x-table :rows="$d['shared']['rolls']" :columns="[['label' => 'Item'], ['label' => 'Won by'], ['label' => 'Roll']]" style="margin-top:1.1rem" />
    </x-module>
    @endif
  </x-sheet>
</div>
</x-layouts.sc>
