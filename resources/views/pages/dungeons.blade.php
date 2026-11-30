<x-layouts.sc :styles="['resources/css/dungeons.css']" title="Dungeons and raids in WoW Forever: runs, clear times and loot" :description="'Every dungeon and raid in WoW Forever with its runs, clear times, bosses, loot and the places where creatures died.'" current="dungeons">
<div class="wrap">
  <x-page-head title="Dungeons" :rule="false">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$d['filters']" /></x-slot:filters>
  </x-page-head>
  <x-sheet>
    @foreach ($d['groups'] as $group)
    <x-module span="w12" :first="true" :last="true" :id="$group['id']" :heading="$group['heading']">
      <ul class="dg-grid">
        @foreach ($group['cards'] as $card)
        <li><a class="dg-card" href="{{ $card['href'] }}">
          @if ($card['floor'])<img class="dg-thumb" src="{{ $card['floor'] }}" width="1002" height="668" alt="" loading="lazy" decoding="async">@else<span class="dg-thumb"></span>@endif
          <span class="dg-body">
            <span class="dg-name">{{ $card['name'] }}</span>
            @if ($card['levels'])<span class="dg-levels">{{ $card['levels'] }}</span>@endif
            <span class="dg-facts">@foreach ($card['facts'] as $fact)<span @class(['mut' => $loop->first && count($card['facts']) === 1])>{{ $fact }}</span>@endforeach</span>
          </span>
        </a></li>
        @endforeach
      </ul>
    </x-module>
    @endforeach
    @if ($d['groups'] === [])
    <x-module span="w12" :first="true" :last="true"><x-note>No dungeons recorded yet.</x-note></x-module>
    @endif
  </x-sheet>
</div>
</x-layouts.sc>
