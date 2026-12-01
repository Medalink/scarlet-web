<x-layouts.sc :title="$d['title'].' · '.$d['who'].' · Scarlet'" :description="$d['who'].' in '.$d['title'].', '.App\View\Dates::text($d['at']).'.'" :canonical="$d['href'].'/runs/'.$d['at']->timestamp" :index="false">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub><a href="{{ $d['href'] }}">{{ $d['who'] }}</a>@if ($d['level']), level {{ $d['level'] }}@endif, {{ App\View\Dates::dayTime($d['at']) }}. <a href="{{ $d['dungeonHref'] }}">All runs of {{ $d['title'] }}</a></x-slot:sub>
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
      <x-table :rows="$d['splits']" :columns="[['label' => 'Boss'], ['label' => 'This run', 'numeric' => true], ['label' => 'Server median', 'numeric' => true], ['label' => 'Top 10%', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>Time from entering. Median and top 10% are over other runs of this dungeon where enough characters killed the boss.</x-note>
      @else
      <x-note>No boss kills recorded in this run.</x-note>
      @endif
    </x-module>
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
        <figcaption>@if ($floor['credit'])Map drawn by {{ $floor['credit'] }} for <a href="https://github.com/openmap-world/openmap" rel="noopener">OpenMap</a>.@else Map art © Blizzard Entertainment. Map by <a href="https://github.com/openmap-world/openmap" rel="noopener">OpenMap</a>.@endif</figcaption>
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
  </x-sheet>
</div>
</x-layouts.sc>
