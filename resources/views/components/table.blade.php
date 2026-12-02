{{-- A data table. columns: [['label', 'numeric' => true, 'class' => 'rk', 'local' => the label's local wording for
     resources/js/local-time.js, 'href' => a link that sorts by the column, with 'on' => true on the column the rows are sorted by]]. rows: [['class' => 'me', 'cells' => [cell, ...]]].
     A cell is a string or ['text', 'href', 'class', 'tag' => 'HC', 'bar' => '5.2rem', 'dot' => true or a colour, 'characterClass' => 'WARLOCK' to colour the dot,
     'date' => a date from the Dates helper, drawn as it is,
     'lines' => text lines, the first two shown and the rest in a details,
     'rate' => an App\Support\RateEstimate, drawn by x-rate (`'counts' => true` adds its counts), 'icon' => an item icon address, or null for an empty square, drawn before the text,
     'plainTag' => true draws the tag without the red of 'tag',
     'note' => muted words after the text, 'code' => true sets the text as code,
     'stack' => [['class' => 'c-s1', 'count']] with 'width' => '5rem', a bar split into parts drawn before the text].
     A row's 'data' => ['name' => 'value'] becomes data attributes of its tr.
     A row of ['hair' => true] is a hairline across the table.
     A row with 'detail' => ['summary', 'columns', 'rows'] is followed by a row holding a collapsed table of its own. --}}
@props(['columns', 'rows', 'style' => null])
<div class="scroll-x"><table class="data"@if ($style) style="{{ $style }}"@endif>
<thead><tr>@foreach ($columns as $column)<th @class([($column['numeric'] ?? false) ? 'n' : null])@if (! empty($column['on'])) aria-sort="descending"@endif @if (! empty($column['local'])) data-local-label="{{ $column['local'] }}" @endif>@if (! empty($column['hide']))<span class="vh">{{ $column['label'] }}</span>@elseif (! empty($column['href']))<a href="{{ $column['href'] }}"@if (! empty($column['on'])) aria-current="true"@endif>{{ $column['label'] }}{{ ! empty($column['on']) ? ' ↓' : '' }}</a>@else{{ $column['label'] ?? '' }}@endif</th>@endforeach</tr></thead>
<tbody>
@foreach ($rows as $row)
@if (! empty($row['hair']))
<tr class="hair"><td colspan="{{ count($columns) }}"></td></tr>
@continue
@endif
<tr @class([$row['class'] ?? null])@foreach ($row['data'] ?? [] as $name => $value) data-{{ $name }}="{{ $value }}"@endforeach>@foreach ($row['cells'] as $i => $cell)@php($cell = is_array($cell) ? $cell : ['text' => $cell])<td @class([($columns[$i]['numeric'] ?? false) ? 'n' : null, $columns[$i]['class'] ?? null])@if (! empty($cell['characterClass'])) data-class="{{ $cell['characterClass'] }}"@endif>@if (! empty($cell['dot']))<i class="dotc"@if (is_string($cell['dot'])) style="background:{{ $cell['dot'] }}"@endif aria-hidden="true"></i>@endif@if (isset($cell['bar']))<i class="bar" style="width:{{ $cell['bar'] }}"></i>@endif@if (isset($cell['stack']))<span class="stack" style="width:{{ $cell['width'] }}" aria-hidden="true">@foreach ($cell['stack'] as $part)<i class="{{ $part['class'] }}" style="flex-grow:{{ $part['count'] }}"></i>@endforeach</span>@endif@if (array_key_exists('icon', $cell))<x-item-icon :icon="$cell['icon']" :any="true" />@endif@if (isset($cell['rate']))<x-rate :estimate="$cell['rate']" :counts="! empty($cell['counts'])" />@elseif (isset($cell['lines']))@foreach (array_slice($cell['lines'], 0, 2) as $line)<span class="block">{{ $line }}</span>@endforeach @if (count($cell['lines']) > 2)<details><summary>{{ count($cell['lines']) - 2 }} more</summary>@foreach (array_slice($cell['lines'], 2) as $line)<span class="block">{{ $line }}</span>@endforeach</details>@endif @elseif (isset($cell['date'])){{ $cell['date'] }}@elseif (! empty($cell['href']))<a @class([$cell['class'] ?? null]) href="{{ $cell['href'] }}">{{ $cell['text'] }}</a>@elseif (! empty($cell['code']))<code>{{ $cell['text'] }}</code>@else{{ $cell['text'] }}@endif@if (! empty($cell['tag']))<span @class(['tag', 'hc' => empty($cell['plainTag'])])>{{ $cell['tag'] }}</span>@endif@if (! empty($cell['note']))<span class="mut"> {{ $cell['note'] }}</span>@endif</td>@endforeach</tr>
@if (! empty($row['detail']))
<tr class="sub"><td colspan="{{ count($columns) }}"><details><summary>{{ $row['detail']['summary'] }}</summary><x-table :columns="$row['detail']['columns']" :rows="$row['detail']['rows']" /></details></td></tr>
@endif
@endforeach
</tbody></table></div>
