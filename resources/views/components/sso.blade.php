{{-- Sign-in providers. providers: [['label' => 'Continue with Battle.net', 'href', 'icon' => 'battlenet|development']].
     'disabled' => true shows the button off with a line under it; 'form' => '/path' makes it a POST button with a CSRF token. --}}
@props(['providers'])
@php
    $icons = [
        'battlenet' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="#f0f1f3" stroke-width="2"/><path d="M12 3c3 3.500 3 14.500 0 18M12 3c-3 3.500-3 14.500 0 18M3.500 9h17M3.500 15h17" fill="none" stroke="#f0f1f3" stroke-width="1.4"/></svg>',
        'development' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.500 7 3.500 12l5 5M15.500 7l5 5-5 5" fill="none" stroke="#f0f1f3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    ];
@endphp
<div class="sso">
@foreach ($providers as $provider)
@if ($provider['disabled'] ?? false)
  <button type="button" disabled>{!! $icons[$provider['icon']] !!}{{ $provider['label'] }}</button>
  <p class="off">Not set up on this server.</p>
@elseif (isset($provider['form']))
  <form method="post" action="{{ $provider['form'] }}">@csrf<button type="submit">{!! $icons[$provider['icon']] !!}{{ $provider['label'] }}</button></form>
@else
  <a href="{{ $provider['href'] }}">{!! $icons[$provider['icon']] !!}{{ $provider['label'] }}</a>
@endif
@endforeach
</div>
