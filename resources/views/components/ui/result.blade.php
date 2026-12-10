{{-- A check result (cashier screen): green with a tick, or red with a cross; the title says it in words, never colour alone. --}}
@props(['ok' => true, 'title'])
<div {{ $attributes->class(['result', $ok ? 'result-ok' : 'result-bad']) }} role="status">
    <x-ui.icon :name="$ok ? 'check' : 'x'" size="lg" />
    <div class="stack s-xs">
        <p class="h3">{{ $title }}</p>
        {{ $slot }}
    </div>
</div>
