@extends('layouts.flow')

{{-- Prototype "Choose what we send you" (SCREENS.consent). Nothing is ticked; a plain form post with two submit buttons. --}}
@section('title', __('members.consent.title'))
@section('help', \Modules\Members\Http\Controllers\Join\ConsentController::HELP_KEY)

@section('content')
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('members.consent.title') }}</h1>
        <p class="lead">{{ __('members.consent.body') }}</p>
    </div>

    <form method="post" action="{{ route('members.join.consent.store') }}" id="consent-form" novalidate>
        @csrf
        <fieldset class="card stack s-xs">
            <legend class="sr">{{ __('members.consent.legend') }}</legend>
            @foreach ($purposes as $purpose)
                <x-ui.checkbox :id="$purpose->value" :label="__('members.consent.'.$purpose->value)"
                    :hint="__('members.consent.'.$purpose->value.'_sub', ['union' => $unionName])" />
            @endforeach
        </fieldset>
    </form>

    <x-ui.banner variant="info">{{ __('members.consent.always') }}</x-ui.banner>
@endsection

@section('footer')
    <x-ui.button type="submit" form="consent-form">{{ __('members.consent.button') }}</x-ui.button>
    <x-ui.button type="submit" form="consent-form" variant="ghost" name="skip" value="1">{{ __('members.consent.skip') }}</x-ui.button>
@endsection
