@extends('layouts.flow')

{{-- The duplicate check (S4.07, PARTNERS §5 Stage 1). No prototype screen: built like "Find your union". Shows each partner's trading name and state only; a partner matched by phone alone has no name (M4 close review). Plain form posts: works without JavaScript. --}}
@section('title', __('partners.duplicates.title', ['brand' => brand('name')]))
@section('help', \Modules\Partners\Http\Controllers\Apply\DuplicateController::HELP_KEY)

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.duplicates.title', ['brand' => brand('name')]) }}</h1>
        <p class="lead">{{ trans_choice('partners.duplicates.lead', $partners->count()) }}</p>
    </div>

    <form method="post" action="{{ route('partners.apply.join') }}" id="join-form" novalidate>
        @csrf
        @php $partnerError = $errors->first('partner') ?: null; @endphp
        <fieldset class="opts" @if ($partnerError !== null) aria-describedby="partner-e" @endif>
            <legend class="sr">{{ __('partners.duplicates.legend') }}</legend>
            @if ($partnerError !== null)
                <p class="err" id="partner-e"><x-ui.icon name="alert" size="sm" />{{ $partnerError }}</p>
            @endif
            @foreach ($partners as $partner)
                @php $shown = $named[$partner->ulid] ?? false; @endphp
                <x-ui.option name="partner" :value="$partner->ulid"
                    :title="$shown ? $partner->trading_name : __('partners.duplicates.phone_only', ['brand' => brand('name')])"
                    :meta="$shown ? ($states[$partner->ulid] ?? null) : null"
                    :id="$loop->first ? 'partner' : null" :checked="$partners->count() === 1">
                    <x-slot:lead><x-ui.tile icon="building" /></x-slot:lead>
                </x-ui.option>
            @endforeach
        </fieldset>
    </form>
@endsection

@section('footer')
    <x-ui.button type="submit" form="join-form">{{ __('partners.duplicates.join') }}</x-ui.button>
    <p class="fine">{{ __('partners.duplicates.join_hint') }}</p>
    <form method="post" action="{{ route('partners.apply.different') }}" novalidate>
        @csrf
        <x-ui.button type="submit" variant="outline">{{ __('partners.duplicates.different') }}</x-ui.button>
    </form>
@endsection
