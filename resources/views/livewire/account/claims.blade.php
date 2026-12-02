<div>
  <div class="sc-set">
@foreach ($claims as $claim)
    <x-sc.set-row :title="$claim->name" wire:key="c-{{ $claim->id }}">
      <x-sc.toggle label="Hide my name on other players' pages" :checked="$claim->hidden" wire:change="setHidden({{ $claim->id }}, $event.target.checked)" />
    </x-sc.set-row>
@endforeach
  </div>
@if ($configured)
  <p class="mt-3"><a class="sc-btn quiet small" href="/auth/battlenet/claim">Claim characters with Battle.net</a></p>
@endif
</div>
