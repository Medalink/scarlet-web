@php($g = $d['gear'])
<section id="gear" class="gear" aria-labelledby="h-gear">
  <h2 id="h-gear">Gear</h2>
  <div class="gear-sheet">
    <ul class="gear-col left" aria-label="Left slots">
      @foreach ($g['left'] as $tile)@include('character.gear-slot', ['tile' => $tile])@endforeach
    </ul>
    <div class="gear-mid">
      <h3>{{ $g['mid']['name'] }}</h3>
      @if ($g['mid']['line'] !== '')<p>{{ $g['mid']['line'] }}</p>@endif
      @if ($g['mid']['groups'] !== [])
        <div class="gear-stats">
          @foreach ($g['mid']['groups'] as $group)
            <section>
              <h4>{{ $group['title'] }}</h4>
              <dl>
                @foreach ($group['rows'] as $row)<dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd>@endforeach
              </dl>
            </section>
          @endforeach
        </div>
      @endif
    </div>
    <ul class="gear-col right" aria-label="Right slots">
      @foreach ($g['right'] as $tile)@include('character.gear-slot', ['tile' => $tile])@endforeach
    </ul>
    <ul class="gear-wpn" aria-label="Weapons">
      @foreach ($g['weapons'] as $tile)@include('character.gear-slot', ['tile' => $tile])@endforeach
    </ul>
  </div>
</section>
