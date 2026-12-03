<ul class="dated timeline">
  @foreach ($items as $item)<li><span class="when">{{ $item['at'] }}</span><span>{{ $item['label'] }}@if ($item['note'])<small> · {{ $item['note'] }}</small>@endif</span></li>@endforeach
</ul>
