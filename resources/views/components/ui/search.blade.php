{{-- A search input with a leading icon. The label is visible, or for screen readers only with :visible-label="false". --}}
@props(['id', 'label', 'name' => 'q', 'value' => null, 'visibleLabel' => false])
<div class="field">
    <label for="{{ $id }}" @class(['label' => $visibleLabel, 'sr' => ! $visibleLabel])>{{ $label }}</label>
    <div class="search">
        <x-ui.icon name="search" />
        <input type="search" {{ $attributes->class(['input'])->merge(['id' => $id, 'name' => $name, 'value' => $value, 'autocomplete' => 'off']) }}>
    </div>
</div>
