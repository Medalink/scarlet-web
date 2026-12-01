<x-layouts.sc :title="$d['name'].' · Death Replay'" :description="$d['name'].', '.$d['line'].', fell in hardcore. The last hits before the death and where it happened.'" :canonical="$d['canonical']" current="stats">
<div class="wrap pb-20" style="--cls:{{ $d['color'] }}">
  <x-page-head :title="$d['name']" class="text-[color:var(--cls)]">
    <x-slot:sub>{{ $d['line'] }}@if ($d['where']) · {{ $d['where'] }}@endif · <a href="{{ $d['href'] }}">Character page</a></x-slot:sub>
  </x-page-head>
  <x-sc.section-nav class="mt-8" :sections="['death' => 'The death', 'recap' => 'The last hits', 'talents' => 'Talents', 'epitaph' => 'Epitaph']" />
  <x-sheet>
    <h2 class="sect" id="death">The death</h2>
    <x-module span="w7" :first="true" id="h-map" heading="Where it happened">
      @if ($d['map'])
      <div class="mapbox" style="aspect-ratio:16 / 9"><x-world-canvas id="map" label="Where {{ $d['name'] }} died. Drag to move, scroll to zoom." :spec="$d['map']" /></div>
      @else
      <x-note>{{ \App\View\Pages\HardcoreReplayPage::NO_POSITION }}</x-note>
      @endif
    </x-module>
    <x-module span="w5" :last="true" id="h-level" heading="Final level">
      @if ($d['level'] !== null)
      <p class="sc-num sc-num-xl">{{ $d['level'] }}</p>
      @else
      <x-note>{{ \App\View\Pages\HardcoreReplayPage::NOT_RECORDED }}</x-note>
      @endif
    </x-module>

    <h2 class="sect" id="recap">The last hits</h2>
    <x-module span="w12" :first="true" :last="true" id="h-hits" heading="From the oldest hit to the killing blow">
      @if ($d['hits'])
      <x-table :columns="$d['hitColumns']" :rows="$d['hits']" />
      @else
      <x-note>{{ \App\View\Pages\HardcoreReplayPage::NO_HITS }}</x-note>
      @endif
    </x-module>

    <h2 class="sect" id="talents">Talents</h2>
    @forelse ($d['talents'] as $m => $talent)
    <x-class.module :id="'h-t'.$m" :heading="$talent->name" :icon="$talent->icon" :tag="$talent->points.' of '.$talent->max" :blocks="$talent->blocks" :note="$talent->note" :first="$m === 0" :last="$m === count($d['talents']) - 1" :icons="$d['icons']" />
    @empty
    <x-module span="w12" :first="true" :last="true" id="h-no-talents" heading="Talents">
      <x-note>{{ \App\View\Pages\HardcoreReplayPage::NO_TALENTS }}</x-note>
    </x-module>
    @endforelse

    <h2 class="sect" id="epitaph">Epitaph</h2>
    <x-module span="w12" :first="true" :last="true" id="h-epitaph" heading="What the character did">
      <x-sc.tiles :cols="4">
        @foreach ($d['facts'] as [$label, $value])
        <x-sc.tile :label="$label" :value="$value" size="small" />
        @endforeach
      </x-sc.tiles>
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
