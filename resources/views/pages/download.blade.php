@php
$website = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Scarlet', 'url' => rtrim((string) config('app.url'), '/').'/'];
$channels = $page['channels'];
$first = $page['selected'];
$preview = $page['preview'];
$xpMax = max(array_map(array_sum(...), $preview['xpLevels']));
$arrow = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5v8M4.5 7.5L8 11l3.5-3.5M3 13.5h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp
<x-layouts.sc :title="$app['installer'] ? 'Scarlet for Windows, version '.$app['version'] : 'Scarlet for Windows'" description="Scarlet is an addon and desktop app for WoW Forever. The addon writes a timestamped line for each thing you do and keeps it on your PC." current="download" :brand="false" :styles="['resources/css/download.css']" :scripts="['resources/js/download.js']">
<script type="application/ld+json">@json($website)</script>
<div class="dl-page">
  <section class="dl-stage" aria-labelledby="h1">
    <svg class="dl-stage-art" data-dl-art preserveAspectRatio="xMidYMid slice" aria-hidden="true"></svg>
    <div class="wrap dl-hero">
    <div class="dl-hero-copy">
      <p @class(['dl-pill', 'is-beta' => $first['isBeta']]) data-dl-pill>{{ $first['pill'] }}</p>
      <h1 id="h1" class="sc-title dl-h1">Every kill, drop, and mile.<br><em>Yours to keep.</em></h1>
      <p class="dl-lead">Scarlet records what you do in WoW Forever and keeps it on your PC: sessions, maps, loot and {{ $page['featCount'] }} rarity feats. Uploading to the website is optional and off until you turn it on.@if ($app['installer']) The installer needs no administrator rights.@endif</p>
      <div class="dl-dock"@if (count($channels) > 1) data-dl-channels="{{ json_encode($channels, JSON_THROW_ON_ERROR) }}"@endif>
        @if (count($channels) > 1)
        <div class="dl-tabs" role="group" aria-label="Channel">
          @foreach ($channels as $channel)
          @php($active = $channel['key'] === $first['key'])
          <a href="{{ $channel['tabHref'] }}" data-dl-ch="{{ $channel['key'] }}"@if ($active) aria-current="true"@endif @class(['on' => $active, 'beta' => $channel['isBeta']])>{{ $channel['label'] }}@if ($channel['version']) <span class="dl-tab-ver sc-mono">{{ $channel['version'] }}</span>@endif</a>
          @endforeach
        </div>
        @endif
        <a href="{{ $first['href'] }}" @class(['sc-btn', 'dl-cta', 'beta' => $first['isBeta']]) data-dl-cta>{{ $first['buttonLabel'] }} {!! $arrow !!}</a>
        <p class="dl-meta" data-dl-meta>{{ $first['meta'] }}</p>
        <p class="dl-links" data-dl-links>@foreach ($first['links'] as $link)<a href="{{ $link['href'] }}">{{ $link['label'] }}</a> @endforeach</p>
      </div>
      <ul class="dl-facts">
        @foreach (['No admin rights needed', 'Auto-updates the addon', 'Uploading off by default', '100% free & open source'] as $fact)
        <li>{{ $fact }}</li>
        @endforeach
      </ul>
    </div>

    <div class="dl-visual">
    <div class="dl-win" data-dl-win>
      <div class="dl-win-bar">
        <span class="dl-brand"><span class="sc-mark" aria-hidden="true"></span><b>Scarlet</b></span>
        <span class="dl-rec sc-mono"><i aria-hidden="true"></i>Recording <span data-dl-clock>{{ $preview['clock'] }}</span></span>
        <div class="dl-win-tabs" role="group" aria-label="Preview">
          @foreach (['overview' => 'Overview', 'trail' => 'Trail', 'feats' => 'Feats'] as $key => $label)
          <button type="button" data-dl-tab="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" @class(['on' => $loop->first])>{{ $label }}</button>
          @endforeach
        </div>
      </div>

      <div class="dl-pane" data-dl-pane="overview">
        <div class="dl-who">
          <b>{{ $preview['character']['name'] }}</b>
          <span>{{ $preview['character']['line'] }}</span>
        </div>
        <div class="dl-xp" role="img" aria-label="{{ $preview['character']['progressPct'] }}% of the way to the next level"><i style="width:{{ $preview['character']['progressPct'] }}%"></i></div>
        <dl class="dl-eta">
          <div><dt>Next level</dt><dd>{{ $preview['character']['nextLevel'] }}</dd></div>
          <div><dt>Pace</dt><dd class="is-good">{{ $preview['character']['pace'] }}</dd></div>
          <div><dt>Treasury</dt><dd class="is-gold">{{ $preview['character']['treasury'] }}</dd></div>
        </dl>
        <p class="dl-cap">Experience by level</p>
        <div class="dl-bars" role="img" aria-label="Experience by level, stacked by kills, dungeon, quests and exploration">
          @foreach ($preview['xpLevels'] as $level)
          <div class="dl-col" style="--i:{{ $loop->index }}">@foreach ([['kill', 0], ['dungeon', 1], ['quest', 2], ['explore', 3]] as [$name, $i])<i class="c-{{ $name }}" style="height:{{ round($level[$i] / $xpMax * 100, 1) }}%"></i>@endforeach</div>
          @endforeach
        </div>
        <div class="sc-key dl-legend"><span style="--c:var(--s-kill)">Kills</span><span style="--c:var(--s-dungeon)">Dungeon</span><span style="--c:var(--s-quest)">Quests</span><span style="--c:var(--s-explore)">Explore</span></div>
        <div class="dl-tape sc-mono" data-dl-live data-dl-tape="{{ json_encode($preview['tape'], JSON_THROW_ON_ERROR) }}" aria-live="off" aria-label="scarlet.txt">
          <p>scarlet.txt</p>
          @foreach ($preview['trail']['tape'] as $line)<p>{{ $line }}</p>@endforeach
        </div>
      </div>

      <div class="dl-pane dl-pane-trail is-off" data-dl-pane="trail" inert>
        <div class="dl-map">
          <svg class="dl-map-art" data-dl-map-art aria-hidden="true"></svg>
          <svg class="dl-route" data-dl-route viewBox="0 0 300 200" aria-label="Route through {{ $preview['trail']['zone'] }}" role="img"></svg>
          <p class="dl-zone">{{ $preview['trail']['zone'] }}</p>
          <p class="dl-sum sc-mono">{{ $preview['trail']['summary'] }}</p>
        </div>
      </div>

      <div class="dl-pane dl-pane-feats is-off" data-dl-pane="feats" inert>
        <div class="dl-feat-grid">
          @foreach ($preview['feats'] as $feat)
          <div class="dl-feat">
            <x-crest :glyph="$feat['glyph']" :feat-key="$feat['key']" :tier="$feat['tier']" :size="44" :label="$feat['name'].', '.$feat['tierLabel']" />
            <span><b>{{ $feat['name'] }}</b><small class="t{{ $feat['tier'] }}">{{ $feat['tierLabel'] }}</small></span>
            <div class="dl-xp t{{ $feat['tier'] }}" role="img" aria-label="{{ $feat['pct'] }}% done"><i style="width:{{ $feat['pct'] }}%"></i></div>
          </div>
          @endforeach
        </div>
        <a href="/feats" class="dl-browse">Browse all {{ $page['featCount'] }} feats</a>
      </div>
    </div>
    <div class="dl-toast">
      <x-crest :glyph="$preview['toast']['glyph']" :feat-key="$preview['toast']['key']" :tier="$preview['toast']['tier']" :size="48" :label="$preview['toast']['name'].', '.ucfirst(strtolower($preview['toast']['tierLabel']))" />
      <span><small>{{ $preview['toast']['tierLabel'] }} FEAT</small><b>{{ $preview['toast']['name'] }}</b><em>{{ $preview['toast']['desc'] }}</em></span>
    </div>
    </div>
    </div>
  </section>

  <div class="wrap pb-20 dl-body">
  <section class="dl-strip" aria-label="Highlights">
    @foreach ([[$page['featCount'].' Feats', 'Across 5 rarity tiers'], ['DPS Math', 'Before/after every upgrade'], ['Atlas Firsts', 'Claim server discoveries'], ['100% Local', 'Sync only when you opt in']] as [$big, $small])
    <div><b>{{ $big }}</b><span>{{ $small }}</span></div>
    @endforeach
  </section>

  <section class="dl-pipe-sec" id="records" aria-labelledby="h-records">
    <h2 id="h-records" class="sc-h dl-h2">Three parts. Ready before your next login.</h2>
    <ol class="dl-pipe">
      <li class="dl-step">
        <span class="dl-n sc-mono">01</span>
        <h3>The addon</h3>
        <p>Writes a timestamped line for each thing that happens in game: a step, a cast, a kill, a death, a coin looted. It saves the lines in the game's SavedVariables folder and turns on the game's combat log at login unless you turn that off in the addon's settings.</p>
        <p class="dl-chip sc-mono">SavedVariables · compressed chunks</p>
      </li>
      <li class="dl-step">
        <span class="dl-n sc-mono">02</span>
        <h3>The desktop app</h3>
        <p>Reads those lines and the combat log into <code>Documents\Scarlet\out</code>, installs and updates the addon unless you installed it manually or with an addon manager, and draws your characters, sessions, feats, maps, charts and loot tables on your PC.</p>
        <p class="dl-chip sc-mono">Auto-updates the addon · history stays on your PC</p>
      </li>
      <li class="dl-step">
        <span class="dl-n sc-mono">03</span>
        <h3>The website</h3>
        <p>Optional community sync for levelling, deaths, feats, loot, maps, leaderboards and Atlas firsts once you link the app.</p>
        <button type="button" class="dl-switch" role="switch" aria-checked="false" data-dl-optin>
          <span class="dl-knob" aria-hidden="true"></span>
          <span><b data-dl-optin-state>Uploading: OFF</b><small data-dl-optin-note>Stays 100% on your PC</small></span>
        </button>
      </li>
    </ol>
  </section>

  <section class="dl-bento-sec" aria-labelledby="h-action">
    <h2 id="h-action" class="sc-h dl-h2">Get in on the action</h2>
    <div class="dl-bento">
      <article class="dl-card is-accent">
        <h3>Prove every gear upgrade</h3>
        <dl class="dl-delta">
          @foreach ($page['impact'] as $row)
          <div><dt>{{ $row['label'] }}</dt><dd class="sc-mono">{{ $row['from'] }} → {{ $row['to'] }} <b>{{ $row['change'] }}</b></dd></div>
          @endforeach
        </dl>
      </article>
      <article class="dl-card is-gold">
        <h3>Put your name on the Atlas</h3>
        <p>Be the first to record a custom item, creature or quest, and climb the boards.</p>
        <ul class="dl-links-pills">
          @foreach ([['Fastest to 60', '/leaderboards/fastest-to-60'], ['Hardcore deaths', '/hardcore-deaths'], ['World map', '/map'], ['Where to farm', '/market/farming'], ['Atlas', '/atlas']] as [$label, $href])
          <li><a href="{{ $href }}">{{ $label }}</a></li>
          @endforeach
        </ul>
      </article>
      @if ($app['zip'])
      <article class="dl-card dl-wide" id="addon-zip">
        <h3>Prefer the addon alone?</h3>
        <p>Unzip the <code>Scarlet</code> folder into <code>World of Warcraft\_forever_\Interface\AddOns</code>. The app detects a manual install and won't overwrite it.</p>
        <div class="dl-zip-row">
          <a class="sc-btn quiet" href="{{ $app['zip'] }}">Download addon zip</a>
          <button type="button" class="dl-copy sc-mono" data-dl-copy="World of Warcraft\_forever_\Interface\AddOns"><span>World of Warcraft\_forever_\Interface\AddOns</span><b data-dl-copy-state>Copy</b></button>
        </div>
      </article>
      @endif
    </div>
  </section>

  <section class="dl-privacy" id="never" aria-labelledby="h-never">
    <h2 id="h-never" class="sc-h dl-h2">Private by design: what Scarlet never records</h2>
    <p class="dl-intro">Scarlet keeps no text another player wrote. Where a window holds someone's words, it keeps a count, a name or a price instead. The only text it keeps is the note you type after <code>/scarlet pin</code>, the server's hardcore death notices, Scarlet's own error messages, and the game's own wording of items, spells, talents and quest objectives.</p>
    <div class="dl-guards">
      @foreach ([['Off until you say go', 'Nothing leaves your PC until you turn uploading on.'], ['No other player\'s text', 'Chat, mail and notes become counts, names and prices.'], ['Screenshots stay local', 'The app keeps small copies on your PC. No image is uploaded.']] as [$title, $text])
      <div class="dl-guard"><b>{{ $title }}</b><span>{{ $text }}</span></div>
      @endforeach
    </div>
    <div class="scroll-x mt-4"><table class="data">
      <thead><tr><th scope="col">Not recorded</th><th scope="col">Kept instead</th></tr></thead>
      <tbody>
        @foreach ($page['privacy']['highlights'] as $row)
        <tr><td>{{ $row['what'] }}</td><td @class(['wrap-cell' => $row['wrap']])>{{ $row['kept'] }}</td></tr>
        @endforeach
      </tbody>
    </table></div>
    <details class="dl-priv-more">
      <summary>Show all {{ count($page['privacy']['more']) }} remaining privacy rules (screenshots, auctions, UI errors, tickets, guild notes, calendar)</summary>
      <div class="scroll-x"><table class="data">
        <thead><tr><th scope="col">Not recorded</th><th scope="col">Kept instead</th></tr></thead>
        <tbody>
          @foreach ($page['privacy']['more'] as $row)
          <tr><td>{{ $row['what'] }}</td><td @class(['wrap-cell' => $row['wrap']])>{{ $row['kept'] }}</td></tr>
          @endforeach
        </tbody>
      </table></div>
    </details>
    <p class="dl-note">Your own chat is kept as counts too. Scarlet counts each <code>lol</code> and <code>rip</code> you type and stores the number, not the sentence.</p>
  </section>

  <section class="mt-14" id="release-notes" aria-labelledby="h-release-notes">
    <h2 id="h-release-notes" class="sc-h" style="font-size:36.5px">Release notes</h2>
    <x-release-notes :d="$notes" />
  </section>

  <section class="dl-band" aria-labelledby="h-band">
    <h2 id="h-band" class="sc-h">Jump in before your next login.</h2>
    <div class="dl-band-cta">
      <x-get-app :version="false" class="dl-band-btn" />
      <a href="/stats" class="sc-btn quiet">Browse live stats</a>
    </div>
  </section>
  </div>
</div>
</x-layouts.sc>
