{{-- Placeholder lines for content that takes over 300 ms. Announced once as loading. --}}
@props(['lines' => 3])
<div {{ $attributes->class(['stack', 's-sm']) }} role="status">
    <span class="sr">{{ __('core.ui.skeleton.loading') }}</span>
    @for ($i = 0; $i < max(1, (int) $lines); $i++)
        <span @class(['skel', 'w60' => $i === (int) $lines - 1 && $lines > 1]) aria-hidden="true"></span>
    @endfor
</div>
