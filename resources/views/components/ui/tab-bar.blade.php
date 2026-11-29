{{--
    The member app tab bar. `items`: five entries of ['key', 'label', 'href', 'icon'];
    the third is drawn as the raised centre tab. `current` is the key of this screen.
--}}
@props(['items', 'current' => null])
@php
    if (! is_array($items) || count($items) !== 5) {
        throw new InvalidArgumentException('x-ui.tab-bar needs exactly five items.');
    }
    $items = array_values($items);
@endphp
<nav {{ $attributes->class(['tabbar']) }} aria-label="{{ __('core.ui.tab_bar.label') }}">
    @foreach ($items as $i => $item)
        <a href="{{ $item['href'] }}" @class(['tab', 'tab-card' => $i === 2]) @if (($item['key'] ?? null) === $current) aria-current="page" @endif>
            @if ($i === 2)
                <span class="tab-ic"><x-ui.icon :name="$item['icon']" /></span>
            @else
                <x-ui.icon :name="$item['icon']" />
            @endif
            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
