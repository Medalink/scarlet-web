<x-layouts.sc title="WoW Forever spec reality check" current="talents" :description="'How fast, how safely and how hard each spec plays in WoW Forever, from the characters that hold it. '.$d['sub']">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$filters" /></x-slot:filters>
  </x-page-head>
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-specs" heading="Specs">
      <x-slot:controls><x-seg label="Level" :items="$d['brackets']" /></x-slot:controls>
      @if ($d['rows'])
      <x-table :rows="$d['rows']" :columns="$d['columns']" style="font-size:1rem" />
      @else
      <x-note>No spec has enough characters at these levels yet.</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
