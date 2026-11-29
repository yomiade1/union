{{--
    Wraps label, hint, error and one control. The control (x-ui.input, textarea or
    select) reads id, hint and error from here and links them with aria-describedby.
    The error sits above the control with an icon. `error` defaults to the
    validation error for `name` (or `id`).
--}}
@props(['id', 'label', 'hint' => null, 'error' => null, 'name' => null, 'optional' => false])
@php
    if ($error === null && isset($errors)) {
        $error = $errors->first($name ?? $id) ?: null;
    }
@endphp
<div {{ $attributes->class(['field', 'has-err' => $error !== null]) }} data-field="{{ $id }}">
    <label for="{{ $id }}">{{ $label }}@if ($optional) <span class="muted">{{ __('core.ui.field.optional') }}</span>@endif</label>
    @if ($hint !== null)
        <p class="hint" id="{{ $id }}-h">{{ $hint }}</p>
    @endif
    @if ($error !== null)
        <p class="err" id="{{ $id }}-e"><x-ui.icon name="alert" size="sm" />{{ $error }}</p>
    @endif
    {{ $slot }}
</div>
