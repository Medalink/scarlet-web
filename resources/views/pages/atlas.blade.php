<x-layouts.sc title="Atlas: newest items, creatures and quests" description="The items, creatures and quests WoW Forever players recorded most recently, with when each was first recorded and by whom." current="atlas">
<div class="wrap">
  <x-page-head title="Atlas" :single="true" />
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-a" :heading="$view->label()">
      <x-slot:controls><x-seg label="Show" :items="$tabs" /></x-slot:controls>
      @if ($rows)
      <x-table :rows="$rows" :columns="$columns" />
      @if ($next)<p class="pager"><a href="{{ $next }}">Next 25</a></p>@endif
      @else
      <x-note>{{ $view->empty() }}</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
