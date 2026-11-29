@aware(['id' => null, 'hint' => null, 'error' => null, 'name' => null])
@props(['type' => 'text'])
@php
    $describedBy = trim(($hint !== null ? $id.'-h ' : '').($error !== null ? $id.'-e' : '')) ?: null;
@endphp
<input type="{{ $type }}" {{ $attributes->class(['input'])->merge([
    'id' => $id,
    'name' => $name ?? $id,
    'aria-describedby' => $describedBy,
    'aria-invalid' => $error !== null ? 'true' : null,
]) }}>
