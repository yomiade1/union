{{-- A checkbox drawn as a switch (role="switch"). --}}
@props(['id', 'label', 'name' => null, 'value' => '1', 'checked' => false])
<label class="row" for="{{ $id }}">
    <input type="checkbox" role="switch" {{ $attributes->class(['toggle'])->merge(['id' => $id, 'name' => $name ?? $id, 'value' => $value, 'checked' => $checked]) }}>
    <span>{{ $label }}</span>
</label>
