{{-- The deal ticket (prototype "Deal details and code"): the saving and title above the tear line; the partner and the likely saving below. --}}
@props(['deal'])
<x-ui.ticket {{ $attributes }}>
    <x-slot:top><p class="display num">{{ $deal->saving }}</p><p class="h3">{{ $deal->title }}</p></x-slot:top>
    <div class="row"><x-ui.logo :initials="$deal->initials" :hue="$deal->hue" :url="$deal->logoUrl" /><div class="grow"><p class="strong">{{ $deal->partner }}</p><p class="small muted">{{ $deal->kind }}</p></div>{{ $slot }}</div>
    @if ($deal->estimate !== null)
        <p class="small muted">{{ $deal->estimate }}</p>
    @endif
</x-ui.ticket>
