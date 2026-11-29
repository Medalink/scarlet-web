@foreach ($d['records'] as $record)
  <section class="mt-14">
    <h2 class="sc-h" style="font-size:34px">{{ $record['heading'] }}</h2>
    <div class="sc-panel mt-4 overflow-auto px-5 py-4">
      <table class="w-full text-[15.5px]">
        <thead><tr>@foreach ($record['table']['columns'] as $column)<th class="pb-1.5 pr-3 text-[13.5px] font-normal text-muted {{ ($column['numeric'] ?? false) ? 'text-right' : 'text-left' }}">{{ $column['label'] }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($record['table']['rows'] as $row)<tr class="border-t border-line">@foreach ($row['cells'] as $n => $cell)<td class="py-1.5 pr-3 {{ ($record['table']['columns'][$n]['numeric'] ?? false) ? 'text-right' : '' }}">@if (is_array($cell))<a href="{{ $cell['href'] }}">{{ $cell['text'] }}</a>@else{{ $cell }}@endif</td>@endforeach</tr>@endforeach</tbody>
      </table>
    </div>
    @foreach ($record['notes'] as $note)
      <p class="sc-note mt-3">{{ $note }}</p>
    @endforeach
  </section>
@endforeach
