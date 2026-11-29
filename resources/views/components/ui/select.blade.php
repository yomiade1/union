{{-- A native select. `options` is value => label; or pass <option> tags in the slot. --}}
@aware(['id' => null, 'hint' => null, 'error' => null, 'name' => null])
@props(['options' => [], 'selected' => null])
@php
    $describedBy = trim(($hint !== null ? $id.'-h ' : '').($error !== null ? $id.'-e' : '')) ?: null;
@endphp
<select {{ $attributes->class(['select'])->merge([
    'id' => $id,
    'name' => $name ?? $id,
    'aria-describedby' => $describedBy,
    'aria-invalid' => $error !== null ? 'true' : null,
]) }}>
    @foreach ($options as $value => $text)
        <option value="{{ $value }}" @selected((string) $value === (string) $selected)>{{ $text }}</option>
    @endforeach
    {{ $slot }}
</select>
