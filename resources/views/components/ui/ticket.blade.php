{{-- The deal ticket (prototype "Deal details and code"): the saving on the highlighter above a dashed tear line, details below. --}}
@props(['top'])
<div {{ $attributes->class(['ticket']) }}>
    <div class="ticket-top">{{ $top }}</div>
    <div class="ticket-body">{{ $slot }}</div>
</div>
