{{-- A deal in a list (prototype "Deals"): the stub, title, partner, and how it is used; the save button comes later (S5.21). --}}
@props(['deal', 'href' => '#'])
<li {{ $attributes->class(['dealrow']) }}>
    <a href="{{ $href }}"><x-ui.stub :big="$deal->stubBig" :unit="$deal->stubUnit" /><span class="li-b"><span class="li-t">{{ $deal->title }}</span><span class="li-m">{{ $deal->partner }}</span><span class="li-m">{{ $deal->kind }}</span></span></a>
    {{ $slot }}
</li>
