{{-- Shown by resources/js/app.js while the browser is offline. --}}
<div {{ $attributes->class(['offline']) }} role="status" data-offline-bar hidden>
    <x-ui.icon name="wifi-off" size="sm" /><span>{{ __('core.ui.offline') }}</span>
</div>
