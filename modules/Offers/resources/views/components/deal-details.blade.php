{{-- How to use a deal and its details (prototype "Deal details and code"). --}}
@props(['deal'])
<div {{ $attributes->class(['stack', 's-lg']) }}>
    <div class="stack s-sm">
        <h2 class="h3">{{ __('offers.deal.how_title') }}</h2>
        <ol class="steps nums">
            @foreach ($deal->how as $i => $step)
                <li><span class="dotm" aria-hidden="true">{{ $i + 1 }}</span><p>{{ $step }}</p></li>
            @endforeach
        </ol>
    </div>
    @if ($deal->facts !== [])
        <div class="stack s-sm">
            <h2 class="h3">{{ __('offers.deal.details') }}</h2>
            <div class="card"><x-ui.key-value :items="collect($deal->facts)->mapWithKeys(fn ($f) => [$f['label'] => $f['value']])->all()" /></div>
        </div>
    @endif
</div>
