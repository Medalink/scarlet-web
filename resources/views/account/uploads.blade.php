<x-account.shell title="Upload history" current="/account/storage">
  <p class="mt-6 text-[16px]"><a href="/account/storage">Back to storage</a></p>
@if ($history['uploads'] === [])
  <p class="sc-note mt-6">@if ($cursor === null)Nothing has been uploaded yet.@else Nothing is stored {{ $cursor->newer ? 'after' : 'before' }} this upload. <a href="/account/storage/history">Newest uploads</a>@endif</p>
@else
  <div class="mt-4 overflow-x-auto">
    <table class="w-full text-left text-[16px]" id="history">
      <thead class="sc-label"><tr><th class="py-2 pr-4 font-normal">Uploaded</th><th class="py-2 pr-4 font-normal">Character</th><th class="py-2 pr-4 text-right font-normal">Parts</th><th class="py-2 pr-4 text-right font-normal">Sessions</th><th class="py-2 text-right font-normal">Size</th></tr></thead>
      <tbody>
@foreach ($history['uploads'] as $upload)
        <tr class="border-t border-line"><td class="whitespace-nowrap py-2 pr-4">{{ \App\View\Dates::moment($upload['at']) }}</td><td class="py-2 pr-4">{{ \App\View\Format::characterName($upload['character']) }}</td><td class="py-2 pr-4 text-right">{{ \App\View\Format::number($upload['parts']) }}</td><td class="py-2 pr-4 text-right">{{ \App\View\Format::number($upload['sessions']) }}</td><td class="whitespace-nowrap py-2 text-right">{{ \App\View\Format::bytes($upload['bytes']) }}</td></tr>
@endforeach
      </tbody>
    </table>
  </div>
  <p class="mt-6 flex gap-6 text-[16px]">
@if ($history['newer'])<a href="/account/storage/history?{{ $history['newer']->query() }}" rel="prev">Newer</a>@endif
@if ($history['older'])<a href="/account/storage/history?{{ $history['older']->query() }}" rel="next">Older</a>@endif
  </p>
@endif
</x-account.shell>
