{{--
    Single-series bar chart (prototype bars()): inline SVG, one colour, 4 px rounded tops and a
    4 px minimum height, a value label on the last bar only, a native tooltip per bar, and a table
    for screen readers (DESIGN §9). `items`: list of {label, value: int, display: string}.
    Heights are SVG attributes: no inline style (strict CSP).
--}}
@props(['items', 'caption', 'labelHead' => null, 'valueHead' => null])
@php
    $width = 264;
    $height = 84;
    $barWidth = 26;
    $count = count($items);
    $max = max(1, ...array_map(fn (array $item): int => (int) $item['value'], $items ?: [['value' => 0]]));
    $gap = $count > 1 ? ($width - $barWidth * $count) / ($count - 1) : 0;
    $fmt = fn (float $n): string => rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
@endphp
<figure {{ $attributes->class(['chart']) }}>
    <svg class="bars" viewBox="0 0 {{ $width }} {{ $height }}" aria-hidden="true">
        @foreach ($items as $i => $item)
            @php
                $barHeight = max(4, (int) $item['value'] / $max * ($height - 34));
                $x = $i * ($barWidth + $gap);
                $y = $height - 18 - $barHeight;
                $last = $i === $count - 1;
            @endphp
            <g><title>{{ $item['label'] }}: {{ $item['display'] }}</title><rect @unless ($last) class="dim" @endunless x="{{ $fmt($x) }}" y="{{ $fmt($y) }}" width="{{ $barWidth }}" height="{{ $fmt($barHeight) }}" rx="4"/>@if ($last)<text class="val" x="{{ $fmt($x + $barWidth) }}" y="{{ $fmt($y - 5) }}" text-anchor="end">{{ $item['display'] }}</text>@endif<text x="{{ $fmt($x + $barWidth / 2) }}" y="{{ $height - 3 }}" text-anchor="middle">{{ $item['label'] }}</text></g>
        @endforeach
    </svg>
    <table class="sr">
        <caption>{{ $caption }}</caption>
        <tr><th scope="col">{{ $labelHead ?? __('core.ui.chart.label') }}</th><th scope="col">{{ $valueHead ?? __('core.ui.chart.value') }}</th></tr>
        @foreach ($items as $item)
            <tr><td>{{ $item['label'] }}</td><td>{{ $item['display'] }}</td></tr>
        @endforeach
    </table>
</figure>
