@php
    $head = $d['head'];
    $aside = $d['aside'];
@endphp
<x-layouts.sc :title="$d['title']" description="Every feat of five tiers, and the share of characters that hold each tier." current="feats" :signed-in="$d['signedIn']" canonical="/feats" :index="$d['mode'] === 'everyone'">
<div class="wrap pb-20 pt-10">
  <div class="flex flex-wrap items-end gap-x-8 gap-y-4">
    <h1 class="sc-title text-[44px] md:text-[66px]">{{ $d['title'] }}</h1>
    <div class="ml-auto flex flex-wrap items-center gap-3">
      <x-sc.scope :current="$d['mode']" url="/feats" :characters="$d['names']" :as="$d['as']" :signed-in="count($d['names']) > 0" :everyone-param="true" />
    </div>
  </div>

  @if ($d['rarest'])
    <p class="sc-note mt-4"><span class="sc-label">Rarest feat earned this week</span> <a href="{{ $d['rarest']['href'] }}">{{ $d['rarest']['text'] }}</a></p>
  @endif

  @if ($head)
    <section class="mt-8 grid gap-4 lg:grid-cols-[330px_minmax(0,1fr)_230px]">
      <div class="sc-panel flex items-center gap-5 px-6 py-5">
        <x-sc.ring :value="$head['ring']" :size="124"><span class="sc-num sc-num-xl">{{ $head['held'] }}</span><span class="sc-label">of {{ $head['total'] }}</span></x-sc.ring>
        <div>
          <p class="sc-h3">{{ $head['first'] }} holds {{ $head['held'] }} {{ $head['held'] === 1 ? 'feat' : 'feats' }}</p>
          <p class="sc-sub mt-1" style="color:var(--muted)">{{ $head['line'] }}</p>
        </div>
      </div>
      <div class="sc-grid" style="--cols:5">
        @foreach ($head['tiles'] as $tile)
          <div class="sc-tile">
            <x-crest glyph="crown" :tier="$tile['tier']" :size="28" :label="$tile['name']" />
            <span class="sc-num sc-num-xl">{{ $tile['count'] }}</span>
            <span class="sc-label">{{ $tile['name'] }}</span>
          </div>
        @endforeach
      </div>
      <div class="sc-panel flex flex-col justify-center px-5 py-4">
        <span class="sc-label">Feat score</span>
        <span class="sc-num sc-num-xl mt-1">{{ $head['score'] }}<small>of {{ $head['max'] }}</small></span>
        @if ($head['place'])<span class="sc-sub mt-2" style="color:var(--muted)"><a href="/leaderboards/feat-score">{{ $head['place'] }}</a></span>@endif
      </div>
    </section>
  @endif

  @if ($d['closest'] !== [])
    <section class="sc-defer mt-12">
      <h2 class="sc-h text-[34px]">Closest to the next tier</h2>
      <div class="mt-5 grid gap-4 md:grid-cols-3">
        @foreach ($d['closest'] as $card)
          <a href="{{ $card['href'] }}" class="sc-panel flex min-w-0 items-center gap-5 px-5 py-5 no-underline">
            <x-crest :glyph="$card['glyph']" :feat-key="$card['key']" :tier="$card['tier']" :progress="$card['progress']" :size="64" :spell="$card['spell']" :label="$card['name']" />
            <span class="min-w-0">
              <span class="sc-feat-n">{{ $card['name'] }} @if ($card['tier'])<span class="sc-chip t{{ $card['tier'] }}">{{ App\View\Sc\Crest::TIER_NAMES[$card['tier']] }}</span>@endif</span>
              <span class="sc-num sc-num-md mt-2 block" style="white-space:normal;line-height:1.05">{{ $card['left'] }}</span>
              <span class="sc-sub mt-1 block" style="color:var(--muted)">{{ $card['counted'] }}</span>
            </span>
          </a>
        @endforeach
      </div>
    </section>
  @endif

  <section class="sc-defer mt-14 grid gap-10 lg:grid-cols-[minmax(0,1fr)_330px]">
    <div>
      <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        @if ($d['tierChips'] !== [])
          <nav class="flex flex-wrap gap-2" aria-label="Tier">@foreach ($d['tierChips'] as $chip)<a href="{{ $chip['href'] }}" @class(['sc-chipbtn no-underline', 'on' => $chip['on']])>{{ $chip['label'] }}</a>@endforeach</nav>
        @endif
        <form class="sc-field ml-auto" method="get" action="/feats" role="search">
          @foreach ($d['hidden'] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
          <input type="search" name="q" value="{{ $d['search'] }}" placeholder="Find a feat" aria-label="Find a feat" maxlength="40">
        </form>
      </div>
      <nav class="mt-2 flex flex-wrap gap-2" aria-label="Family">@foreach ($d['familyChips'] as $chip)<a href="{{ $chip['href'] }}" @class(['sc-chipbtn no-underline', 'on' => $chip['on']])>{{ $chip['label'] }}</a>@endforeach</nav>
      <div class="mt-6" id="wall">
        @if ($d['account'])
          <x-sc.collection :name="$d['account']['name']" :family="$d['account']['family']" :feats="$d['account']['feats']" :count="$d['account']['held'].' of '.$d['account']['total']" />
        @endif
        @php
          $grouped = [];
          foreach ($d['wall'] as $collection) {
            $by = in_array($collection['family'], ['class', 'role'], true) ? $collection['family'].':'.trim(explode(',', $collection['name'])[0]) : 'loose:'.$collection['name'];
            $grouped[$by][] = $collection;
          }
        @endphp
        @forelse ($grouped as $key => $collections)
          @if (str_starts_with($key, 'loose:'))
            <x-sc.collection :name="$collections[0]['name']" :family="$collections[0]['family']" :feats="$collections[0]['feats']" :counts="$d['mode'] !== 'everyone'" />
          @else
            <details class="sc-coll-group" @if (in_array($d['family'], ['class', 'role'], true) || $d['search'] !== '') open @endif>
              <summary><span class="sc-coll-h">{{ trim(explode(',', $collections[0]['name'])[0]) }}</span> <span class="sc-coll-n">{{ array_sum(array_map(fn ($c) => count($c['feats']), $collections)) }} feats</span></summary>
              @foreach ($collections as $collection)
                <x-sc.collection :name="$collection['name']" :family="$collection['family']" :feats="$collection['feats']" :counts="$d['mode'] !== 'everyone'" />
              @endforeach
            </details>
          @endif
        @empty
          <p class="sc-note">No feat matches.</p>
        @endforelse
      </div>
    </div>

    @if ($aside)
      <aside id="feat" class="sc-aside sc-panel self-start px-5 py-5 lg:sticky lg:top-6">
        <x-sc.feat :feat="['key' => $aside['key'], 'glyph' => $aside['glyph'], 'family' => $aside['family'], 'tier' => $aside['tier'], 'progress' => $aside['progress'], 'spell' => $aside['spell'], 'name' => $aside['name'], 'count' => $aside['count'], 'to' => $aside['to']]" :size="64" />
        <x-sc.ladder class="mt-6" :rows="$aside['ladder']" :feat="$aside" />
        @if ($aside['shares'])<p class="sc-label mt-5">Share of characters holding each tier or higher</p>@endif
        <hr class="sc-rule my-4">
        <p class="flex items-center gap-3 text-[15.5px]"><a href="{{ $aside['href'] }}">Open {{ $aside['name'] }}</a></p>
      </aside>
    @endif
  </section>
</div>
</x-layouts.sc>
