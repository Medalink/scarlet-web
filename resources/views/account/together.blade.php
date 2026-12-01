<x-account.shell title="Time together" current="/account/sessions">
  <p class="mt-6 text-[17.5px]">{{ App\View\Format::characterName($character->name) }} with {{ App\View\Format::characterName($who) }}</p>
@if ($together['sessions'] === 0)
  <p class="sc-note mt-4">No session of {{ App\View\Format::characterName($character->name) }} lists {{ App\View\Format::characterName($who) }} in its group.</p>
@else
  <x-sc.tiles :cols="3" class="mt-6" aria-label="Time together">
    <x-sc.tile label="Time grouped"><span class="sc-num">{{ App\View\Format::duration($together['seconds']) }}</span></x-sc.tile>
    <x-sc.tile label="Sessions"><span class="sc-num">{{ App\View\Format::number($together['sessions']) }}</span></x-sc.tile>
    <x-sc.tile label="Deaths in those sessions"><span class="sc-num">{{ App\View\Format::number($together['deaths']) }}</span></x-sc.tile>
  </x-sc.tiles>
@endif
</x-account.shell>
