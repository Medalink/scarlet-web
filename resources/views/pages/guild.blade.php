<x-layouts.sc :title="$d['title'].': guild'" :description="$d['description']">
<div class="wrap">
  <x-page-head :title="$d['name']" :single="true">
    <x-slot:sub>@if ($d['faction'] !== null){{ $d['faction'] }} · @endif @if ($d['ruleset'] !== null){{ $d['ruleset'] }} · @endif{{ $d['members'] }} · @if ($d['read'] !== null)Read {{ $d['read'] }}@else Roster not read yet @endif</x-slot:sub>
  </x-page-head>
  @unless ($d['empty'])
  <x-figures :items="$d['figures']" />
  @endunless
  <x-sheet>
    @unless ($d['empty'])
    <x-module span="w12" :first="true" id="h-classes" heading="Members by class">
      <div class="cls-bar"><div class="stack" role="img" aria-label="Members by class">@foreach ($d['classes'] as $class)<i data-class="{{ $class['class'] }}" style="flex-grow:{{ $class['count'] }}"></i>@endforeach</div>
      <ul class="cls-list">@foreach ($d['classes'] as $class)<li data-class="{{ $class['class'] }}"><i aria-hidden="true"></i><b>{{ $class['label'] }}</b><span>{{ $class['count'] }}</span><em>{{ $class['share'] }}</em></li>@endforeach</ul></div>
    </x-module>
    @endunless
    <x-module span="w12" :first="$d['empty']" :last="true" id="h-roster" heading="Roster">
      <x-slot:controls>
        @unless ($d['empty'])<x-pick label="Class" :options="$d['filter']['options']" :selected="$d['filter']['selected']" />@endunless
      </x-slot:controls>
      @if ($d['empty'])
        <p class="note">{{ $d['read'] === null ? 'No roster has been read for this guild yet.' : 'This guild has no members to list.' }}</p>
      @elseif ($d['rows'] === [])
        <p class="note">No member of this guild matches.</p>
      @else
      <div class="scroll-x"><table class="data roster" style="margin-top:1.1rem">
        <thead><tr>@foreach ($d['columns'] as $column)<th @class(['n' => $column['numeric'], $column['class']])@if ($column['sort'] !== null) aria-sort="{{ $column['sort'] }}"@endif><a href="{{ $column['href'] }}"@if ($column['on']) aria-current="true"@endif>{{ $column['label'] }}</a></th>@endforeach</tr></thead>
        <tbody>@foreach ($d['rows'] as $row)<tr @class(['lo' => $row['low']])@if ($row['class'] !== null) data-class="{{ $row['class'] }}"@endif><td><i class="dotc" aria-hidden="true"></i><a href="{{ $row['href'] }}">{{ $row['name'] }}</a>@if ($row['scarlet'])<span class="tag">Scarlet</span>@endif</td><td class="n">{{ $row['level'] }}</td><td class="cls">{{ $row['className'] }}</td><td class="race">{{ $row['race'] }}</td><td>{{ $row['rank'] }}</td></tr>@endforeach</tbody>
      </table></div>
      <p class="roster-pager"><span>{{ $d['pager']['line'] }}</span>@if ($d['pager']['previous'])<a href="{{ $d['pager']['previous'] }}" rel="prev">Previous</a>@endif @if ($d['pager']['next'])<a href="{{ $d['pager']['next'] }}" rel="next">Next</a>@endif</p>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
