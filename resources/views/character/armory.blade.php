@php
    $m = $d['armory'];
    $ach = $m['achievements'];
    $coll = $m['collections'];
@endphp
@if ($ach || $coll)
<x-sheet class="armory mt-10">
  @if ($ach)
  <x-module :span="$m['spans']['achievements']['span']" :first="$m['spans']['achievements']['first']" :last="$m['spans']['achievements']['last']" id="h-ach" heading="Achievements">
    <p class="big">{{ $ach['figure'] }}<small>{{ $ach['of'] }}</small></p>
  </x-module>
  @endif
  @if ($coll)
  <x-module :span="$m['spans']['collections']['span']" :first="$m['spans']['collections']['first']" :last="$m['spans']['collections']['last']" id="h-coll" heading="Collections">
    @if ($coll['counts'] !== [])
    <dl class="pair">@foreach ($coll['counts'] as $count)<div><dt>{{ $count['label'] }}</dt><dd>{{ $count['value'] }}</dd></div>@endforeach</dl>
    @endif
    @if ($coll['titles'])
    <h3>Titles</h3>
    <p class="titles-line">{{ $coll['titles'] }}@if ($coll['wearing']), wearing <b>{{ $coll['wearing'] }}</b>@endif</p>
    @endif
  </x-module>
  @endif
</x-sheet>
@endif
