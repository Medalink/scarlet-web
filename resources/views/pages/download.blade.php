@php
$website = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Scarlet', 'url' => rtrim((string) config('app.url'), '/').'/'];
@endphp
<x-layouts.sc :title="$app['installer'] ? 'Scarlet for Windows, version '.$app['version'] : 'Scarlet for Windows'" description="Scarlet is an addon and desktop app for WoW Forever. The addon writes a timestamped line for each thing you do and keeps it on your PC." current="download" :brand="false">
<script type="application/ld+json">@json($website)</script>
<div class="wrap pb-20 dl">
  <section class="border-b border-line pb-8 pt-10" aria-labelledby="h1">
    <h1 id="h1" class="sc-title" style="font-size:clamp(48px,6vw,66px)">Scarlet for Windows{{ $app['installer'] ? ', version '.$app['version'] : '' }}</h1>
    <p class="mt-3 max-w-[62ch] text-[17.5px]">Scarlet records what you do in WoW Forever and keeps it on your PC. Uploading to the website is optional and off until you turn it on.@if ($app['installer']) The installer needs no administrator rights. The app installs the addon for WoW Forever and keeps it current, unless you installed the addon yourself or with an addon manager.@endif</p>
    <div class="dl-get mt-6">
      <x-get-app :version="false" class="dl-btn-lg" />
      @if ($app['installer'])
      <p class="dl-meta">{{ $app['prerelease'] ? 'Beta version' : 'Version' }} {{ $app['version'] }}@if ($app['date']) · {{ \App\View\Dates::day($app['date']) }}@endif · Windows only{{ $app['installer_size'] ? ' · '.number_format($app['installer_size'] / 1048576, 1).' MB' : '' }} · Signed with Authenticode</p>
      @else
      <p class="dl-meta">The newest version could not be looked up just now.</p>
      @endif
      <p class="dl-links">@if ($app['zip'])<a href="{{ $app['zip'] }}">Addon zip</a>@endif @if ($app['sums'])<a href="{{ $app['sums'] }}">SHA256SUMS.txt</a>@endif <a href="{{ $app['releases'] }}">All releases on GitHub</a></p>
    </div>
    @if ($app['beta'])
    @php($beta = $app['beta'])
    <div class="dl-get mt-8">
      <a class="sc-btn beta" href="{{ $beta['installer'] }}">Download beta for Windows
        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5v8M4.5 7.5L8 11l3.5-3.5M3 13.5h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </a>
      <p class="dl-meta">Beta version {{ $beta['version'] }}@if ($beta['date']) · {{ \App\View\Dates::day($beta['date']) }}@endif · Windows only{{ $beta['installer_size'] ? ' · '.number_format($beta['installer_size'] / 1048576, 1).' MB' : '' }}</p>
      <p class="dl-links">@if ($beta['zip'])<a href="{{ $beta['zip'] }}">Addon zip</a>@endif @if ($beta['sums'])<a href="{{ $beta['sums'] }}">SHA256SUMS.txt</a>@endif <a href="/download?channel={{ \App\View\Pages\ReleaseNotesPage::CHANNEL_BETA }}#release-notes">Beta release notes</a></p>
    </div>
    @endif
    @if ($app['zip'])<p class="mt-4 max-w-[72ch] text-muted">The addon zip holds the addon alone: unzip the <code>Scarlet</code> folder into <code>World of Warcraft\_forever_\Interface\AddOns</code>.</p>@endif
  </section>

  <section class="mt-14" aria-labelledby="h-records">
    <h2 id="h-records" class="sc-h" style="font-size:36.5px">What Scarlet records</h2>
    <div class="mt-4">
      @foreach ([['The addon', 'Writes a timestamped line for each thing that happens in game: a step, a cast, a kill, a death, a coin looted. It saves the lines in the game\'s SavedVariables folder and turns on the game\'s combat log at login unless you turn that off in the addon\'s settings.', '/leaderboards'], ['The app', 'Reads those lines and the combat log, keeps its own copy in Documents\\Scarlet\\out and draws your characters, sessions, feats, maps, charts and loot tables. It runs on your PC.', '/stats'], ['The website', 'Shows what players chose to upload: levelling, deaths, feats, loot and maps for everyone, and your own characters once you link the app.', '/']] as [$name, $text, $href])
        <div class="sc-dir"><span class="nm">{{ $name }}</span><span class="fact">{{ $text }}</span><span></span></div>
      @endforeach
    </div>
  </section>

  <section class="mt-14" id="never" aria-labelledby="h-never">
    <h2 id="h-never" class="sc-h" style="font-size:36.5px">What Scarlet never records</h2>
    <p class="mt-2 max-w-[70ch]">Scarlet keeps no text another player wrote. Where a window holds someone's words, it keeps a count, a name or a price instead. The only text it keeps is the note you type after <code>/scarlet pin</code>, the server's hardcore death notices, Scarlet's own error messages, and the game's own wording of items, spells, talents and quest objectives.</p>
    <div class="scroll-x mt-4"><table class="data">
      <thead><tr><th scope="col">Not recorded</th><th scope="col">Kept instead</th></tr></thead>
      <tbody>
        <tr><td>Chat text and whispers</td><td>Message and word counts per channel.</td></tr>
        <tr><td>Mail subjects and bodies</td><td>Who sent or received it, the money and the items.</td></tr>
        <tr><td>Auction notification text</td><td>The item, the count and the price.</td></tr>
        <tr><td>The text of UI errors</td><td>The error's name and how often it appeared.</td></tr>
        <tr><td>Support ticket and report text, and who a report was about</td><td>That a report was sent, and its type.</td></tr>
        <tr><td>Guild notes, the message of the day and rank names</td><td>Your rank number, and whether you are an officer or the leader.</td></tr>
        <tr><td>Calendar titles, friend notes and group finder comments</td><td>Counts: invites waiting, list sizes, listings found.</td></tr>
        <tr><td>Other players' account names and account friend tags</td><td class="wrap-cell">Character names, with their guild where the game shows it: players you group, trade, mail or roll against, friends and ignored players, players you inspect and the gear they wear, players a /who search lists, other rows of a battleground scoreboard, and the character a hardcore death notice names. For players in your fights, the character GUID the combat log gives too.</td></tr>
        <tr><td>Screenshot images</td><td class="wrap-cell">The file name and the time. Scarlet takes screenshots only if you turn on "Take screenshots at key moments" in Settings. The app shows your screenshots on your PC and keeps small copies there; no image is uploaded.</td></tr>
      </tbody>
    </table></div>
    <p class="mt-4 max-w-[70ch] text-fg">Your own chat is kept as counts too. Scarlet counts each <code>lol</code> and <code>rip</code> you type and stores the number, not the sentence.</p>
  </section>

  <section class="mt-14" id="release-notes" aria-labelledby="h-release-notes">
    <h2 id="h-release-notes" class="sc-h" style="font-size:36.5px">Release notes</h2>
    <x-release-notes :d="$notes" />
  </section>
</div>
</x-layouts.sc>
