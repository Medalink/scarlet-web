@props(['id', 'name', 'classKey', 'public', 'economy', 'sessions'])
<dialog id="privacy-{{ $id }}" class="sc-dialog" aria-labelledby="privacy-{{ $id }}-title" wire:ignore.self>
  <div class="bar">
    <h2 id="privacy-{{ $id }}-title" class="sc-h" style="font-size:34px"><span class="sc-cls" style="--cls:{{ \App\View\Sc\ClassColor::of($classKey) }}"></span> {{ $name }}</h2>
    <button type="button" class="sc-btn quiet small" data-dialog-close>Close</button>
  </div>
  <div class="sc-set">
    <x-sc.set-row title="Public page" :body="'Off: only you can open the pages of '.$name.'.'">
      <span @class(['sc-state', 'on' => $public])>{{ $public ? 'Public' : 'Private' }}</span>
      <x-sc.toggle :label="'Public page for '.$name" :checked="$public" wire:change="setPublic($event.target.checked)" />
    </x-sc.set-row>
    <x-sc.set-row title="Show gold and trades" :body="$public ? 'Off: visitors see no balance, vendors, auctions, mail or trades for '.$name.'.' : 'Needs a public page.'">
      <x-sc.toggle :label="'Show economy for '.$name" :checked="$economy" :disabled="! $public" wire:change="setEconomy($event.target.checked)" />
    </x-sc.set-row>
    <x-sc.set-row title="Show session pages" :body="$public ? 'Off: visitors cannot open the pages of single sessions of '.$name.'. The map and its trails follow the public page.' : 'Needs a public page.'">
      <x-sc.toggle :label="'Show sessions for '.$name" :checked="$sessions" :disabled="! $public" wire:change="setSessions($event.target.checked)" />
    </x-sc.set-row>
  </div>
</dialog>
