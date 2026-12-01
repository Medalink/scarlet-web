<x-layouts.sc title="WoW Forever talent builds by spec" current="talents" :description="$d['sub']">
<div class="wrap">
  <x-page-head :title="$d['title']" :rule="false">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters><x-scope-filters :filters="$filters" /></x-slot:filters>
  </x-page-head>
  <x-sheet>
    <x-module span="w12" :first="true" :last="true">
      <h2 class="vh" id="h-specs">Specs</h2>
      @if ($d['rows'])
      <x-table :rows="$d['rows']" :columns="$d['columns']" style="font-size:1rem" />
      <p class="mt-5"><a href="{{ $reality }}">Spec reality check →</a></p>
      <p class="mt-3"><a href="{{ $legacy }}">Legacy tree ROI →</a></p>
      @else
      <x-note>No talent builds recorded yet.</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
