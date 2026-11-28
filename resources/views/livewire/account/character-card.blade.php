@php
    $name = \App\View\Format::characterName($card['name']);
    $detail = \App\View\Dates::implode(' · ', array_values(array_filter([\App\View\Format::character($card['level'], $card['race'], $card['class']), $card['ruleset']])));
    $state = $isPublic
        ? 'Public page · '.($showEconomy ? 'gold and trades shown' : 'gold and trades hidden').' · '.($showSessions ? 'session pages shown' : 'session pages hidden')
        : 'Private page. Only you can open it.';
@endphp
<div class="contents">
@if ($mode === \App\Livewire\Account\Characters::CARDS)
  <article class="sc-card" style="--cls:{{ \App\View\Sc\ClassColor::of($card['class']) }}">
    <div>
      <div class="flex items-baseline gap-3"><a class="nm" href="/c/{{ rawurlencode($card['name']) }}">{{ $name }}</a><span @class(['sc-state', 'on' => $isPublic])>{{ $isPublic ? 'Public' : 'Private' }}</span></div>
      <p class="sc-sub mt-1">{{ $detail }}</p>
    </div>
    <dl class="facts">
      <div><dt class="sc-label">Sessions</dt><dd class="sc-num sc-num-md">{{ \App\View\Format::number($card['sessions']) }}</dd></div>
      <div><dt class="sc-label">Played</dt><dd class="sc-num sc-num-md">{{ \App\View\Format::hours($card['played_seconds'], false) }}</dd></div>
    </dl>
    <div class="foot">
      <span class="text-[14.5px] text-muted">{{ $card['last_upload'] ? \App\View\Dates::join('Last upload ', \App\View\Dates::moment($card['last_upload'])) : 'Nothing uploaded yet' }}</span>
      <button type="button" class="sc-btn quiet small" data-dialog-open="privacy-{{ $card['id'] }}" aria-label="Privacy of {{ $name }}">Privacy</button>
    </div>
  </article>
@else
  <x-sc.set-row :title="$name" :href="'/c/'.rawurlencode($card['name'])" :body="$state">
    <span @class(['sc-state', 'on' => $isPublic])>{{ $isPublic ? 'Public' : 'Private' }}</span>
    <button type="button" class="sc-btn quiet small" data-dialog-open="privacy-{{ $card['id'] }}" aria-label="Privacy of {{ $name }}">Privacy</button>
  </x-sc.set-row>
@endif
  <x-account.character-dialog :id="$card['id']" :name="$name" :class-key="$card['class']" :public="$isPublic" :economy="$showEconomy" :sessions="$showSessions" />
</div>
