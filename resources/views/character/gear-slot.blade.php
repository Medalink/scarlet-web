@if ($tile['empty'])
  <li class="gear-slot empty" data-slot="{{ $tile['slot'] }}"><span class="gear-ico" role="img" aria-label="{{ $tile['aria'] }}"></span><div class="gear-txt"><span class="gear-name">{{ $tile['label'] }}</span></div></li>
@else
  <li @class(['gear-slot', (string) $tile['q'] => $tile['q'] !== null]) data-slot="{{ $tile['slot'] }}">
    <button type="button" class="gear-ico" aria-label="{{ $tile['aria'] }}" aria-expanded="false" aria-describedby="gear-tip-{{ $tile['slot'] }}">@if ($tile['icon'])<img src="{{ $tile['icon'] }}" alt="" width="42" height="42" loading="lazy">@endif</button>
    <div class="gear-tip" id="gear-tip-{{ $tile['slot'] }}" role="tooltip">
      @foreach ($tile['tip'] as $line)<p @class(['h' => $loop->first, 'ench' => $line['note']])>{{ $line['text'] }}</p>@endforeach
    </div>
    <div class="gear-txt"><a class="gear-name" href="{{ $tile['href'] }}">{{ $tile['name'] }}</a>@if ($tile['sub'])<span class="gear-sub">{{ $tile['sub'] }}</span>@endif</div>
  </li>
@endif
