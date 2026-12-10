{{-- Where to use a deal (prototype "Deal details and code"): the shops, or "Online shop". --}}
@props(['deal'])
<div {{ $attributes->class(['stack', 's-sm']) }}>
    <h2 class="h3">{{ __('offers.deal.where') }}</h2>
    @if ($deal->where === [])
        <p>{{ $deal->kind }}</p>
    @else
        <ul class="list">
            @foreach ($deal->where as $shop)
                <x-ui.list-item :title="$shop['title']" :meta="$shop['meta']" />
            @endforeach
        </ul>
    @endif
</div>
