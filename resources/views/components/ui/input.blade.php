@aware(['id' => null, 'hint' => null, 'error' => null, 'name' => null])
{{-- `prefix` (such as +234) shows a fixed part in front of the input; screen readers skip it, so the label or hint must say it. --}}
@props(['type' => 'text', 'prefix' => null])
@php
    $describedBy = trim(($hint !== null ? $id.'-h ' : '').($error !== null ? $id.'-e' : '')) ?: null;
@endphp
@if ($prefix !== null)<div class="inputgroup"><span class="pre" aria-hidden="true">{{ $prefix }}</span>@endif<input type="{{ $type }}" {{ $attributes->class(['input'])->merge([
    'id' => $id,
    'name' => $name ?? $id,
    'aria-describedby' => $describedBy,
    'aria-invalid' => $error !== null ? 'true' : null,
]) }}>@if ($prefix !== null)</div>@endif
