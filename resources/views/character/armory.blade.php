@php
    $m = $d['armory'];
    $life = $m['life'];
    $ach = $m['achievements'];
    $coll = $m['collections'];
@endphp
@if ($life || $ach)
<x-sheet class="armory mt-10">
  @if ($life)
  <x-module :span="$m['top']['life']['span']" :first="$m['top']['life']['first']" :last="$m['top']['life']['last']" id="h-life" heading="Lifetime record">
    <x-slot:controls><span class="state">{{ $life['state'] }}</span></x-slot:controls>
    <div class="scroll-x"><table class="data lifetime" style="margin-top:1.1rem">
      <thead><tr><th></th><th class="n">Blizzard<br><small>whole life</small></th><th class="n">Scarlet @if ($life['since'] !== '')<br><small>{{ $life['since'] }}</small>@endif</th></tr></thead>
      <tbody>
        @foreach ($life['rows'] as $row)
        <tr><td>{{ $row['name'] }}</td><td class="n">{{ $row['blizzard'] }}</td><td class="n">{{ $row['scarlet'] }}</td></tr>
        @endforeach
      </tbody>
    </table></div>
    @if ($life['readout'])<p class="readout">Scarlet first saw {{ $head['name'] }} at <b>level {{ $life['readout']['level'] }}</b> on {{ $life['readout']['at'] }}.</p>@endif
  </x-module>
  @endif
  @if ($ach)
  <x-module :span="$m['top']['achievements']['span']" :first="$m['top']['achievements']['first']" :last="$m['top']['achievements']['last']" id="h-ach" heading="Achievements">
    <x-slot:controls><span class="state">Blizzard</span></x-slot:controls>
    <p class="big">{{ $ach['figure'] }}<small>{{ $ach['of'] }}</small></p>
    @if ($ach['recent'] !== [])
    <ul class="dated" style="margin-top:1.1rem">
      @foreach ($ach['recent'] as $row)<li>{{ $row['at'] }}<span>{{ $row['name'] }}</span></li>@endforeach
    </ul>
    @endif
  </x-module>
  @endif
</x-sheet>
@endif
@if ($m['professions'] || $m['reputations'] || $coll)
<x-sheet :class="$life || $ach ? 'armory mt-0' : 'armory mt-10'">
  @if ($m['professions'])
  <x-module :span="$m['bottom']['professions']['span']" :first="$m['bottom']['professions']['first']" :last="$m['bottom']['professions']['last']" id="h-prof" heading="Professions">
    <x-slot:controls><span class="state">Blizzard</span></x-slot:controls>
    <x-table :rows="$m['professions']['rows']" :columns="$m['professions']['columns']" style="margin-top:1.1rem" />
  </x-module>
  @endif
  @if ($m['reputations'])
  <x-module :span="$m['bottom']['reputations']['span']" :first="$m['bottom']['reputations']['first']" :last="$m['bottom']['reputations']['last']" id="h-rep" heading="Reputations">
    <x-slot:controls><span class="state">Blizzard</span></x-slot:controls>
    <ul class="rep">
      @foreach ($m['reputations'] as $rep)
      <li><span class="who">{{ $rep['who'] }}</span><span class="val">{{ $rep['tier'] }}@if ($rep['progress'])<small>{{ $rep['progress'] }}</small>@endif</span>@if ($rep['share'] !== null)<span class="track"><i style="width:{{ $rep['share'] }}%"></i></span>@endif</li>
      @endforeach
    </ul>
  </x-module>
  @endif
  @if ($coll)
  <x-module :span="$m['bottom']['collections']['span']" :first="$m['bottom']['collections']['first']" :last="$m['bottom']['collections']['last']" id="h-coll" heading="Collections">
    <x-slot:controls><span class="state">Blizzard</span></x-slot:controls>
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
