<x-account.shell title="Sessions" current="/account/sessions">
@if ($page['bands'] === [])
  <p class="sc-note mt-6">No session has been recorded for your characters yet.</p>
@else
  @if (count($page['characters']) > 1)
    <form method="get" action="/account/sessions" class="ss-ctl">
      <select class="sc-select" name="character" aria-label="Character" data-autosubmit>
        <option value="">All characters</option>
        @foreach ($page['characters'] as $option)<option value="{{ $option['name'] }}" @selected($character?->name === $option['name'])>{{ App\View\Format::characterName($option['name']) }}</option>@endforeach
      </select>
    </form>
  @endif
  <div class="ss-list @if (count($page['characters']) <= 1) mt-6 @endif">
    @foreach ($page['bands'] as $band)
      <x-sc.session-band :band="$band" :hero="$before === null && $loop->first" />
    @endforeach
  </div>
  @if ($page['next'] !== null)
    <p class="ss-more"><a class="sc-btn quiet small" href="/account/sessions?{{ http_build_query(array_filter(['character' => $character?->name, 'before' => $page['next']])) }}">Show more</a></p>
  @endif
  <p class="ss-credit">Map art © Blizzard Entertainment. Map by <a href="https://github.com/openmap-world/openmap" rel="noopener">OpenMap</a>.</p>
@endif
</x-account.shell>
