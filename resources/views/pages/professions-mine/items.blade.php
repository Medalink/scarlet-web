@php($t = $d['items'])
<x-module :span="$d['detail'] ? 'w7' : 'w12'" :first="true" :last="! $d['detail']" id="h-items" :heading="$d['title']">
  <form class="refine" role="search" action="/professions" method="get">@foreach ($t['kept'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach<label class="vh" for="q">Search items</label><input id="q" name="q" type="search" value="{{ $t['search'] }}" placeholder="Search items" maxlength="60"><button type="submit" class="sc-btn">Search</button></form>
  @if ($t['rows'] === [])
  <x-note>{{ $t['searchNone'] ? 'No item matches "'.$t['search'].'".' : 'No items on record.' }}</x-note>
  @else
  <div class="scroll-x"><table class="data" style="margin-top:1.1rem">
    <thead><tr><th class="rk">#</th>@foreach ($t['columns'] as $column)<th @class(['n' => $column['numeric']])@if ($column['on']) aria-sort="{{ trim($column['arrow']) === '↓' ? 'descending' : 'ascending' }}"@endif><a href="{{ $column['href'] }}"@if ($column['on']) aria-current="true"@endif>{{ $column['label'] }}{{ $column['arrow'] }}</a></th>@if ($loop->first && $t['all'])<th>Profession</th>@endif @endforeach</tr></thead>
    <tbody>@foreach ($t['rows'] as $row)
      <tr @if ($row['selected']) aria-selected="true"@endif><td class="rk">{{ $row['rank'] }}</td>@foreach ($t['columns'] as $column)@php($key = $column['sort'])@if ($key === 'item')<td><a href="{{ $row['href'] }}">{{ $row['name'] }}</a>@if ($row['vendor']) <small class="tag">vendor</small>@endif</td>@if ($t['all'])<td>{{ $row['profession'] }}</td>@endif @else<td class="n">{{ $row[$key] }}</td>@endif @endforeach</tr>@endforeach
    </tbody></table></div>
  <div class="pager"><span>{{ $t['pager']['line'] }}</span>@if ($t['pager']['previous'])<a href="{{ $t['pager']['previous'] }}">Previous</a>@endif @if ($t['pager']['next'])<a href="{{ $t['pager']['next'] }}">Next</a>@endif</div>
  @endif
</x-module>
@if ($d['detail'])
@include('pages.professions-mine.detail')
@endif
