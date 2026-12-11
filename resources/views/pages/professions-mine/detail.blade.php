@php($i = $d['detail'])
<section class="mod w5 last item-detail" aria-labelledby="h-item">
  <div class="mod-head"><h2 id="h-item">{{ $i['name'] }}</h2><a href="{{ $i['close'] }}">Close</a></div>
  <dl class="pair six">@foreach ($i['pair'] as $cell)<div @class(['off' => $cell['off']])><dt>{{ $cell['label'] }}</dt><dd>{{ $cell['value'] }}</dd></div>@endforeach</dl>
  @if ($i['reagents'] !== [])
  <h3>Reagents</h3>
  <div class="scroll-x"><table class="data" style="margin-top:0.6rem">
    <thead><tr><th>Reagent</th><th class="n">Quantity</th><th class="n">Each</th><th class="n">Cost</th></tr></thead>
    <tbody>@foreach ($i['reagents'] as $reagent)<tr><td>{{ $reagent['name'] }}@if ($reagent['vendor']) <small class="tag">vendor</small>@endif</td><td class="n">{{ $reagent['quantity'] }}</td><td class="n">{{ $reagent['each'] }}</td><td class="n">{{ $reagent['cost'] }}</td></tr>@endforeach</tbody>
  </table></div>
  @endif
  @if ($i['places'] !== [])
  <h3>Where you get it</h3>
  <x-rank :rows="$i['places']" />
  @endif
  @if ($i['sold'])
  <h3>Sold and held</h3>
  @if ($i['sold']['rows'] !== [])
  <x-rank :rows="$i['sold']['rows']" />
  @endif
  @if ($i['sold']['needs'])
  <p class="note">Sold and held needs {{ $i['sold']['needs'] }} shared. {{ $i['sold']['turn'] }} in <a href="{{ $i['sold']['account'] }}">What you share</a>.</p>
  @elseif ($i['sold']['pending'])
  <p class="note">Sold and held is not worked out yet.</p>
  @endif
  @endif
  @if ($i['characters'] !== [])
  <h3>By character</h3>
  <x-rank :rows="$i['characters']" />
  @endif
  @if ($i['price'])
  <h3>Market price, last 30 days</h3>
  <x-plot id="price" label="Median market price of the item on each day it was priced" :spec="$i['price']['spec']" />
  <p class="keys">@if ($i['price']['hauled'])<span><i></i>{{ $i['price']['hauled'] }}</span>@endif @if ($i['price']['average'])<span><i class="dash"></i>Your average, {{ $i['price']['average'] }}</span>@endif @if ($i['price']['now'])<span><i class="on"></i>Now, {{ $i['price']['now'] }}</span>@endif</p>
  @if ($i['price']['earlier'])<p class="note">{{ $i['price']['earlier'] }}</p>@endif
  <p class="note">Low {{ $i['price']['low'] }}, high {{ $i['price']['high'] }}. Prices from {!! \App\View\Pages\MarketCredit::names() !!}@if ($i['price']['scanned']), scans to {{ \App\View\Dates::moment($i['price']['scanned']) }}@endif.</p>
  @endif
</section>
