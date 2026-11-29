@props(['title' => null])
<div {{ $attributes->class(['card', 'stack' => $title !== null]) }}>
    @if ($title !== null)
        <h2 class="h3">{{ $title }}</h2>
    @endif
    {{ $slot }}
</div>
