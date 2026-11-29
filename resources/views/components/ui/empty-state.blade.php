{{-- One line saying what is missing (the slot), and one action (slot `action`). --}}
@props(['icon' => 'info'])
<div {{ $attributes->class(['empty']) }}>
    <x-ui.tile :icon="$icon" />
    <p>{{ $slot }}</p>
    @isset($action)<p class="stack">{{ $action }}</p>@endisset
</div>
