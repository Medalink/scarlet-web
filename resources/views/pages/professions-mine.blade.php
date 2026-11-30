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
  <p class="credit">{{ $d['credit'] }}</p>
  @if (count($d['tabs']) > 1)
  <nav class="trades" aria-label="Professions">@foreach ($d['tabs'] as $tab)<a href="{{ $tab['href'] }}"@if ($tab['current']) aria-current="page"@endif>{{ $tab['label'] }}@if ($tab['made']) <small class="mut">{{ $tab['made'] }}</small>@endif</a>@endforeach</nav>
  @endif
  @unless ($d['none'])
  <div class="prices"><span class="plabel">Prices</span><x-seg label="Prices" :items="$d['prices']" /></div>
  @endunless
  @if ($d['none'])
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-none" :heading="$d['missing'] ? 'No '.$d['missing'].' gathers or crafts' : 'No gathers or crafts'">
      <p class="note">{{ $d['whose'] ? $d['whose'].' has no' : 'None of your characters has a' }} {{ $d['missing'] ? $d['missing'].' ' : '' }}gather or craft on record{{ $d['period'] === \App\Support\EarningsPeriod::All ? '.' : ' in the last '.$d['period']->label().'.' }}@unless ($d['period'] === \App\Support\EarningsPeriod::All) <a href="{{ $d['allTime'] }}">Show all time</a>@endunless</p>
    </x-module>
  </x-sheet>
  @else
  <x-figures :items="$d['figures']" />
  @foreach ($d['uncosted'] as $sentence)<x-note>{{ $sentence }}</x-note>@endforeach
  @if ($d['calls'])
  <dl class="pair calls" style="--cols:{{ count($d['calls']) }}" aria-label="Highlights">@foreach ($d['calls'] as $call)<div><dt>{{ $call['label'] }}</dt><dd>{{ $call['value'] }}<small>{{ $call['small'] }}</small>{{ $call['note'] }}</dd></div>@endforeach</dl>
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
    <x-module span="w12" :first="true" :last="true" id="h-days" :heading="$d['daysTitle']">
      <x-plot id="days" :label="$d['daysTitle']" :spec="$d['days']['spec']" />
      <p class="keys"><span><i class="sq"></i>{{ $d['dayKey'][0] }}</span><span><i class="tick"></i>{{ $d['dayKey'][1] }}</span></p>
    </x-module>
    @endif
    @include('pages.professions-mine.items')
  </x-sheet>
  @endif
</div>
</x-layouts.sc>
