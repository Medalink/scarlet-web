@props(['band', 'hero' => false])
@php
    use App\Support\RateKind;
    use App\View\Dates;
    use App\View\Format;
    use App\View\Sc\BandView;
    use App\View\Sc\ClassColor;

    $rate = $band->headline();
    $bars = $hero ? BandView::bars($band->columns) : [];
    $totals = array_map(fn (array $total): array => [Format::number($total[0]), $total[1]], $band->totals);
    if ($rate && $rate['kind'] === RateKind::Gold) {
        $totals = [...$totals, ...BandView::coins($band->earned, $band->spent)];
    }
@endphp
<a {{ $attributes->class(['ss', 'ss-hero' => $hero]) }} href="{{ $band->href }}">
  <div @class(['ss-map', 'ss-bare' => ! $band->map])>
    @if ($band->map)<div class="ss-draw" data-route="{{ json_encode($band->map, JSON_THROW_ON_ERROR) }}" data-route-lazy="{{ BandView::MOST_TILES }}" data-route-foot="{{ BandView::ZONE_STRIP }}"></div>@endif
    @if ($band->zone)<span class="ss-zone">{{ $band->zone['name'] }}@if ($band->zone['more'] > 0)<i>+{{ $band->zone['more'] }} {{ $band->zone['more'] === 1 ? 'zone' : 'zones' }}</i>@endif</span>@endif
  </div>
  <div class="ss-body">
    <p class="ss-when">{{ Dates::dayTime($band->start) }} to {{ Dates::clock($band->end) }} · {{ Format::duration($band->played) }}</p>
    <h2 class="ss-title">{{ $band->title['text'] }}</h2>
    <div class="ss-line">
      <div class="ss-cast">
        @foreach ($band->cast as $member)
          <span><i style="background:{{ ClassColor::of($member['class']) }}"></i><b>{{ Format::characterName($member['name']) }}</b>{{ BandView::level($member['level']) }}@if (count($band->cast) > 1) · {{ Format::duration($member['played']) }}@endif @if (! $loop->first && $member['rate']) · {{ BandView::text($member['rate']) }}@endif</span>
        @endforeach
      </div>
      @if ($totals !== [])<p class="ss-totals">@foreach ($totals as [$value, $label]){{ $value }} {{ $label }}@unless ($loop->last) · @endunless @endforeach</p>@endif
    </div>
    @if ($band->mates)
      <p class="ss-with"><em>With</em>@foreach ($band->mates['top'] as $mate)<span @if ($mate['friend'] || $mate['guild']) title="{{ implode(', ', array_filter([$mate['friend'] ? 'Friend' : '', $mate['guild'] ? 'Guild' : ''])) }}" @endif><i style="background:{{ ClassColor::of($mate['class']) }}"></i>{{ Format::characterName($mate['name']) }}</span>@endforeach @if ($band->mates['more'] > 0)<em>+{{ $band->mates['more'] }} more</em>@endif</p>
    @endif
  </div>
  @if ($rate)
    <div class="ss-rate">
      <b>{{ BandView::figure($rate) }}</b><span>{{ $rate['kind']->label() }}</span>
      @if ($bars !== [])
        <svg @class(['gold' => $rate['kind'] === RateKind::Gold]) viewBox="0 0 {{ BandView::COLUMNS_WIDTH }} {{ BandView::COLUMNS_HEIGHT }}" preserveAspectRatio="none" aria-hidden="true">
          @foreach ($bars as $bar)<rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $bar['height'] }}" @class(['none' => $bar['empty']])/>@endforeach
        </svg>
      @endif
    </div>
  @endif
</a>
