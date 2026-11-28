<div>
@if ($characters === [])
  <p class="sc-note mt-4">No characters uploaded yet.</p>
@else
  <div @class(['sc-cards mt-4' => $mode === \App\Livewire\Account\Characters::CARDS, 'sc-set' => $mode !== \App\Livewire\Account\Characters::CARDS])>
@foreach ($characters as $character)
    <livewire:account.character-card :character="$character" :mode="$mode" :key="'character-'.$character['id']" />
@endforeach
  </div>
@endif
</div>
