<x-layouts.sc :title="$d['title'].': fights and gear'" :description="$d['description']">
<div class="wrap">
  <x-page-head :title="$d['title']" :single="true">
    <x-slot:sub>@if ($d['className'] !== '')<span data-class="{{ $d['class'] }}"><i class="dotc" aria-hidden="true"></i>{{ $d['className'] }}</span> · @endif{{ $d['fights'] }} · first seen {{ $d['first'] }} · last seen {{ $d['last'] }}@if ($d['character'] !== null) · <a href="{{ $d['character'] }}">Character page</a>@endif</x-slot:sub>
  </x-page-head>
  <x-sheet>
    <x-module span="w12" :first="true" :last="$d['loadout'] === null" id="h-fights" heading="Fights">
      @if ($d['table']['rows'] === [])
        <p class="note">No fights on this page.</p>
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
    <x-module span="w12" :last="true" id="h-loadout" heading="Latest loadout">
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
