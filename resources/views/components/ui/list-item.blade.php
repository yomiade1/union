{{-- Lead (slot `lead`: tile, logo or stub), title, meta, trailing (slot `trail`, or a chevron for links). --}}
@props(['title', 'meta' => null, 'href' => null, 'unread' => false, 'chevron' => null])
@php
    $chevron ??= $href !== null && ! isset($trail);
@endphp
<li @if ($unread) class="unread" @endif>
    <{{ $href !== null ? 'a' : 'div' }} {{ $attributes->class(['li'])->merge(['href' => $href]) }}>
        @isset($lead){{ $lead }}@endisset
        <span class="li-b">
            <span class="li-t">{{ $title }}@if ($unread)<span class="sr"> {{ __('core.ui.list.unread') }}</span>@endif</span>
            @if ($meta !== null)<span class="li-m">{{ $meta }}</span>@endif
        </span>
        @isset($trail)<span class="li-x">{{ $trail }}</span>@endisset
        @if ($chevron)<span class="li-x"><x-ui.icon name="chev-r" /></span>@endif
    </{{ $href !== null ? 'a' : 'div' }}>
</li>
