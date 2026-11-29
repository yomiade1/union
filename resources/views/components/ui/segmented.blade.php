{{-- 2 or 3 choices, such as Data / Airtime. Radio inputs underneath. `options` is value => label. --}}
@props(['name', 'label', 'options', 'selected' => null])
<div {{ $attributes->class(['seg'])->merge(['role' => 'radiogroup', 'aria-label' => $label]) }}>
    @foreach ($options as $value => $text)
        <label><input type="radio" name="{{ $name }}" value="{{ $value }}" @checked((string) $value === (string) ($selected ?? array_key_first($options)))><span>{{ $text }}</span></label>
    @endforeach
</div>
