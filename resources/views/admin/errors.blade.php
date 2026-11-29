<x-layouts.sc title="Scarlet admin: errors" :index="false" :brand="false">
<div class="wrap">
  <x-page-head title="Errors">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
    <x-slot:filters><x-seg label="Admin pages" :items="$d['nav']" /></x-slot:filters>
  </x-page-head>
  <x-figures :items="$d['figures']" />
  <x-sheet>
    <x-module span="w12" :first="true" :last="true" id="h-errors" :heading="$d['heading']">
@if ($d['rows'] === [])
      <x-note>No error has been uploaded.</x-note>
@else
      <x-table style="margin-top:1.1rem" :columns="[['label' => 'Error'], ['label' => 'Kind'], ['label' => 'Times', 'numeric' => true], ['label' => 'Sessions', 'numeric' => true], ['label' => 'Characters', 'numeric' => true], ['label' => 'Addon versions'], ['label' => 'Fixed in'], ['label' => 'First seen', 'numeric' => true, 'local' => 'First seen'], ['label' => 'Last seen', 'numeric' => true, 'local' => 'Last seen']]" :rows="$d['rows']" />
@endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
