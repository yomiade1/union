{{-- A brand's logo in a round 44 px tile with an ink edge, or its initials when it has none (DESIGN §3). --}}
@php($url = \Modules\Partners\Panels\Partner\Resources\BrandResource::logoUrl($getRecord()))
<span class="fi-partner-brand-tile" aria-hidden="true">
    @if ($url !== null)
        <img src="{{ $url }}" alt="" width="44" height="44" loading="lazy">
    @else
        {{ \Modules\Partners\Panels\Partner\Resources\BrandResource::initials($getRecord()->name) }}
    @endif
</span>
