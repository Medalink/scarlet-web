<div>
  <div class="sc-set">
@foreach ($providers as $provider)
@if (isset($linked[$provider->value]))
    <x-sc.set-row :title="$provider->label()" :body="\App\View\Dates::join('Linked ', \App\View\Dates::moment($linked[$provider->value]->created_at), ' · '.($linked[$provider->value]->battletag === null ? '' : $linked[$provider->value]->battletag.' · ').$linked[$provider->value]->signInKey())" wire:key="m-{{ $provider->value }}">
      <span class="sc-state on">Linked</span>
    </x-sc.set-row>
@else
    <x-sc.set-row :title="$provider->label()" body="Not linked." wire:key="m-{{ $provider->value }}">
@if ($provider->isConfigured())
      <a class="sc-btn quiet small" href="/auth/{{ $provider->value }}/redirect">Link</a>
@else
      <span class="sc-state">Not set up on this server</span>
@endif
    </x-sc.set-row>
@endif
@endforeach
  </div>
</div>
