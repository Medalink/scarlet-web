<x-layouts.sc :title="'Encounter '.$d['id'].': what it drops'" :description="'Items that boss encounter '.$d['id'].' dropped in WoW Forever, and the fights logged against it.'">
<div class="wrap">
  <x-page-head :title="'Encounter '.$d['id']" :single="true">
    <x-slot:sub>{{ $d['sub'] }}</x-slot:sub>
  </x-page-head>
  <x-sheet>
    @if ($d['hasDrops'])
    <x-module span="w12" :first="true" :last="$d['fights'] === null" id="h-d" heading="Drops">
      <x-table :rows="$d['rows']" :columns="[['label' => 'Item'], ['label' => 'Dropped', 'numeric' => true], ['label' => 'Characters', 'numeric' => true]]" style="margin-top:1.1rem" />
      <p class="note">A drop is counted once however many players of the group uploaded it.</p>
    </x-module>
    @endif
    @if ($d['fights'] !== null)
    <x-module span="w12" :first="! $d['hasDrops']" :last="true" id="h-f" heading="Logged fights">
      <x-table :rows="$d['fights']['rows']" :columns="$d['fights']['columns']" style="margin-top:1.1rem" />
      <p class="note">Newest first, up to 20. Top damage is the player who dealt the most in the fight.</p>
    </x-module>
    @endif
  </x-sheet>
</div>
</x-layouts.sc>
