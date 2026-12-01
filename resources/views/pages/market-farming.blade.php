<x-layouts.sc title="Where to farm in WoW Forever: gold an hour from players' loot" description="Creatures, objects, zones and fishing spots ranked by the gold an hour WoW Forever players made from solo loot, with the windows and hours behind every figure." current="professions" canonical="/market/farming">
<div class="wrap">
  <x-page-head title="Farming" :single="true">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
  </x-page-head>
  <x-trades :items="$trades" label="Market" />
  <p class="credit">{{ $d['credit'] }}</p>
  @if ($d['figures'])<x-figures :items="$d['figures']" />@endif
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-f" heading="Gold an hour by source">
      <x-slot:controls><x-seg label="Show" :items="$d['kinds']" /></x-slot:controls>
      @php($f = $d['form'])
      <form class="refine" role="search" action="/market/farming" method="get">
        @if ($f['kind'])<input type="hidden" name="kind" value="{{ $f['kind'] }}">@endif
        @if ($f['limit'])<input type="hidden" name="limit" value="{{ $f['limit'] }}">@endif
        <select class="pick" name="ruleset" aria-label="Ruleset" data-autosubmit><option value="">All rulesets</option>@foreach ($f['rulesets'] as $ruleset)<option value="{{ $ruleset['value'] }}" @selected($ruleset['value'] === $f['ruleset'])>{{ $ruleset['label'] }}</option>@endforeach</select>
        <select class="pick" name="server" aria-label="Server" data-autosubmit>@foreach ($f['servers'] as $server)<option value="{{ $server['value'] }}" @selected($server['value'] === $f['server'])>{{ $server['label'] }}</option>@endforeach</select>
        <select class="pick" name="level" aria-label="Looter level" data-autosubmit><option value="">Every level</option>@foreach ($f['levels'] as $level)<option value="{{ $level['value'] }}" @selected($level['value'] === $f['level'])>{{ $level['label'] }}</option>@endforeach</select>
        <select class="pick" name="faction" aria-label="Faction" data-autosubmit><option value="">Both factions</option>@foreach ($f['factions'] as $faction)<option value="{{ $faction['value'] }}" @selected($faction['value'] === $f['faction'])>{{ $faction['label'] }}</option>@endforeach</select>
        <label class="lvl"><span>Sort</span><select class="pick" name="sort" data-autosubmit>@foreach ($f['sorts'] as $sort)<option value="{{ $sort['value'] }}" @selected($sort['value'] === $f['sort'])>{{ $sort['label'] }}</option>@endforeach</select></label>
        <button class="vh" type="submit" tabindex="-1">Apply</button>
        <noscript><button class="sc-btn quiet" type="submit">Apply</button></noscript>
      </form>
      @if ($d['rows'])
      <x-table :rows="$d['rows']" :columns="$d['columns']" style="margin-top:1.1rem" />
      @if ($d['prev'] || $d['next'])<p class="pager">@if ($d['prev'])<a href="{{ $d['prev'] }}">Previous {{ $d['step'] }}</a>@endif <span class="mut">{{ $d['range'] }}</span> @if ($d['next'])<a href="{{ $d['next'] }}">Next {{ $d['step'] }}</a>@endif</p>@endif
      <p class="note">A window is one character's first read of a corpse or object, or any strike of an herb or a vein, solo, counted. Hours are the seconds since the character's previous window, at most {{ $d['window'] }} each. Gold an hour is each item's worth, in full up to what the market sells in a day and at the vendor price beyond that; capped marks a row where that applied. {{ $d['minimums'] }} Last {{ $d['reach'] }} days.</p>
      @else
      <x-note>{{ $d['empty'] }} {{ $d['minimums'] }}</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
