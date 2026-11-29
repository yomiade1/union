@aware(['id' => null, 'hint' => null, 'error' => null, 'name' => null])
@php
    $describedBy = trim(($hint !== null ? $id.'-h ' : '').($error !== null ? $id.'-e' : '')) ?: null;
@endphp
<textarea {{ $attributes->class(['textarea'])->merge([
    'id' => $id,
    'name' => $name ?? $id,
    'aria-describedby' => $describedBy,
    'aria-invalid' => $error !== null ? 'true' : null,
]) }}>{{ $slot }}</textarea>
