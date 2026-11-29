@aware(['id' => null, 'hint' => null, 'error' => null, 'name' => null])
{{--
    A one-time code (DESIGN.md §5 code-input): one input over `length` decorative
    boxes, so pasting and the phone's code suggestion fill it in one go.
    Reads id, hint and error from x-ui.field.
--}}
@props(['length' => 6])
@php
    $length = max(1, (int) $length);
    $describedBy = trim(($hint !== null ? $id.'-h ' : '').($error !== null ? $id.'-e' : '')) ?: null;
@endphp
<div class="otp" style="--n:{{ $length }}">
    <div class="boxes" aria-hidden="true">@for ($i = 0; $i < $length; $i++)<span></span>@endfor</div>
    <input {{ $attributes->class(['mono'])->merge([
        'id' => $id,
        'name' => $name ?? $id,
        'inputmode' => 'numeric',
        'autocomplete' => 'one-time-code',
        'pattern' => '[0-9]*',
        'maxlength' => $length,
        'aria-describedby' => $describedBy,
        'aria-invalid' => $error !== null ? 'true' : null,
    ]) }}>
</div>
