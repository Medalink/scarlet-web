{{-- The head of a page: the h1, a line of facts (slot `sub`), anything between them (slot `body`) and the filters on the right (slot `filters`). With `wrap`, filters too wide to sit beside the h1 move below it. --}}
@props(['title', 'class' => null, 'single' => false, 'rule' => true, 'wrap' => false])
<section @class(['gap-x-12 gap-y-4 pb-6 pt-10', 'grid items-end grid-cols-[minmax(0,1fr)] md:grid-cols-[minmax(0,1fr)_auto]' => ! $wrap, 'flex flex-wrap items-end' => $wrap, 'border-b border-line' => $rule]) aria-labelledby="h1">
  <div @class(['min-w-0', 'grow basis-full md:basis-auto' => $wrap])>
    <h1 id="h1" @class(['sc-title', $class]) style="font-size:clamp(48px,6vw,66px)">{{ $title }}</h1>
    @isset($body){{ $body }}@endisset
    @if (isset($sub) && trim((string) $sub) !== '')<p class="mt-3 max-w-[62ch] text-[17.5px]">{{ $sub }}</p>@endif
  </div>
  @isset($filters)<div @class(['flex min-w-0 flex-wrap items-center gap-3 md:justify-end', 'md:ml-auto' => $wrap])>{{ $filters }}</div>@endisset
</section>
