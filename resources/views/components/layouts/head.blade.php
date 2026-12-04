@props(['title', 'description' => null, 'entries', 'preloads' => [], 'canonical' => null, 'index' => true, 'brand' => true, 'card' => null])
@php
    $image = rtrim((string) config('app.url'), '/').($card ?? '/share.png');
    $path = $canonical ?? rtrim(request()->getPathInfo(), '/');
    $path = $path === '' ? '/' : $path;
    $origin = rtrim((string) config('app.url'), '/');
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}{{ $brand ? ' | Scarlet' : '' }}</title>
@if ($description)
<meta name="description" content="{{ $description }}">
@endif
@if (! $index)
<meta name="robots" content="noindex">
@else
<link rel="canonical" href="{{ $origin.$path }}">
@endif
<meta property="og:site_name" content="Scarlet">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $title }}">
@if ($description)
<meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $origin.$path }}">
<meta property="og:image" content="{{ $image }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $card ? $title : 'Scarlet: a record of what you do in WoW Forever' }}">
<meta name="twitter:image" content="{{ $image }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#141416">
{{-- Cross-page transitions. Chromium decides at each sheet load whether the page opted in, so the opt-in sits inline
     ahead of every stylesheet: site.css, the fonts sheet and the page sheets can arrive in any order without cancelling it. --}}
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
<link rel="icon" href="/mark.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
@foreach (['martian-mono/files/martian-mono-latin-wdth-normal', 'sofia-sans/files/sofia-sans-latin-wght-normal', 'sofia-sans-extra-condensed/files/sofia-sans-extra-condensed-latin-wght-normal'] as $font)
<link rel="preload" href="{{ Vite::asset('node_modules/@fontsource-variable/'.$font.'.woff2') }}" as="font" type="font/woff2" crossorigin>
@endforeach
{{-- Module scripts a page names for an early fetch: the built files are immutable, so the worker's later request is served from cache. --}}
@foreach ($preloads as $href)
<link rel="modulepreload" href="{{ $href }}" fetchpriority="low">
@endforeach
@vite($entries)
