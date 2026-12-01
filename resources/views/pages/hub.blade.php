<x-layouts.sc title="Scarlet: WoW Forever in numbers" description="Characters, levelling, deaths, feats and loot of WoW Forever, from players who recorded their own play with Scarlet." current="" canonical="/" :search="false">
<div class="wrap pb-20 pt-12">
  <section class="grid grid-cols-[minmax(0,1fr)] items-end gap-10 lg:grid-cols-[minmax(0,1fr)_430px]">
    <div>
      <h1 class="sc-title" style="font-size:clamp(48px,6.4vw,97px);line-height:0.9">{{ $d['headline'] }}</h1>
      <form class="sc-bigsearch mt-8" role="search" action="/search"><x-sc.glyph name="search" :size="20" /><label class="sr-only" for="hub-q">Search</label><input id="hub-q" name="q" type="search" placeholder="Search a character, item, creature, zone or quest" class="w-full bg-transparent text-fg outline-none placeholder:text-muted"></form>
    </div>
    @if ($d['tiles'] !== [])
      <div class="sc-grid grid-cols-2">
        @foreach ($d['tiles'] as $tile)
          <x-sc.tile :label="$tile['label']" :value="$tile['value']" :unit="$tile['unit']" :sub="$tile['sub']" />
        @endforeach
      </div>
    @endif
  </section>

  @if ($latest)
    <section class="mt-12 grid grid-cols-[minmax(0,1fr)] items-end gap-4 lg:grid-cols-[minmax(0,1fr)_auto]">
      <div>
        <p class="sc-label mb-2"><span class="sc-cls" style="--cls:{{ $latest['color'] }}"></span> <b class="font-semibold text-fg">{{ $latest['name'] }}</b> · latest session</p>
        <x-sc.session-card :recap="$latest['recap']" :href="$latest['href']" :heading="42" />
      </div>
      <a href="/account" class="sc-btn quiet">Your account</a>
    </section>
  @endif

  <section class="mt-16" data-pulse>
    <div class="flex flex-wrap items-baseline gap-4">
      <h2 class="sc-h" style="font-size:36.5px">Azeroth today</h2>
      <div class="sc-seg ml-auto" role="group" aria-label="Window">
        @foreach ($d['pulse'] as $window)
          <button type="button" data-pulse-window="{{ $window['key'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $window['label'] }}</button>
        @endforeach
      </div>
    </div>
    @foreach ($d['pulse'] as $window)
      <div class="sc-grid mt-4" style="--cols:3" data-pulse-panel="{{ $window['key'] }}" @if (! $loop->first) hidden @endif>
        @foreach ($window['facts'] as $fact)
          <x-sc.tile :label="$fact['label']">
            @if ($fact['empty'])
              <span class="sc-note">{{ $fact['empty'] }}</span>
            @else
              <a href="{{ $fact['href'] }}" class="sc-h" style="font-size:24px">{{ $fact['name'] }}</a>
              <span class="sc-sub">{{ $fact['sub'] }}</span>
              @if ($fact['note'])<span class="sc-sub">{{ $fact['note'] }}</span>@endif
              @if ($fact['time'])<time class="sc-sub" datetime="{{ $fact['time']['iso'] }}">{{ $fact['time']['text'] }}</time>@endif
              @if ($fact['credit'])<a href="{{ $fact['credit'] }}" class="sc-sub" rel="noopener">{{ App\Models\Market::CREDIT }}</a>@endif
            @endif
          </x-sc.tile>
        @endforeach
      </div>
    @endforeach
  </section>

  @if ($d['curve'] || $d['deaths'])
    <section class="mt-16 grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
      @if ($d['curve'])
        <div>
          <div class="flex items-baseline"><h2 class="sc-h" style="font-size:36.5px">How long each level takes</h2><a href="/stats" class="ml-auto text-[16px]">Levelling stats</a></div>
          <div class="sc-key mt-3"><span style="--c:var(--accent)">Median</span><span style="--c:var(--fg)">Fastest tenth</span><span style="--c:rgba(255,255,255,0.14)">Middle half</span></div>
          <div class="mt-3" data-line="{{ json_encode($d['curve']['spec'], JSON_THROW_ON_ERROR) }}" data-h="280" style="min-height:280px"></div>
          @if ($d['curve']['sentence'])<p class="sc-say mt-3">{!! $d['curve']['sentence'] !!}</p>@endif
        </div>
      @endif
      <div>
        @if ($d['deaths'])
          <div class="flex items-baseline"><h2 class="sc-h" style="font-size:36.5px">Deaths an hour, by level</h2><a href="/stats" class="ml-auto text-[16px]">Danger</a></div>
          <div class="mt-5" data-cols="{{ json_encode($d['deaths']['spec'], JSON_THROW_ON_ERROR) }}" data-h="200" style="min-height:200px"></div>
          <p class="sc-say mt-3">{!! $d['deaths']['sentence'] !!}</p>
        @endif
        @if ($d['classes'] !== [])
          <h3 class="sc-h mt-9" style="font-size:27px">Characters by class</h3>
          <x-sc.bars class="mt-3" :rows="$d['classes']" :of="$d['classTotal']" />
        @endif
      </div>
    </section>
  @endif

  <section class="mt-16 grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-3">
    @foreach ([['Fastest to 60', $d['fastest'], '/leaderboards/fastest-to-60'], ['Highest level without dying', $d['clean'], '/leaderboards/highest-level-without-dying']] as [$title, $rows, $href])
      <div>
        <div class="flex items-baseline"><h2 class="sc-h" style="font-size:29.5px">{{ $title }}</h2><a href="{{ $href }}" class="ml-auto text-[16px]">Board</a></div>
        @if ($rows === [])
          <p class="sc-note mt-3">No public character yet.</p>
        @else
          <div class="mt-3">
            @foreach ($rows as $row)
              <a href="{{ $row['href'] }}" class="sc-pod"><span class="n {{ $row['tone'] }}">{{ $row['n'] }}</span><span><span class="sc-cls" style="--cls:{{ $row['color'] }}"></span> {{ $row['name'] }}</span><span class="sc-mono">{{ $row['value'] }}</span></a>
            @endforeach
          </div>
        @endif
      </div>
    @endforeach
    <div>
      <h2 class="sc-h" style="font-size:29.5px">When everyone plays</h2>
      @if ($d['heat'])
        <div class="mt-4"><x-week-heat :spec="$d['heat']['spec']" :line="$d['heat']['line']" /></div>
      @else
        <p class="sc-note mt-3">Not enough play time recorded yet.</p>
      @endif
    </div>
  </section>

  @if ($d['directory'] !== [])
    <section class="mt-16">
      @foreach ($d['directory'] as $row)
        <a class="sc-dir" href="{{ $row['href'] }}"><span class="nm">{{ $row['name'] }}</span><span class="fact">{{ $row['fact'] }}</span><x-sc.glyph name="arrow" :size="18" /></a>
      @endforeach
    </section>
  @endif

  @unless ($signedIn)
    <section class="sc-panel mt-16 grid grid-cols-[minmax(0,1fr)] items-center gap-6 px-7 py-6 md:grid-cols-[minmax(0,1fr)_auto]">
      <div>
        <h2 class="sc-h" style="font-size:34px">Record your own characters</h2>
        <p class="mt-2 text-[17.5px]" style="max-width:62ch">The Scarlet addon records what you do in game. The desktop app uploads it, and your characters, sessions and feats show up here. Uploading works without an account; linking the app to an account lets you choose what is public.</p>
      </div>
      <div class="flex gap-3"><a href="/download" class="sc-btn">Get the app</a></div>
    </section>
  @endunless
</div>
</x-layouts.sc>
