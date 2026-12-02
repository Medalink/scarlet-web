<x-layouts.sc title="Scarlet: record everything you do in WoW Forever" description="Scarlet is a free addon, a Windows app and a community database for WoW Forever. Record your sessions, feats, loot and deaths, and see how every character levels." current="" canonical="/" :search="false" :styles="['resources/css/landing.css']" :scripts="['resources/js/landing.js']">
<div class="wrap lp pb-20 pt-12">
  <section class="lp-hero" aria-labelledby="lp-h1">
    <div class="lp-hero-copy">
      <h1 id="lp-h1" class="sc-title lp-h1">Record everything you do in WoW Forever</h1>
      <p class="lp-lead">Scarlet is a free addon that writes down every step, kill, loot and death, a Windows app that turns those lines into sessions, feats, maps and charts on your PC, and a community database that shows how every character levels.</p>
      <div class="lp-cta">
        <a href="/download" class="sc-btn lp-btn-lg">Download for Windows <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5v8M4.5 7.5L8 11l3.5-3.5M3 13.5h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        <a href="#app-features" class="sc-btn quiet lp-btn-lg">See all features</a>
      </div>
      <ul class="lp-facts">
        @foreach ($landing['facts'] as $fact)
          <li>{{ $fact }}</li>
        @endforeach
      </ul>
    </div>

    <div class="lp-replay sc-panel" data-lp-replay>
      <div class="lp-replay-bar">
        <p class="lp-replay-title"><b>Maren Ashlow</b> · Lv 40 Human Warrior · 38m in Stranglethorn Vale</p>
        <button type="button" class="sc-btn quiet small" data-lp-play>Play</button>
        <label class="sr-only" for="lp-scrub">Session position</label>
        <input id="lp-scrub" class="lp-scrub" type="range" min="0" max="100" step="any" value="94" data-lp-scrub>
        <span class="lp-clock sc-mono" data-lp-clock>35:43</span>
      </div>
      <div class="lp-map" data-lp-map>
        <svg class="lp-map-art" data-lp-hero-art aria-hidden="true"></svg>
        <canvas class="lp-map-canvas" data-lp-hero-canvas role="img" aria-label="Maren Ashlow's route through Stranglethorn Vale, with kills, a death, a quest turn-in, level-ups and a flight path"></canvas>
        <div class="lp-toast on" data-lp-toast>
          <x-crest glyph="level" feat-key="summit" :tier="3" :size="40" label="Summit, Epic" />
          <span><b>Summit</b><small>Epic · Level 40 reached</small></span>
        </div>
        <p class="lp-pill sc-mono" data-lp-summary>126 kills · 1 death · 3 level-ups</p>
      </div>
      <div class="lp-tape sc-mono" data-lp-tape aria-live="off" aria-label="scarlet.txt">
        <p>scarlet.txt</p>
        <p>30:24 Q Quest turned in +3,450 XP</p>
        <p>31:10 L Level 40 · Feat Summit (Epic)</p>
        <p>33:26 TF Flight path to Stormwind</p>
      </div>
    </div>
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

  <section class="lp-section" id="app-features" aria-labelledby="lp-h-app">
    <div class="lp-head">
      <h2 id="lp-h-app" class="sc-h">Inside the Windows desktop app</h2>
      <a href="/download" class="lp-more">Free download</a>
    </div>
    <div class="lp-bento">
      <article class="lp-card">
        <h3 class="lp-h3">Upgrade impact</h3>
        <p class="lp-sub"><b>{{ $landing['impact']['item'] }}</b> equipped at Lv {{ $landing['impact']['level'] }} · {{ $landing['impact']['fights'] }} fights</p>
        <dl class="lp-delta">
          @foreach ($landing['impact']['rows'] as $row)
            <div><dt>{{ $row['label'] }}</dt><dd class="sc-mono">{{ $row['from'] }} → {{ $row['to'] }} <b class="{{ $row['good'] ? 'lp-good' : 'lp-bad' }}">{{ $row['change'] }}</b></dd></div>
          @endforeach
        </dl>
      </article>

      <article class="lp-card" data-lp-planner="{{ json_encode($landing['planner'], JSON_THROW_ON_ERROR) }}">
        <div class="lp-card-top">
          <h3 class="lp-h3">Next hour planner</h3>
          <div class="sc-seg" role="group" aria-label="Plan for">
            @foreach ($landing['planner'] as $plan)
              <button type="button" data-lp-plan="{{ $plan['key'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" @class(['on' => $loop->first])>{{ $plan['label'] }}</button>
            @endforeach
          </div>
        </div>
        <div class="scroll-x"><table class="data lp-table"><thead><tr><th scope="col">Activity</th><th scope="col">Zone</th><th scope="col">XP an hour</th><th scope="col">Risk</th><th scope="col">Gold</th></tr></thead><tbody data-lp-plan-rows>
          @foreach ($landing['planner'][0]['rows'] as $row)
            <tr><td>{{ $row['activity'] }}</td><td>{{ $row['zone'] }}</td><td>{{ $row['xp'] }}</td><td>{{ $row['risk'] }}</td><td>{{ $row['gold'] }}</td></tr>
          @endforeach
        </tbody></table></div>
      </article>

      <article class="lp-card lp-wide">
        <div class="lp-card-top">
          <h3 class="lp-h3">{{ $landing['featCount'] }} feats across five rarity tiers</h3>
          <a href="/feats" class="lp-more">All feats</a>
        </div>
        <div class="lp-feats">
          @foreach ($landing['feats'] as $feat)
            <a href="/feats/{{ $feat['key'] }}" class="lp-feat">
              <x-crest :glyph="$feat['glyph']" :feat-key="$feat['key']" :tier="$feat['tier']" :size="64" :label="$feat['name'].', '.$feat['tierName']" />
              <b>{{ $feat['name'] }}</b>
              <span class="lp-tier t{{ $feat['tier'] }}">{{ $feat['tierName'] }}</span>
              <small>{{ $feat['sub'] }}</small>
            </a>
          @endforeach
        </div>
      </article>

      <article class="lp-card">
        <h3 class="lp-h3">Leveling race across your alts</h3>
        <div class="lp-chart" data-lp-race="{{ json_encode($landing['race'], JSON_THROW_ON_ERROR) }}" role="img" aria-label="Level against hours played for three characters"></div>
        <div class="sc-key mt-3">
          @foreach ($landing['race']['series'] as $one)
            <span style="--c:{{ $one['color'] }}">{{ $one['name'] }}</span>
          @endforeach
        </div>
      </article>

      <article class="lp-card" data-lp-ledger="{{ json_encode($landing['ledger'], JSON_THROW_ON_ERROR) }}">
        <h3 class="lp-h3">Ledger queries & in-game goals</h3>
        <div class="lp-chips" role="group" aria-label="Query">
          @foreach ($landing['ledger'] as $query)
            <button type="button" class="lp-chip" data-lp-query="{{ $query['key'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $query['label'] }}</button>
          @endforeach
        </div>
        <p class="lp-query sc-mono" data-lp-query-text>{{ $landing['ledger'][0]['query'] }}</p>
        <div class="scroll-x"><table class="data lp-table" data-lp-ledger-table>
          <thead><tr>@foreach ($landing['ledger'][0]['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
          <tbody>@foreach ($landing['ledger'][0]['rows'] as $row)<tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
      </article>

      <article class="lp-card lp-wide">
        <h3 class="lp-h3">Experience by level, pace ETAs & post-session recap</h3>
        <div class="sc-key mt-2"><span style="--c:var(--s-kill)">Kills</span><span style="--c:var(--s-quest)">Quests</span><span style="--c:var(--s-explore)">Exploration and other</span></div>
        <div class="lp-chart lp-xp" data-lp-xp="{{ json_encode($landing['xp'], JSON_THROW_ON_ERROR) }}"></div>
        <p class="lp-readout sc-mono" data-lp-xp-out>Hover or use arrow keys on a level.</p>
      </article>
    </div>
    <ul class="lp-pills">
      @foreach ($landing['alsoInApp'] as $item)
        <li>{{ $item }}</li>
      @endforeach
    </ul>
  </section>

  <section class="lp-section" id="web-features" aria-labelledby="lp-h-web">
    <div class="lp-head">
      <h2 id="lp-h-web" class="sc-h">What Scarlet Web unlocks across WoW Forever</h2>
      <a href="/stats" class="lp-more">All stats</a>
    </div>
    <form class="sc-bigsearch" role="search" action="/search"><x-sc.glyph name="search" :size="20" /><label class="sr-only" for="hub-q">Search</label><input id="hub-q" name="q" type="search" placeholder="Search a character, item, creature, zone or quest" class="w-full bg-transparent text-fg outline-none placeholder:text-muted"></form>
    @if ($d['tiles'] !== [])
      <div class="sc-grid lp-tiles mt-6">
        @foreach ($d['tiles'] as $tile)
          <x-sc.tile :label="$tile['label']" :value="$tile['value']" :unit="$tile['unit']" :sub="$tile['sub']" />
        @endforeach
      </div>
    @endif

    <div class="lp-pulse" data-pulse>
      <div class="flex flex-wrap items-baseline gap-4">
        <h3 class="sc-h" style="font-size:31.5px">Azeroth today</h3>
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
    </div>

    <div class="lp-bento mt-8">
      <article class="lp-card lp-wide" data-lp-world>
        <div class="lp-card-top">
          <h3 class="lp-h3">Interactive world map: trails, death heatmaps & timelapse</h3>
          <div class="sc-seg" role="group" aria-label="Map layer">
            <button type="button" data-lp-layer="trails" aria-pressed="true" class="on">Trails</button>
            <button type="button" data-lp-layer="deaths" aria-pressed="false">Death heatmap</button>
            <button type="button" data-lp-layer="traffic" aria-pressed="false">Player traffic</button>
          </div>
        </div>
        <div class="lp-map lp-map-world">
          <svg class="lp-map-art" data-lp-world-art aria-hidden="true"></svg>
          <canvas class="lp-map-canvas" data-lp-world-canvas role="img" aria-label="The world map with the selected layer"></canvas>
        </div>
        <p class="lp-caption">Every recorded route, death and visit, drawn on the game's own survey maps. <a href="/map">Open the world map</a></p>
      </article>

      <article class="lp-card">
        <div class="lp-card-top">
          <h3 class="lp-h3">Where to farm & observed drop rates</h3>
        </div>
        <div class="scroll-x"><table class="data lp-table"><thead><tr><th scope="col">Source</th><th scope="col">Kind</th><th scope="col">Gold an hour</th><th scope="col">Windows</th><th scope="col">Hours</th></tr></thead><tbody>
          @foreach ($landing['farming'] as $row)
            <tr><td>{{ $row['source'] }}</td><td>{{ $row['kind'] }}</td><td>{{ $row['gold'] }}</td><td>{{ $row['windows'] }}</td><td>{{ $row['hours'] }}</td></tr>
          @endforeach
        </tbody></table></div>
        <p class="lp-links"><a href="/market/farming">Where to farm</a> <a href="/loot">Loot and drop rates</a></p>
      </article>

      <article class="lp-card">
        <h3 class="lp-h3">Hardcore death replays</h3>
        <p class="lp-sub"><b>{{ $landing['deathReplay']['who'] }}</b></p>
        <div class="scroll-x"><table class="data lp-table"><thead><tr><th scope="col">Before death</th><th scope="col">Source</th><th scope="col">Damage</th><th scope="col">Health left</th></tr></thead><tbody>
          @foreach ($landing['deathReplay']['rows'] as $row)
            <tr><td class="sc-mono">{{ $row['at'] }}</td><td>{{ $row['source'] }}</td><td>{{ $row['hit'] }}</td><td>{{ $row['hp'] }}</td></tr>
          @endforeach
        </tbody></table></div>
        <p class="lp-links"><a href="/hardcore-deaths">Hardcore deaths</a></p>
      </article>

      <article class="lp-card lp-wide">
        <h3 class="lp-h3">Levelling curves, danger spikes & ruleset comparison</h3>
        <div class="lp-two">
          <div>
            @if ($d['curve'])
              <h4 class="lp-h4">How long each level takes</h4>
              <div class="sc-key mt-2"><span style="--c:var(--accent)">Median</span><span style="--c:var(--fg)">Fastest tenth</span><span style="--c:rgba(255,255,255,0.14)">Middle half</span></div>
              <div class="mt-3" data-line="{{ json_encode($d['curve']['spec'], JSON_THROW_ON_ERROR) }}" data-h="260" style="min-height:260px"></div>
              @if ($d['curve']['sentence'])<p class="sc-say mt-3">{!! $d['curve']['sentence'] !!}</p>@endif
            @else
              <h4 class="lp-h4">How long each level takes</h4>
              <div class="lp-chart" data-lp-curve-demo role="img" aria-label="Illustrative curve of hours played against level"></div>
              <p class="sc-note mt-2">Illustrative until players upload.</p>
            @endif
          </div>
          <div>
            @if ($d['deaths'])
              <h4 class="lp-h4">Deaths an hour, by level</h4>
              <div class="mt-5" data-cols="{{ json_encode($d['deaths']['spec'], JSON_THROW_ON_ERROR) }}" data-h="200" style="min-height:200px"></div>
              <p class="sc-say mt-3">{!! $d['deaths']['sentence'] !!}</p>
            @else
              <h4 class="lp-h4">Deaths an hour, by level</h4>
              <div class="lp-chart" data-lp-deaths-demo role="img" aria-label="Illustrative columns of deaths an hour against level"></div>
              <p class="sc-note mt-2">Illustrative until players upload.</p>
            @endif
            @if ($d['classes'] !== [])
              <h4 class="lp-h4 mt-6">Characters by class</h4>
              <x-sc.bars class="mt-3" :rows="$d['classes']" :of="$d['classTotal']" />
            @endif
          </div>
        </div>
        <p class="lp-links"><a href="/stats">Levelling stats</a> <a href="/stats/compare">Compare rulesets</a></p>
      </article>
    </div>

    @if ($d['fastest'] !== [] || $d['clean'] !== [] || $d['heat'])
      <div class="lp-podiums">
        @foreach ([['Fastest to 60', $d['fastest'], '/leaderboards/fastest-to-60'], ['Highest level without dying', $d['clean'], '/leaderboards/highest-level-without-dying']] as [$title, $rows, $href])
          @if ($rows !== [])
            <div>
              <div class="flex items-baseline"><h3 class="sc-h" style="font-size:29.5px">{{ $title }}</h3><a href="{{ $href }}" class="ml-auto text-[16px]">Board</a></div>
              <div class="mt-3">
                @foreach ($rows as $row)
                  <a href="{{ $row['href'] }}" class="sc-pod"><span class="n {{ $row['tone'] }}">{{ $row['n'] }}</span><span><span class="sc-cls" style="--cls:{{ $row['color'] }}"></span> {{ $row['name'] }}</span><span class="sc-mono">{{ $row['value'] }}</span></a>
                @endforeach
              </div>
            </div>
          @endif
        @endforeach
        @if ($d['heat'])
          <div>
            <h3 class="sc-h" style="font-size:29.5px">When everyone plays</h3>
            <div class="mt-4"><x-week-heat :spec="$d['heat']['spec']" :line="$d['heat']['line']" /></div>
          </div>
        @endif
      </div>
    @endif

    <div class="lp-dir-grid">
      @foreach ($landing['directory'] as $row)
        <a class="lp-dir" href="{{ $row['href'] }}"><b>{{ $row['name'] }}</b><span>{{ $row['fact'] }}</span><x-sc.glyph name="arrow" :size="18" /></a>
      @endforeach
    </div>
  </section>

  <section class="lp-section" id="how-it-works" aria-labelledby="lp-h-loop">
    <h2 id="lp-h-loop" class="sc-h">Addon, desktop app, and optional web sync</h2>
    <ol class="lp-loop">
      @foreach ($landing['loop'] as $step)
        <li class="lp-card"><span class="lp-n sc-mono">{{ $step['n'] }}</span><h3 class="lp-h3">{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></li>
      @endforeach
    </ol>
    <div class="lp-privacy">
      @foreach ($landing['privacy'] as $item)
        <div><b>{{ $item['title'] }}</b><span>{{ $item['text'] }}</span></div>
      @endforeach
      <a href="/download#never" class="lp-more">What Scarlet never records</a>
    </div>
  </section>

  <section class="lp-band" id="download" aria-labelledby="lp-h-dl">
    <h2 id="lp-h-dl" class="sc-h">Download Scarlet free for Windows</h2>
    <p class="lp-lead">The installer needs no administrator rights, installs the addon for WoW Forever and keeps it current. Uploading stays off until you turn it on.</p>
    <div class="lp-cta"><a href="/download" class="sc-btn lp-btn-lg">Download for Windows <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5v8M4.5 7.5L8 11l3.5-3.5M3 13.5h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></a></div>
    @if ($app['installer'])
      <p class="lp-meta">{{ $app['prerelease'] ? 'Beta version' : 'Version' }} {{ $app['version'] }}@if ($app['date']) · {{ \App\View\Dates::day($app['date']) }}@endif · Windows only{{ $app['installer_size'] ? ' · '.number_format($app['installer_size'] / 1048576, 1).' MB' : '' }} · Signed with Authenticode</p>
    @else
      <p class="lp-meta">The newest version could not be looked up just now.</p>
    @endif
    <p class="lp-links">@if ($app['zip'])<a href="{{ $app['zip'] }}">Addon zip</a>@endif <a href="{{ $app['releases'] }}">All releases on GitHub</a></p>
  </section>
</div>
</x-layouts.sc>
