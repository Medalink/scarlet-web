@php
    $sides = $comparison?->sides ?? [];
    $names = array_map(fn ($side) => $side->label, $sides);
    $together = $comparison && ! $byClass && $comparison->bothFound() ? '/account/together?'.http_build_query(['a' => $sides[0]->name, 'b' => $sides[1]->name]) : null;
    $title = $comparison && $comparison->bothFound() ? $names[0].' and '.$names[1] : 'Compare';
@endphp
<x-layouts.sc :title="$title.': compare'" current="" description="Two characters or two classes side by side: levelling, experience, gold, feats and dungeon clears." :index="false">
<div class="wrap pb-20">
  <x-page-head :title="$title" wrap>
    <x-slot:filters>
      <form class="flex flex-wrap items-center gap-2" action="/compare" method="get" role="search">
        <input class="sc-field" name="a" value="{{ $byClass ? '' : $one }}" maxlength="64" aria-label="First character" placeholder="Name-Surname">
        <input class="sc-field" name="b" value="{{ $byClass ? '' : $two }}" maxlength="64" aria-label="Second character" placeholder="Name-Surname">
        <button class="sc-btn" type="submit">Compare characters</button>
      </form>
      <form class="flex flex-wrap items-center gap-2" action="/compare" method="get">
        @foreach ($query as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <select class="sc-select" name="class_a" aria-label="First class">@foreach ($classes as $class)<option value="{{ $class }}" @selected($byClass && strtolower($one) === $class)>{{ App\View\Format::className($class) }}</option>@endforeach</select>
        <select class="sc-select" name="class_b" aria-label="Second class">@foreach ($classes as $class)<option value="{{ $class }}" @selected($byClass ? strtolower($two) === $class : $class === 'warrior')>{{ App\View\Format::className($class) }}</option>@endforeach</select>
        <button class="sc-btn" type="submit">Compare classes</button>
      </form>
    </x-slot:filters>
  </x-page-head>
@if ($comparison)
  <ul class="key mt-6">@foreach ($sides as $i => $side)
    <li><i class="k-line" style="background:var({{ $i === 0 ? '--accent' : '--fg' }})"></i>@if ($side->found)@if ($side->href)<a href="{{ $side->href }}">{{ $side->label }}</a>@else{{ $side->label }}@endif @else Not public or not found @endif</li>
  @endforeach</ul>
  @if ($comparison->bothFound() && $sections === [])
  <p class="sc-note mt-6">Nothing to compare yet: the two have no recorded figure in common.</p>
  @endif
  @if ($together)<p class="mt-4"><a href="{{ $together }}">Time together</a></p>@endif
  @if ($sections !== [])
  <x-sheet class="mt-8">
    @foreach ($sections as $section)
    <x-module span="w12" :first="$loop->first" :last="$loop->last" :id="'h-'.$section['id']" :heading="$section['heading']">
      @if ($section['chart'])
      <x-plot :id="$section['id']" :label="$section['label']" :spec="$section['chart']" />
      @else
      <x-table :columns="$section['columns']" :rows="$section['rows']" />
      @if ($section['summary'])<x-note class="mt-3">{{ $section['summary'] }}</x-note>@endif
      @endif
    </x-module>
    @endforeach
  </x-sheet>
  @endif
@endif
</div>
</x-layouts.sc>
