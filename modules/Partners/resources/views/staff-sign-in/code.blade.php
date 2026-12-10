@extends('layouts.auth')

{{-- Cashier sign-in, step 2 (S5.09): the code from the text. Works without JavaScript. --}}
@section('title', __('partners.staff_sign_in.code_title'))
@section('help', \Modules\Partners\Http\Controllers\StaffSignInController::HELP_KEY)

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.staff_sign_in.code_title') }}</h1>
        <p class="lead">{{ __('partners.staff_sign_in.code_lead', ['phone' => phone_display($phone->e164())]) }} <a class="link" href="{{ route('partners.staff_sign_in') }}">{{ __('identity.code.change') }}</a></p>
    </div>
    @if (session('status'))
        <x-ui.banner variant="info">{{ session('status') }}</x-ui.banner>
    @endif
    <form method="post" action="{{ route('partners.staff_sign_in.code.store') }}" class="stack s-md" novalidate>
        @csrf
        <x-ui.field id="code" :label="__('identity.code.label', ['length' => $length])" :error="$errors->first('code') ?: null">
            <x-ui.code-input :length="$length" required />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('identity.code.button') }}</x-ui.button>
    </form>
    <x-ui.banner variant="info">{{ __('identity.code.never_call') }}</x-ui.banner>
@endsection
