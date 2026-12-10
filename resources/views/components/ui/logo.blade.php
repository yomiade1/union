{{-- A partner logo: the uploaded image, or the initials on one of five soft colours (hue 1 to 5). Decorative: the name is always next to it. --}}
@props(['initials' => '', 'hue' => 1, 'url' => null])
@if ($url !== null)
    <img {{ $attributes->class(['logo']) }} src="{{ $url }}" alt="" width="48" height="48" loading="lazy">
@else
    <span {{ $attributes->class(['logo', 'logo-'.max(1, min(5, (int) $hue))]) }} aria-hidden="true">{{ $initials }}</span>
@endif
