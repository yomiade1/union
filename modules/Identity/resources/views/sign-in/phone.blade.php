@extends('layouts.flow')

{{-- Prototype "Phone number" (docs/design/passbook-prototype.html, SCREENS.phone). A plain form post. --}}
@section('title', __('identity.phone.title'))
@section('help', \Modules\Identity\Http\Controllers\SignIn\PhoneController::HELP_KEY)

@section('flow-head')
    <x-ui.stepper :current="1" :total="3" />
@endsection

@section('content')
    <form method="post" action="{{ route('identity.sign_in.store') }}" id="phone-form" class="stack s-lg" novalidate>
        @csrf
        @if ($errors->any())
            <x-ui.error-summary :errors="$errors" />
        @endif
        <div class="stack s-sm">
            <h1 class="h1" tabindex="-1">{{ __('identity.phone.title') }}</h1>
            <p class="lead">{{ __('identity.phone.body', ['length' => $length]) }}</p>
        </div>
        <x-ui.field id="phone" :label="__('identity.phone.label')" :hint="__('identity.phone.hint')" :error="$errors->first('phone') ?: null">
            <x-ui.input type="tel" inputmode="tel" autocomplete="tel-national" :prefix="$prefix" :value="old('phone')" required />
        </x-ui.field>
        <x-ui.trust-note icon="shield">{{ __('identity.phone.never_ask') }}</x-ui.trust-note>
    </form>
@endsection

@section('footer')
    <x-ui.button type="submit" form="phone-form">{{ __('identity.phone.button') }}</x-ui.button>
@endsection
