{{-- A 44 px holder for an icon. Variants: accent, info, danger, success. --}}
@props(['icon', 'variant' => null, 'size' => null])
<span {{ $attributes->class(['tile', 'tile-'.$variant => $variant !== null, 'tile-lg' => $size === 'lg']) }} aria-hidden="true"><x-ui.icon :name="$icon" /></span>
