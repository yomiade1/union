{{-- 44 px square. `label` names it for screen readers. `pressed` makes it a toggle (aria-pressed). --}}
@props(['label' => null, 'icon', 'href' => null, 'pressed' => null, 'count' => null, 'type' => 'button'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new InvalidArgumentException('x-ui.icon-button needs a label.');
    }
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class(['iconbtn'])->merge(['aria-label' => $label]) }}><x-ui.icon :name="$icon" />@if ($count)<span class="count" aria-hidden="true">{{ $count }}</span>@endif</a>
@else
    <button type="{{ $type }}" {{ $attributes->class(['iconbtn'])->merge(['aria-label' => $label, 'aria-pressed' => $pressed === null ? null : ($pressed ? 'true' : 'false')]) }}><x-ui.icon :name="$icon" />@if ($count)<span class="count" aria-hidden="true">{{ $count }}</span>@endif</button>
@endif
