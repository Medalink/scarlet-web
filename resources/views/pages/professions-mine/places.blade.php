@php($p = $d['places'])
<x-module span="w5" :first="true" id="h-places" :heading="$p['heading']">
  <x-slot:controls><x-seg label="Rank places by" :items="$p['sorts']" /></x-slot:controls>
  <ol class="places-list">@foreach ($p['rows'] as $row)
    <li id="place-{{ $row['rank'] }}"><span class="no">{{ $row['rank'] }}</span><span class="where">{{ $row['name'] }} <small>{{ $row['coords'] }}</small></span><span class="rate">@if ($row['rate']){{ $row['rate'] }}<small>an hour</small>@else<small>no rate</small>@endif</span><span class="facts">{{ $row['hours'] }}, {{ $row['worth'] }}, {{ $row['nodes'] }} · <a href="{{ $row['href'] }}">Open in map</a></span><span class="track"><i style="width:{{ round($row['share'], 1) }}%"></i></span></li>@endforeach
  </ol>
  <div class="pager"><span>{{ $p['pager']['line'] }}</span>@if ($p['pager']['previous'])<a href="{{ $p['pager']['previous'] }}">Previous</a>@endif @if ($p['pager']['next'])<a href="{{ $p['pager']['next'] }}">Next</a>@endif</div>
</x-module>
<x-module span="w7" :last="true" id="h-map" :heading="count($p['rows']) === 1 ? 'Where the place is' : 'Where the '.count($p['rows']).' places are'">
  <div class="mapbox" style="aspect-ratio:3/2"><x-world-canvas id="where" :label="$p['label']" :spec="$p['map']" /></div>
</x-module>
