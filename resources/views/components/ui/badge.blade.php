{{-- A static label. Variants: success, accent, danger, info, warning. Pair colour with a word or icon. --}}
@props(['variant' => null, 'icon' => null])
<span {{ $attributes->class(['badge', 'badge-'.$variant => $variant !== null]) }}>@if ($icon)<x-ui.icon :name="$icon" size="sm" />@endif{{ $slot }}</span>
