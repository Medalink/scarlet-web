@php
    $noun = $class === null ? 'hardcore characters' : \App\View\Format::className($class->value).' hardcore characters';
    $classItems = [['label' => 'All classes', 'href' => '/hardcore-deaths', 'on' => $class === null], ...array_map(fn (array $one): array => ['label' => $one['label'], 'href' => '/hardcore-deaths?class='.$one['slug'], 'on' => $class?->slug() === $one['slug']], $classes)];
@endphp
<x-layouts.sc title="Hardcore memorial" current="stats" description="Where hardcore characters die in WoW Forever: the share that died at each level, and the counts of the server's death notices." canonical="/hardcore-deaths">
<div class="wrap pb-20">
  <x-page-head title="Hardcore memorial" wrap>
    <x-slot:sub>Where hardcore characters died, from the characters players upload.</x-slot:sub>
    <x-slot:filters><x-seg label="Class" :items="$classItems" /></x-slot:filters>
  </x-page-head>
  <x-sc.section-nav class="mt-8" :sections="['danger-cliff' => 'Danger Cliff', 'notices' => 'Death notices']" />
  <x-sheet>
    <h2 class="sect" id="danger-cliff">Danger Cliff</h2>
    <x-module span="w8" :first="true" id="h-cliff" :heading="'Share of '.$noun.' that died at each level'">
      @if ($cliff)
      <x-note>{{ \App\View\Pages\DangerCliffPage::Y_TITLE }}</x-note>
      <x-plot id="cliff" label="The share of {{ $noun }} that reached each level and died at it, levels 1 to 59, with the five worst levels marked." :spec="$cliff['spec']" />
      <x-note style="text-align:center">{{ \App\View\Pages\DangerCliffPage::X_TITLE }}</x-note>
      @else
      <x-note>{{ $cliffEmpty }}</x-note>
      @endif
    </x-module>
    <x-module :last="true" id="h-worst" heading="The five worst levels">
      @if ($cliff && $cliff['worst'])
      <x-rank :rows="$cliff['worst']" plain />
      @else
      <x-note>No {{ $noun }} have died yet.</x-note>
      @endif
    </x-module>

    <h2 class="sect" id="notices">Death notices</h2>
    <x-module :first="true" id="h-death-levels" heading="Hardcore deaths by level">
      <x-note>{{ $notices['sub'] }}</x-note>
      @if ($notices['levels'])
      <x-plot id="levels" label="Hardcore deaths at each level" :spec="$notices['levels']" />
      @else
      <x-note>No death with a level recorded yet.</x-note>
      @endif
    </x-module>
    <x-module :last="true" id="h-death-days" heading="Hardcore deaths by day">
      @if ($notices['days'])
      <x-plot id="days" label="Hardcore deaths on each of the last {{ \App\View\Pages\HardcoreDeathsPage::DAYS }} days, in UTC" :spec="$notices['days']" />
      @else
      <x-note>No death notices recorded yet.</x-note>
      @endif
    </x-module>
  </x-sheet>
</div>
</x-layouts.sc>
