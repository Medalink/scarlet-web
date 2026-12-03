@php
    $head = $d['head'];
    $class = $d['class'];
    $styles = [...($class['page'] ? ['resources/css/class-section.css'] : []), ...($d['armory'] || $d['history'] ? ['resources/css/armory.css'] : [])];
    $scripts = $class['art'] ? ['resources/js/scene.js'] : [];
@endphp
<x-layouts.sc :title="$d['title']" :description="$d['description']" :canonical="$d['path']" :index="! $d['owner']" :card="$card" :styles="$styles" :scripts="$scripts">
<div class="wrap pb-20 pt-9" style="--cls:{{ $head['color'] }}">
  @include('character.head')

  <x-sc.section-nav class="mt-9" :sections="$d['sections']" />

  @includeWhen($d['gear'], 'character.gear')
  @include('character.overview')@includeWhen($d['armory'], 'character.armory')
  @includeWhen($d['history'], 'character.history')
  @if ($d['feats'])
    @if ($d['owner'])<livewire:character-feats :character-id="$d['id']" />@else @include('character.feats', ['f' => $d['feats'], 'pin' => false])@endif
  @endif
  @includeWhen($d['sessions'], 'character.sessions')
  @includeWhen($class['page'], 'character.class')
  @includeWhen($d['levelling'], 'character.levelling')
  @include('character.combat')
  @includeWhen($d['loot'], 'character.loot')
  @includeWhen($d['time'], 'character.time')
  @includeWhen($d['imported'], 'character.imported')
</div>
</x-layouts.sc>
