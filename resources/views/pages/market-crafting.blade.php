<x-layouts.sc title="Crafting profit in WoW Forever: output price minus reagent cost" description="Every WoW Forever recipe with the market price of what it makes, the cost of its reagents, the profit and margin, the volume sold a day and a 7 day price line." current="professions" :canonical="$own ? null : '/market/crafting'" :index="! $own">
<div class="wrap">
  <x-page-head title="Crafting" :single="true">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
  </x-page-head>
  <x-trades :items="$trades" label="Market" />
  <p class="credit">{{ $d['credit'] }}</p>
  @if ($d['figures'])<x-figures :items="$d['figures']" />@endif
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-c" heading="Profit by recipe">
      @if ($d['scopes'])
      <x-slot:controls><x-seg label="Recipes" :items="$d['scopes']" /></x-slot:controls>
      @endif
      @if ($d['rows'])
      <x-table :rows="$d['rows']" :columns="$d['columns']" />
      @if ($d['prev'] || $d['next'])<p class="pager">@if ($d['prev'])<a href="{{ $d['prev'] }}">Previous {{ $d['step'] }}</a>@endif <span class="mut">{{ $d['range'] }}</span> @if ($d['next'])<a href="{{ $d['next'] }}">Next {{ $d['step'] }}</a>@endif</p>@endif
      <p class="note">Worth is the market price of what the recipe makes, times the least it makes. Cost is each reagent at the lower of its market price and the vendor's, times its count. A recipe with a reagent or an output that has no price shows – and is listed after the rest. Margin is profit over cost. Sold a day is the market's daily volume of the output. The line is the output's median price on each of the last {{ $d['days'] }} UTC days.</p>
      @else
      <x-note>{{ $d['empty'] }}</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
