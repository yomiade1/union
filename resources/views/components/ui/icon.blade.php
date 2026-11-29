{{-- An icon from the sprite (DESIGN.md §3). Decorative: the text next to it, or the control's label, says what it means. --}}
@props(['name', 'size' => null])
<svg {{ $attributes->class(['ic', 'ic-'.$size => $size !== null]) }} aria-hidden="true" focusable="false"><use href="{{ \App\Support\View\IconSprite::url() }}#i-{{ $name }}"/></svg>
