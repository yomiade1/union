{{--
    info, success, warning, danger: a colour bar on the left plus an icon.
    `dismissible` adds a close button; never for danger, which is critical.
--}}
@props(['variant' => 'info', 'title' => null, 'dismissible' => false])
@php
    $icons = ['info' => 'info', 'success' => 'check-circle', 'warning' => 'alert', 'danger' => 'alert'];
    $variant = array_key_exists($variant, $icons) ? $variant : 'info';
    $dismissible = $dismissible && $variant !== 'danger';
@endphp
<div {{ $attributes->class(['banner', 'banner-'.$variant])->merge(['role' => $variant === 'danger' ? 'alert' : null, 'x-data' => $dismissible ? 'dismissible' : null, 'x-show' => $dismissible ? 'open' : null]) }}>
    <x-ui.icon :name="$icons[$variant]" />
    <div class="grow">@if ($title !== null)<b>{{ $title }}</b>@endif{{ $slot }}</div>
    @if ($dismissible)
        <x-ui.icon-button icon="x" :label="__('core.ui.banner.dismiss')" x-on:click="dismiss" />
    @endif
</div>
