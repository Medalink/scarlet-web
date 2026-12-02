{{-- The credit under a dungeon floor picture, for the dungeon page and the run page. floor: its `credit` (OpenMap's map drawer, or null) and `plan` (a plan drawn by Scarlet). --}}
@props(['floor'])
<figcaption>
  @if ($floor['plan'])Terrain © Blizzard Entertainment. Drawn by Scarlet.
  @elseif ($floor['credit'])Map drawn by {{ $floor['credit'] }} for <a href="https://github.com/openmap-world/openmap" rel="noopener">OpenMap</a>.
  @else Map art © Blizzard Entertainment. Map by <a href="https://github.com/openmap-world/openmap" rel="noopener">OpenMap</a>.
  @endif
</figcaption>
