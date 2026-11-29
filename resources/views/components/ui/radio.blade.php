@props(['id', 'label', 'name', 'value', 'checked' => false, 'hint' => null])
<label class="check" for="{{ $id }}">
    <input type="radio" {{ $attributes->merge(['id' => $id, 'name' => $name, 'value' => $value, 'checked' => $checked]) }}>
    <span>{{ $label }}@if ($hint !== null)<span class="small">{{ $hint }}</span>@endif</span>
</label>
