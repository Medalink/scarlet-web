<x-layouts.sc :title="$d['title'].': fight '.$d['id']" :description="$d['description']">
<div class="wrap">
  <x-page-head :title="$d['title']" :single="true">
    <x-slot:sub>@if (isset($d['instance']['href']))<a href="{{ $d['instance']['href'] }}">{{ $d['instance']['text'] }}</a>@else{{ $d['instance']['text'] }}@endif · {{ $d['at'] }} · {{ $d['length'] }}@if ($d['result'] !== '') · {{ $d['result'] }}@endif · {{ $d['uploads'] }}</x-slot:sub>
  </x-page-head>
  <x-sheet>
    <x-module span="w12" :first="true" :last="$d['creatures']['rows'] === [] && $d['details'] === []" id="h-players" heading="Players">
      <x-table :rows="$d['players']['rows']" :columns="$d['players']['columns']" style="margin-top:1.1rem" />
      <p class="note">Damage, healing and the rest come from one player's own upload of this fight. Healing counts absorbs. DPS and HPS use the length of the fight.</p>
    </x-module>
    @if ($d['creatures']['rows'] !== [])
    <x-module span="w12" :last="$d['details'] === []" id="h-creatures" heading="Creatures fought">
      <x-table :rows="$d['creatures']['rows']" :columns="$d['creatures']['columns']" style="margin-top:1.1rem" />
    </x-module>
    @endif
    @if ($d['details'] !== [])
    <x-module span="w12" :last="true" id="h-detail" heading="What each player did">
      @foreach ($d['details'] as $player)
        <details class="mt-4">
          <summary data-class="{{ $player['class'] }}"><i class="dotc" aria-hidden="true"></i>{{ $player['summary'] }}</summary>
          @if ($player['damage'] !== null)
            <h3 class="mt-4">Damage by spell</h3>
            <x-table :rows="$player['damage']['rows']" :columns="$player['damage']['columns']" />
          @endif
          @if ($player['healing'] !== null)
            <h3 class="mt-4">Healing by spell</h3>
            <x-table :rows="$player['healing']['rows']" :columns="$player['healing']['columns']" />
          @endif
          @foreach ($player['deaths'] as $death)
            <h3 class="mt-4">{{ $death['when'] }}</h3>
            <x-table :rows="$death['hits']['rows']" :columns="$death['hits']['columns']" />
          @endforeach
          @if ($player['auras'] !== null)
            <h3 class="mt-4">Auras</h3>
            <x-table :rows="$player['auras']['rows']" :columns="$player['auras']['columns']" />
          @endif
        </details>
      @endforeach
    </x-module>
    @endif
  </x-sheet>
</div>
</x-layouts.sc>
