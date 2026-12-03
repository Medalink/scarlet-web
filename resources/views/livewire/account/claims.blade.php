<div>
  <div class="sc-set">
@foreach ($claims as $claim)
    <x-sc.set-row :title="$claim->name" :body="'Off: other players\' pages show “a player” in place of '.$claim->name.', and its Battle.net data is deleted.'" wire:key="c-{{ $claim->id }}">
      <span @class(['sc-state', 'on' => ! $claim->hidden])>{{ $claim->hidden ? 'Hidden' : 'Shown' }}</span>
      <x-sc.toggle :label="'Show '.$claim->name.' on other players\' pages'" :checked="! $claim->hidden" wire:change="setShown({{ $claim->id }}, $event.target.checked)" />
    </x-sc.set-row>
@endforeach
  </div>
@if ($configured)
  <p class="mt-3"><a class="sc-btn quiet small" href="/auth/battlenet/claim">Claim characters with Battle.net</a></p>
@endif
</div>
