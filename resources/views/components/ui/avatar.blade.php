{{-- Initials in a round holder. Decorative: show the name as text next to it. --}}
@props(['name'])
@php
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : ''));
@endphp
<span {{ $attributes->class(['avatar']) }} aria-hidden="true">{{ $initials }}</span>
