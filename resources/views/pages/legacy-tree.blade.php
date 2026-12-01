<x-layouts.sc title="WoW Forever Legacy tree ROI" current="talents" :description="'Which Legacy tree nodes characters pick in WoW Forever, and how their play changed after buying them. '.$d['sub']">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$filters" /></x-slot:filters>
  </x-page-head>
  <x-sheet>
    @php($shown = array_values(array_filter($d['trees'], fn ($tree) => $tree['rows'])))
    @forelse ($shown as $tree)
    <x-module span="w12" :first="$loop->first" :last="$loop->last" :id="$tree['id']" :heading="$tree['label']">
      <x-table :rows="$tree['rows']" :columns="$d['columns']" style="font-size:1rem" />
    </x-module>
    @empty
    <x-module span="w12" :first="true" :last="true" id="h-legacy" heading="Legacy trees">
      <x-note>No Legacy node has enough characters yet.</x-note>
    </x-module>
    @endforelse
  </x-sheet>
</div>
</x-layouts.sc>
