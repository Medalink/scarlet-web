@php($a = $d['armory'])
<x-layouts.sc :title="$d['title'].($a === null ? ': fights and gear' : ': profile and fights')" :description="$d['description']" :styles="[...($a === null ? [] : ['resources/css/player.css']), ...($d['progression'] === null ? [] : ['resources/css/armory.css'])]">
<div class="wrap">
  @if ($a === null)
  <x-page-head :title="$d['title']" :single="true">
    <x-slot:sub>@if ($d['className'] !== '')<span data-class="{{ $d['class'] }}"><i class="dotc" aria-hidden="true"></i>{{ $d['className'] }}</span> · @endif{{ $d['fights'] }} · first seen {{ $d['first'] }} · last seen {{ $d['last'] }}@if ($d['character'] !== null) · <a href="{{ $d['character'] }}">Character page</a>@endif</x-slot:sub>
  </x-page-head>
  @else
  <x-page-head :title="$d['title']" :single="true">
    @if ($a['avatar'] !== null)
    <x-slot:lead><img class="avatar" src="{{ $a['avatar']['src'] }}" alt="{{ $a['avatar']['alt'] }}" width="112" height="112"></x-slot:lead>
    @endif
    <x-slot:sub>@foreach ($a['facts'] as $part){{ $part }}@if (! $loop->last) · @endif @endforeach</x-slot:sub>
  </x-page-head>
  @if ($a['totals'] !== null)
  <x-sc.tiles :cols="4" class="mt-6">
    @foreach ($a['totals'] as $total)<x-sc.tile :label="$total['label']" :value="$total['value']" />@endforeach
  </x-sc.tiles>
  @endif
  @endif
  <x-sheet>
    @if ($a !== null && $a['gear'] !== null)
    <x-module :span="$a['talents'] === null ? 'w12' : 'w8'" :first="true" :last="$a['talents'] === null" id="h-gear" heading="Gear">
      <x-slot:controls><span class="state">{{ $a['gear']['state'] }}</span></x-slot:controls>
      <x-table :rows="$a['gear']['rows']" :columns="$a['gear']['columns']" style="margin-top:1.1rem" />
      @if ($a['gear']['average'] !== null)<p class="readout">Average item level <b>{{ $a['gear']['average'][0] }}</b>{{ $a['gear']['average'][1] }}</p>@endif
    </x-module>
    @endif
    @if ($a !== null && $a['talents'] !== null)
    <x-module :span="$a['gear'] === null ? 'w12' : 'w4'" :first="$a['gear'] === null" :last="true" id="h-talents" heading="Talents" class="talents">
      <x-slot:controls><span class="state">Blizzard</span></x-slot:controls>
      <x-rank :rows="$a['talents']['rows']" :plain="true" />
      <p class="readout">Spent <b>{{ $a['talents']['spent'] }}</b> of {{ $a['talents']['total'] }} points.</p>
    </x-module>
    @endif
    @if ($d['progression'] !== null)
    @php($p = $d['progression'])
    <x-module span="w12" :first="true" id="h-progress" heading="Progression">
      @if ($p['rows'] !== [])
      <div class="strip">
        @if (count($p['level']) > 1)<figure><figcaption>Level</figcaption><x-sc.spark :values="$p['level']" :w="160" :h="36" /></figure>@endif
        @if (count($p['kills']) > 1)<figure><figcaption>Kills</figcaption><x-sc.spark :values="$p['kills']" :w="160" :h="36" /></figure>@endif
      </div>
      <x-table :rows="$p['rows']" :columns="[['label' => 'Login'], ['label' => 'Level', 'numeric' => true], ['label' => 'Kills', 'numeric' => true], ['label' => 'Quests', 'numeric' => true], ['label' => 'Deaths', 'numeric' => true]]" style="margin-top:1.1rem" />
      @endif
      @if ($p['milestones'] !== [])
      <h3 class="mt-4">Milestones</h3>
      @include('character.history-items', ['items' => $p['milestones']])
      @endif
    </x-module>
    @endif
    <x-module span="w12" :first="true" :last="$a !== null || $d['loadout'] === null" id="h-fights" heading="Fights">
      @if ($a !== null && ($a['gear'] !== null || $a['talents'] !== null || $d['fights'] !== ''))
      <x-slot:controls><span class="state">From logs</span></x-slot:controls>
      @endif
      @if ($d['table']['rows'] === [])
        <p class="note">{{ $a !== null && $d['fights'] === '' ? 'No fights logged with this player.' : 'No fights on this page.' }}</p>
      @else
        <x-table :rows="$d['table']['rows']" :columns="$d['table']['columns']" style="margin-top:1.1rem" />
      @endif
      @if ($d['newer'] !== null || $d['older'] !== null)
        <nav class="pager" aria-label="Fights pages" style="margin-top:1rem">
          @if ($d['newer'] !== null)<a href="{{ $d['newer'] }}" rel="prev">Newer</a>@endif
          @if ($d['newer'] !== null && $d['older'] !== null) · @endif
          @if ($d['older'] !== null)<a href="{{ $d['older'] }}" rel="next">Older</a>@endif
        </nav>
      @endif
    </x-module>
    @if ($d['loadout'] !== null)
    <x-module span="w12" :first="$a !== null" :last="true" id="h-loadout" heading="Latest loadout">
      @if ($a !== null)
      <x-slot:controls><span class="state">From logs</span></x-slot:controls>
      @endif
      <p class="note">From <a href="{{ $d['loadout']['fight'] }}">{{ $d['loadout']['fightName'] }}</a>, {{ $d['loadout']['at'] }}.</p>
      @if ($d['loadout']['gear']['rows'] !== [])
        <h3 class="mt-4">Gear</h3>
        <x-table :rows="$d['loadout']['gear']['rows']" :columns="$d['loadout']['gear']['columns']" />
      @endif
      @if ($d['loadout']['talents']['rows'] !== [])
        <h3 class="mt-4">Talents</h3>
        <x-table :rows="$d['loadout']['talents']['rows']" :columns="$d['loadout']['talents']['columns']" />
      @endif
      @if ($d['loadout']['stats']['rows'] !== [])
        <h3 class="mt-4">Stats</h3>
        <x-table :rows="$d['loadout']['stats']['rows']" :columns="$d['loadout']['stats']['columns']" />
      @endif
    </x-module>
    @endif
  </x-sheet>
</div>
</x-layouts.sc>
