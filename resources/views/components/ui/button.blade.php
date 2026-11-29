{{--
    Variants: primary, accent, outline, ghost, danger. Sizes: md (56 px), sm (44 px).
    `loading` disables the button and marks it busy, so a form cannot be sent twice.
    `why` says why a disabled button cannot be used, in text next to it.
--}}
@props(['variant' => 'primary', 'size' => 'md', 'type' => 'button', 'href' => null, 'loading' => false, 'disabled' => false, 'why' => null, 'icon' => null])
@php
    $classes = ['btn', 'btn-'.$variant, 'btn-sm' => $size === 'sm'];
    $whyId = $why !== null ? 'why-'.hash('xxh32', (string) $why) : null;
@endphp
@if ($href !== null && ! $disabled)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>@if ($icon)<x-ui.icon :name="$icon" size="sm" />@endif{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes)->merge([
        'disabled' => $disabled || $loading,
        'aria-disabled' => $disabled ? 'true' : null,
        'aria-busy' => $loading ? 'true' : null,
        'aria-describedby' => $whyId,
    ]) }}>
        @if ($loading)
            <span class="spin" aria-hidden="true"></span><span class="sr">{{ __('core.ui.button.loading') }}</span>
        @elseif ($icon)
            <x-ui.icon :name="$icon" size="sm" />
        @endif
        {{ $slot }}
    </button>
@endif
@if ($whyId !== null)
    <p class="btn-why" id="{{ $whyId }}">{{ $why }}</p>
@endif
