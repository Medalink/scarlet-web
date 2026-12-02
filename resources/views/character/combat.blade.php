@php
    $c = $d['combat'];
    $columns = App\View\Pages\BattlegroundsPage::COLUMNS;
@endphp
<section id="combat" class="sc-sec sc-defer">
  <h2>Combat</h2>
  <div class="mt-6 grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-3">
    <div class="sc-panel px-5 py-4"><h3 class="sc-h">Killed most</h3>@if ($c['killed'] !== [])<x-sc.bars class="mt-3" :rows="$c['killed']" />@else<p class="sc-note mt-3">No kills recorded yet.</p>@endif</div>
    <div class="sc-panel px-5 py-4">
      <h3 class="sc-h">{{ $c['diedTitle'] }}</h3>
      @if ($c['died'] !== [])<x-sc.bars class="mt-3" :rows="$c['died']" />@else<p class="sc-note mt-3">No deaths recorded.</p>@endif
      @if ($c['deathLine'])<p class="mt-4 text-[15.5px]">{{ $c['deathLine'] }}</p>@endif
    </div>
    <div class="sc-panel px-5 py-4">
      <h3 class="sc-h">Dungeons</h3>
      @if ($c['dungeons'] !== [])<x-sc.bars class="mt-3" :rows="$c['dungeons']" />@else<p class="sc-note mt-3">No dungeon runs recorded.</p>@endif
      @if ($c['dungeonLine'])<p class="mt-4 text-[15.5px]">{{ $c['dungeonLine'] }}</p>@endif
      @foreach ($c['recentRuns'] as $run)
        <p class="mt-1 text-[15.5px]"><a href="{{ $run['href'] }}">{{ $run['name'] }}</a> <span class="text-muted">· {{ $run['time'] }} · {{ App\View\Dates::day($run['at']) }}</span></p>
      @endforeach
    </div>
  </div>
  @if ($d['battlegrounds'] !== [])
    <h3 class="sc-h mt-8" id="battlegrounds" style="font-size:27px">Battlegrounds</h3>
    <div class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-2">
      @foreach ($d['battlegrounds'] as $match)
        <div class="sc-panel overflow-x-auto px-5 py-4">
          <p class="sc-h3">{{ $match['heading'] }}</p>
          <p class="sc-mono mt-1">{{ $match['at'] }}</p>
          <table class="mt-3 w-full text-[15.5px]">
            <thead><tr>@foreach ($columns as $column)<th class="pb-1.5 pr-3 text-left text-[13.5px] font-normal text-muted {{ ($column['numeric'] ?? false) ? '!text-right' : '' }}">{{ $column['label'] }}</th>@endforeach</tr></thead>
            <tbody>
              @foreach ($match['rows'] as $row)
                <tr class="border-t border-line">@foreach ($row['cells'] as $i => $cell)@php($cell = is_array($cell) ? $cell : ['text' => $cell])<td class="py-1.5 pr-3 {{ ($columns[$i]['numeric'] ?? false) ? 'text-right' : '' }}">@if (! empty($cell['href']))<a href="{{ $cell['href'] }}">{{ $cell['text'] }}</a>@else{{ $cell['text'] }}@endif</td>@endforeach</tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endforeach
    </div>
  @endif
</section>
