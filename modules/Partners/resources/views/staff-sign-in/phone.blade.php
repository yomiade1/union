@extends('layouts.auth')

{{-- Cashier sign-in, step 1 (S5.09, ADR-048): the phone. A plain form post. --}}
@section('title', __('partners.staff_sign_in.title'))
@section('help', \Modules\Partners\Http\Controllers\StaffSignInController::HELP_KEY)

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.staff_sign_in.title') }}</h1>
        <p class="lead">{{ __('partners.staff_sign_in.lead') }}</p>
    </div>
    <form method="post" action="{{ route('partners.staff_sign_in.store') }}" class="stack s-md" novalidate>
        @csrf
        <x-ui.field id="phone" :label="__('partners.staff_sign_in.phone')" :hint="__('identity.phone.hint')" :error="$errors->first('phone') ?: null">
            <x-ui.input type="tel" inputmode="tel" autocomplete="tel-national" :prefix="$prefix" :value="old('phone')" required />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('partners.staff_sign_in.send') }}</x-ui.button>
    </form>
    <p><a class="link" href="{{ filament()->getPanel('partner')->getLoginUrl() }}">{{ __('partners.staff_sign_in.email_instead') }}</a></p>
@endsection
