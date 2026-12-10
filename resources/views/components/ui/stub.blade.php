{{-- The deal stub (prototype "Deals"): the saving in big type on the highlighter, its unit under it. --}}
@props(['big', 'unit' => ''])
<span {{ $attributes->class(['stub']) }} aria-hidden="true"><b @class(['long' => mb_strlen((string) $big) > 4])>{{ $big }}</b>@if ($unit !== '')<span>{{ $unit }}</span>@endif</span>
