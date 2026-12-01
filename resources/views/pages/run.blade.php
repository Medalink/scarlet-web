<x-layouts.sc :title="$d['title'].' · '.$d['who'].' · Scarlet'" :description="$d['who'].' in '.$d['title'].', '.App\View\Dates::text($d['at']).'.'" :canonical="$d['href'].'/runs/'.$d['at']->timestamp" :index="false">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub><a href="{{ $d['href'] }}">{{ $d['who'] }}</a>@if ($d['level']), level {{ $d['level'] }}@endif, {{ App\View\Dates::dayTime($d['at']) }}. <a href="{{ $d['dungeonHref'] }}">All runs of {{ $d['title'] }}</a></x-slot:sub>
  </x-page-head>
  <x-tally :items="$d['figures']" />
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-strip" heading="Against the server">
      @if ($d['strip']['reason'])
      <x-note>{{ $d['strip']['reason'] }}.</x-note>
      @else
      @foreach ($d['strip']['lines'] as $line)
      <p class="mt-3 text-[17.5px]">{{ $line }}</p>
      @endforeach
      <x-note>{{ $d['strip']['n'] }}: the same dungeon and ruleset, at least as many bosses killed, this run left out.</x-note>
      @endif
    </x-module>
    <x-module span="w12" :first="true" :last="true" id="h-splits" heading="Boss splits">
      @if ($d['splits'])
      <x-table :rows="$d['splits']" :columns="[['label' => 'Boss'], ['label' => 'This run', 'numeric' => true], ['label' => 'Server median', 'numeric' => true], ['label' => 'Top 10%', 'numeric' => true]]" style="margin-top:1.1rem" />
      <x-note>Time from entering. Median and top 10% are over other runs of this dungeon where enough characters killed the boss.</x-note>
      @else
      <x-note>No boss kills recorded in this run.</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
