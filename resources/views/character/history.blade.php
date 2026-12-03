@php($h = $d['history'])
<x-sheet id="history" class="armory mt-10">
  @if ($h['lifetime'] !== [])
  <x-module span="w12" :first="true" :last="$h['statistics'] === [] && $h['count'] === 0" id="h-lifetime" heading="Lifetime">
    <dl class="life">
      @foreach ($h['lifetime'] as $row)
      <div><dt>{{ $row['label'] }}</dt><dd>{{ $row['total'] }}</dd>@if ($row['split'])<small>{{ $row['split'] }}</small>@endif</div>
      @endforeach
    </dl>
  </x-module>
  @endif
  @if ($h['statistics'] !== [])
  <x-module span="w12" :first="true" :last="$h['count'] === 0" id="h-stats" heading="Statistics">
    @foreach ($h['statistics'] as $group)
    <details class="stat-group" @if ($loop->first) open @endif>
      <summary>{{ $group['group'] }}<small>{{ count($group['rows']) }}</small></summary>
      <dl class="stats">@foreach ($group['rows'] as $row)<div><dt>{{ $row['name'] }}</dt><dd>{{ $row['value'] }}</dd></div>@endforeach</dl>
    </details>
    @endforeach
  </x-module>
  @endif
  @if ($h['count'] > 0)
  <x-module span="w12" :first="true" :last="true" id="h-history" heading="History">
    @foreach ($h['months'] as $month)
    <h3>{{ $month['month'] }}</h3>
    @include('character.history-items', ['items' => $month['items']])
    @endforeach
    @if ($h['hasOlder'] > 0)
    <details class="older">
      <summary>Show {{ $h['hasOlder'] }} older {{ $h['hasOlder'] === 1 ? 'event' : 'events' }}</summary>
      @foreach ($h['older'] as $month)
      <h3>{{ $month['month'] }}</h3>
      @include('character.history-items', ['items' => $month['items']])
      @endforeach
    </details>
    @endif
  </x-module>
  @endif
</x-sheet>
