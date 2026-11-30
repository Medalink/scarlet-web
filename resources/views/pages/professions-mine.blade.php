{{-- The signed-in player's own professions: what each earned. Data: App\View\Pages\EarningsPage. --}}
<x-layouts.sc title="Your professions: what each one earned in WoW Forever" current="professions" :index="false">
<div class="wrap">
  <x-page-head title="Your professions">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters>
      <x-scope-switch :choice="$scope['choice']" path="/professions" :names="$scope['names']" :query="$scope['query']" :compare="false" />
      @if ($d['characters'])<x-pick label="Character" :options="$d['characters']['options']" :selected="$d['characters']['selected']" />@endif
      <x-seg label="Period" :items="$d['periods']" />
    </x-slot:filters>
  </x-page-head>
  <p class="credit">@if ($d['scannedAt'])Auction prices from <a href="{{ \App\Models\Market::SITE }}" rel="noopener">AHledger</a>, scans to {{ \App\View\Dates::moment($d['scannedAt']) }}. Worth is the market price, or the vendor price when that is higher.@else No auction prices are on record. Worth is the vendor price.@endif</p>
  @if (count($d['tabs']) > 1)
  <nav class="trades" aria-label="Professions">@foreach ($d['tabs'] as $tab)<a href="{{ $tab['href'] }}"@if ($tab['current']) aria-current="page"@endif>{{ $tab['label'] }}@if ($tab['made']) <small class="mut">{{ $tab['made'] }}</small>@endif</a>@endforeach</nav>
  @endif
  @if ($d['none'])
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-none" :heading="$d['missing'] ? 'No '.$d['missing'].' gathers or crafts' : 'No gathers or crafts'">
      <p class="note">{{ $d['whose'] ? $d['whose'].' has no' : 'None of your characters has a' }} {{ $d['missing'] ? $d['missing'].' ' : '' }}gather or craft on record{{ $d['period'] === \App\Support\EarningsPeriod::All ? '.' : ' in the last '.$d['period']->label().'.' }}@unless ($d['period'] === \App\Support\EarningsPeriod::All) <a href="{{ $d['allTime'] }}">Show all time</a>@endunless</p>
    </x-module>
  </x-sheet>
  @else
  <x-figures :items="$d['figures']" />
  @if ($d['uncosted'])<x-note>{{ $d['uncosted'] }}</x-note>@endif
  @if ($d['calls'])
  <dl class="pair calls" style="--cols:{{ count($d['calls']) }}" aria-label="Highlights">@foreach ($d['calls'] as $call)<div><dt>{{ $call['label'] }}</dt><dd>{{ $call['value'] }}<small>{{ $call['small'] }}</small></dd></div>@endforeach</dl>
  @endif
  <x-sheet>
    @if ($d['tabs'][0]['current'] && $d['ranks']['professions'] !== [])
    <x-module :span="$d['ranks']['characters'] ? 'w7' : 'w12'" :first="true" :last="! $d['ranks']['characters']" id="h-professions" heading="Professions by what they made">
      <x-rank :rows="$d['ranks']['professions']" />
    </x-module>
    @if ($d['ranks']['characters'])
    <x-module span="w5" :last="true" id="h-characters" heading="Characters by worth">
      <x-rank :rows="$d['ranks']['characters']" />
    </x-module>
    @endif
    @endif
    @if ($d['places'])
    @include('pages.professions-mine.places')
    @endif
    @if ($d['days'])
    <x-module span="w12" :first="true" :last="true" id="h-days" heading="Worth by day">
      <x-plot id="days" label="Worth of what was gathered and crafted on each day" :spec="$d['days']['spec']" />
    </x-module>
    @endif
    @include('pages.professions-mine.items')
  </x-sheet>
  @endif
</div>
</x-layouts.sc>
