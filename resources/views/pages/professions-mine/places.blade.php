@php($p = $d['places'])
<x-module span="w5" :first="true" id="h-places" :heading="$p['heading']">
  <x-slot:controls><x-seg label="Rank places by" :items="$p['sorts']" /></x-slot:controls>
  @if ($p['dots'])
  <p class="keys"><span><i @class(['on' => $p['dots'] === App\Support\PriceBasis::Then])></i>At the time</span><span><i @class(['on' => $p['dots'] === App\Support\PriceBasis::Now])></i>Current</span></p>
  @endif
  <ol class="places-list">@foreach ($p['rows'] as $row)
    <x-place-row :row="$row" :open="$row['href']" :anchor="true" />@endforeach
  </ol>
  <div class="pager"><span>{{ $p['pager']['line'] }}</span>@if ($p['pager']['previous'])<a href="{{ $p['pager']['previous'] }}">Previous</a>@endif @if ($p['pager']['next'])<a href="{{ $p['pager']['next'] }}">Next</a>@endif</div>
</x-module>
<x-module span="w7" :last="true" id="h-map" :heading="count($p['rows']) === 1 ? 'Where the place is' : 'Where the '.count($p['rows']).' places are'">
  <div class="mapbox" style="aspect-ratio:3/2"><x-world-canvas id="where" :label="$p['label']" :spec="$p['map']" /></div>
</x-module>
