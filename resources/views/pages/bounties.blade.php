<x-layouts.sc title="Bounties: what the database still lacks" description="The creatures, objects, quests and dungeons that need a sighting, a kill or a kill place to be complete." current="">
<div class="wrap pb-20">
  <x-page-head title="Bounties" :single="true">
    <x-slot:sub>{{ $d['rule'] }}</x-slot:sub>
  </x-page-head>
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-b" heading="Needed">
      <x-slot:controls><x-seg label="Show" :items="$d['views']" /></x-slot:controls>
      @if ($d['rows'])
      <x-table :rows="$d['rows']" :columns="$d['columns']" />
      @if ($d['prev'] || $d['next'])<p class="pager">@if ($d['prev'])<a href="{{ $d['prev'] }}">Previous {{ $d['step'] }}</a>@endif @if ($d['next'])<a href="{{ $d['next'] }}">Next {{ $d['step'] }}</a>@endif</p>@endif
      @else
      <x-note>{{ $d['empty'] }}</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
