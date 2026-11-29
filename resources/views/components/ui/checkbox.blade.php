@props(['id', 'label', 'name' => null, 'value' => '1', 'checked' => false, 'hint' => null])
<label class="check" for="{{ $id }}">
    <input type="checkbox" {{ $attributes->merge(['id' => $id, 'name' => $name ?? $id, 'value' => $value, 'checked' => $checked]) }}>
    <span>{{ $label }}@if ($hint !== null)<span class="small">{{ $hint }}</span>@endif</span>
</label>
